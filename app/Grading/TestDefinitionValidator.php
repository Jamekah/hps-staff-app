<?php

namespace App\Grading;

use App\Enums\ResultRule;
use App\Enums\TestDirection;
use App\Enums\TrialKind;
use App\Models\BenchmarkSet;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Configuration-time validation of a test definition (Phase 2, E2), enforced on every create
 * and update.
 *
 *  - key: unique, snake_case, and never changes once created.
 *  - result rule ↔ trials:
 *      single     → a single-trial test (exactly one trial)
 *      max / min  → single or repeated trials (repeated needs trial_count ≥ 1)
 *      jumpReach  → composite, with trial_fields exactly ["reach", "jump"]
 *    trial_count is only for repeated tests; trial_fields only for composite tests.
 *  - grading scale: exists, is ACTIVE, and awards points (a label-only scale such as overall_6
 *    classifies Total %, it cannot grade a single test).
 *  - guidance: video URL must be an http(s) URL; the sample image must be an image.
 */
class TestDefinitionValidator
{
    public const MAX_TRIALS = 10;

    /** = the Livewire temporary-upload limit (config/livewire.php). */
    public const MAX_IMAGE_KB = 2048;

    /**
     * @param  array<string, mixed>  $input
     * @return array{key: string, name: string, unit: string, trial_kind: TrialKind, trial_count: int|null, trial_fields: list<string>|null, result_rule: ResultRule, direction: TestDirection, bilateral: bool, grading_scale_id: int, category: string|null, active: bool, notes: string|null, description: string|null, instructions: string|null, video_tutorial_url: string|null}
     *
     * @throws ValidationException
     */
    public function validate(array $input, ?TestDefinition $existing = null, ?UploadedFile $sampleImage = null): array
    {
        foreach (['trial_count', 'category', 'notes', 'description', 'instructions', 'video_tutorial_url'] as $field) {
            if (is_string($input[$field] ?? null) && trim($input[$field]) === '') {
                $input[$field] = null;
            }
        }

        if (is_array($input['trial_fields'] ?? null)) {
            $input['trial_fields'] = array_values(array_filter(
                array_map(fn ($field) => is_string($field) ? strtolower(trim($field)) : $field, $input['trial_fields']),
                fn ($field) => $field !== '',
            ));
            $input['trial_fields'] = $input['trial_fields'] === [] ? null : $input['trial_fields'];
        }

        $validator = Validator::make($input + ['sample_image' => $sampleImage], [
            'key' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('test_definitions', 'key')->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:20'],
            'trial_kind' => ['required', Rule::enum(TrialKind::class)],
            'trial_count' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_TRIALS],
            'trial_fields' => ['nullable', 'array', 'max:5'],
            'trial_fields.*' => ['string', 'max:30', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'result_rule' => ['required', Rule::enum(ResultRule::class)],
            'direction' => ['required', Rule::enum(TestDirection::class)],
            'bilateral' => ['boolean'],
            'grading_scale_id' => ['required', 'integer', Rule::exists('grading_scales', 'id')],
            'category' => ['nullable', 'string', 'max:50'],
            'active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'video_tutorial_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'sample_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_IMAGE_KB],
        ], [
            'key.regex' => __('Use lowercase letters, numbers and underscores, starting with a letter (e.g. sit_and_reach).'),
            'trial_fields.*.regex' => __('Part names use lowercase letters, numbers and underscores (e.g. reach, jump).'),
            'video_tutorial_url.url' => __('Enter a full web address starting with http:// or https://.'),
        ], [
            'grading_scale_id' => __('grading scale'),
            'trial_count' => __('number of trials'),
            'trial_fields' => __('composite parts'),
            'video_tutorial_url' => __('video tutorial link'),
        ]);

        $errors = $validator->errors()->toArray();

        if ($existing !== null && isset($input['key']) && $input['key'] !== $existing->key) {
            $errors['key'] = [__('A test\'s key never changes once it is created.')];
        }

        $kind = TrialKind::tryFrom((string) ($input['trial_kind'] ?? ''));
        $rule = ResultRule::tryFrom((string) ($input['result_rule'] ?? ''));

        if ($kind !== null && $rule !== null && ! isset($errors['trial_count']) && ! isset($errors['trial_fields'])) {
            foreach ($this->trialErrors($kind, $rule, $input['trial_count'] ?? null, $input['trial_fields'] ?? null) as $field => $message) {
                $errors[$field] ??= [$message];
            }
        }

        if (! isset($errors['grading_scale_id'])) {
            $scale = GradingScale::query()->find((int) $input['grading_scale_id']);

            if ($scale === null) {
                $errors['grading_scale_id'] = [__('Choose a grading scale.')];
            } elseif (! $scale->active) {
                $errors['grading_scale_id'] = [__('The scale “:key” is inactive. Choose an active scale.', ['key' => $scale->key])];
            } elseif (! $scale->awardsPoints()) {
                $errors['grading_scale_id'] = [__('The scale “:key” awards no points, so it cannot grade a test.', ['key' => $scale->key])];
            }
        }

        if ($existing !== null) {
            foreach ($this->benchmarkLockErrors($existing, $input) as $field => $message) {
                $errors[$field] ??= [$message];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var TrialKind $kind */
        /** @var ResultRule $rule */
        return [
            'key' => (string) $input['key'],
            'name' => trim((string) $input['name']),
            'unit' => trim((string) $input['unit']),
            'trial_kind' => $kind,
            'trial_count' => $kind === TrialKind::Repeated ? (int) $input['trial_count'] : null,
            'trial_fields' => $kind === TrialKind::Composite ? array_values(array_map('strval', (array) $input['trial_fields'])) : null,
            'result_rule' => $rule,
            'direction' => TestDirection::from((string) $input['direction']),
            'bilateral' => (bool) ($input['bilateral'] ?? false),
            'grading_scale_id' => (int) $input['grading_scale_id'],
            'category' => $this->nullableTrim($input['category'] ?? null),
            'active' => (bool) ($input['active'] ?? true),
            'notes' => $this->nullableTrim($input['notes'] ?? null),
            'description' => $this->nullableTrim($input['description'] ?? null),
            'instructions' => $this->nullableTrim($input['instructions'] ?? null),
            'video_tutorial_url' => $this->nullableTrim($input['video_tutorial_url'] ?? null),
        ];
    }

    /**
     * The result rule ↔ trial compatibility rules. Returns messages keyed by field.
     *
     * @return array<string, string>
     */
    public function trialErrors(TrialKind $kind, ResultRule $rule, mixed $trialCount, mixed $trialFields): array
    {
        $errors = [];
        $count = $trialCount === null ? null : (int) $trialCount;
        $fields = is_array($trialFields) ? array_values($trialFields) : null;

        // Trials must match their kind.
        if ($kind === TrialKind::Single && $count !== null && $count !== 1) {
            $errors['trial_count'] = $this->message('A single-trial test has exactly one trial.');
        }

        if ($kind === TrialKind::Repeated && ($count === null || $count < 1)) {
            $errors['trial_count'] = $this->message('A repeated test needs at least 1 trial.');
        }

        if ($kind === TrialKind::Composite && ($fields === null || $fields === [])) {
            $errors['trial_fields'] = $this->message('A composite test needs its parts (e.g. reach, jump).');
        }

        if ($kind !== TrialKind::Composite && $fields !== null && $fields !== []) {
            $errors['trial_fields'] = $this->message('Only composite tests have parts.');
        }

        // The result rule must suit the trials.
        $ruleError = match ($rule) {
            ResultRule::Single => $kind === TrialKind::Single ? null : $this->message('The “single” rule needs a single-trial test.'),
            ResultRule::Max, ResultRule::Min => in_array($kind, [TrialKind::Single, TrialKind::Repeated], true)
                ? null
                : $this->message('The “max” and “min” rules need single or repeated trials.'),
            ResultRule::JumpReach => $kind === TrialKind::Composite ? null : $this->message('The “jumpReach” rule needs a composite test with the parts reach and jump.'),
        };

        if ($ruleError !== null) {
            $errors['result_rule'] = $ruleError;
        }

        if ($rule === ResultRule::JumpReach && $kind === TrialKind::Composite && $fields !== ResultRule::JUMP_REACH_FIELDS) {
            $errors['trial_fields'] ??= $this->message('A jumpReach test has exactly the parts reach, jump (in that order).');
        }

        return $errors;
    }

    /**
     * Active benchmark sets (E3) were written for this test's scale, direction and unit: while
     * any are active those three are fixed. Retire the sets first (they are kept as history).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function benchmarkLockErrors(TestDefinition $existing, array $input): array
    {
        $changed = array_filter([
            'grading_scale_id' => isset($input['grading_scale_id']) && (int) $input['grading_scale_id'] !== $existing->grading_scale_id,
            'direction' => isset($input['direction']) && (string) $input['direction'] !== $existing->direction->value,
            'unit' => isset($input['unit']) && trim((string) $input['unit']) !== $existing->unit,
        ]);

        if ($changed === []) {
            return [];
        }

        $active = BenchmarkSet::query()->active()->where('test_id', $existing->id)->count();

        if ($active === 0) {
            return [];
        }

        $message = trans_choice(
            'This test has :count active benchmark set written for its current scale, direction and unit, so those are fixed. Retire the set first.|This test has :count active benchmark sets written for its current scale, direction and unit, so those are fixed. Retire the sets first.',
            $active,
        );

        return array_map(fn () => $message, $changed);
    }

    /**
     * A translated message (always a string, never a translation group).
     */
    private function message(string $text): string
    {
        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }

    private function nullableTrim(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === null || $value === '' ? null : $value;
    }
}
