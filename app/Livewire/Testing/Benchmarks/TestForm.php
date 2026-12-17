<?php

namespace App\Livewire\Testing\Benchmarks;

use App\Enums\ResultRule;
use App\Enums\TestDirection;
use App\Enums\TrialKind;
use App\Grading\TestDefinitionValidator;
use App\Livewire\Testing\Benchmarks\Concerns\RequiresBenchmarkOwner;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use App\Testing\Catalogue\TestCatalogue;
use App\Testing\TestGuidanceImage;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Create or edit a test (the owner only): how it is measured (unit, trials, result rule,
 * direction, sides, scale, category) and its guidance (description, instructions, sample image,
 * video link). Validated by TestDefinitionValidator and logged by TestCatalogue. Ported from the
 * Hub's SuperAdmin\TestDefinitionForm.
 */
#[Layout('layouts.app')]
class TestForm extends Component
{
    use RequiresBenchmarkOwner, WithFileUploads;

    /** Category suggestions (free text is allowed). */
    public const CATEGORIES = ['Agility', 'Endurance', 'Flexibility', 'Power', 'Speed', 'Strength'];

    /** Unit suggestions (free text is allowed). */
    public const UNITS = ['cm', 'm', 'sec', 'min', 'reps', 'kg', 'level'];

    #[Locked]
    public ?int $testId = null;

    #[Locked]
    public bool $isSystem = false;

    public string $key = '';

    public string $name = '';

    public string $unit = '';

    public string $category = '';

    public string $trial_kind = 'single';

    public string $trial_count = '';

    /** Composite parts, comma-separated (e.g. "reach, jump"). */
    public string $trial_fields = '';

    public string $result_rule = 'single';

    public string $direction = 'higherIsBetter';

    public bool $bilateral = false;

    public string $grading_scale_id = '';

    public bool $active = true;

    public string $notes = '';

    public string $description = '';

    public string $instructions = '';

    public string $video_tutorial_url = '';

    public ?TemporaryUploadedFile $sample_image = null;

    public bool $removeSampleImage = false;

    public function mount(?int $test = null): void
    {
        if ($test === null) {
            $this->grading_scale_id = (string) GradingScale::query()->where('key', GradingScale::STANDARD)->value('id');

            return;
        }

        $model = TestDefinition::query()->findOrFail($test);

        $this->testId = $model->id;
        $this->isSystem = $model->is_system;
        $this->key = $model->key;
        $this->name = $model->name;
        $this->unit = $model->unit;
        $this->category = (string) $model->category;
        $this->trial_kind = $model->trial_kind->value;
        $this->trial_count = $model->trial_count === null ? '' : (string) $model->trial_count;
        $this->trial_fields = implode(', ', $model->trial_fields ?? []);
        $this->result_rule = $model->result_rule->value;
        $this->direction = $model->direction->value;
        $this->bilateral = $model->bilateral;
        $this->grading_scale_id = (string) $model->grading_scale_id;
        $this->active = $model->active;
        $this->notes = (string) $model->notes;
        $this->description = (string) $model->description;
        $this->instructions = (string) $model->instructions;
        $this->video_tutorial_url = (string) $model->video_tutorial_url;
    }

    public function updatedSampleImage(): void
    {
        $this->validateOnly('sample_image', ['sample_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.TestDefinitionValidator::MAX_IMAGE_KB]]);
        $this->removeSampleImage = false;
    }

    public function save(TestCatalogue $catalogue): void
    {
        $this->resetValidation();

        $input = [
            'key' => trim($this->key),
            'name' => $this->name,
            'unit' => $this->unit,
            'category' => $this->category,
            'trial_kind' => $this->trial_kind,
            'trial_count' => $this->trial_kind === TrialKind::Repeated->value ? $this->trial_count : null,
            'trial_fields' => $this->trial_kind === TrialKind::Composite->value ? explode(',', $this->trial_fields) : null,
            'result_rule' => $this->result_rule,
            'direction' => $this->direction,
            'bilateral' => $this->bilateral,
            'grading_scale_id' => $this->grading_scale_id,
            'active' => $this->active,
            'notes' => $this->notes,
            'description' => $this->description,
            'instructions' => $this->instructions,
            'video_tutorial_url' => $this->video_tutorial_url,
        ];

        try {
            $test = $this->testId === null
                ? $catalogue->create($input, $this->sample_image)
                : $catalogue->update(TestDefinition::query()->findOrFail($this->testId), $input, $this->sample_image, $this->removeSampleImage);
        } catch (ValidationException $exception) {
            // Errors on one composite part ("trial_fields.1") show under the parts field.
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field) => [str_starts_with($field, 'trial_fields.') ? 'trial_fields' : $field => $messages])
                ->all());
        }

        session()->flash('status', "{$test->name} saved.");

        $this->redirectRoute('testing.benchmarks.tests', navigate: true);
    }

    public function render(): View
    {
        $existing = $this->testId === null ? null : TestDefinition::query()->find($this->testId);

        return view('livewire.testing.benchmarks.test-form', [
            'existing' => $existing,
            'currentImageUrl' => $existing === null ? null : TestGuidanceImage::url($existing),
            // Active scales that award points, plus the current one if it has since been switched off.
            'scales' => GradingScale::query()
                ->where(fn ($query) => $query->where('active', true)->whereNotNull('score_max'))
                ->orWhere('id', (int) $this->grading_scale_id)
                ->orderBy('name')
                ->get(),
            'trialKinds' => TrialKind::cases(),
            'resultRules' => ResultRule::cases(),
            'directions' => TestDirection::cases(),
        ]);
    }
}
