<?php

namespace App\Grading;

use App\Enums\GradingScaleType;
use App\Models\GradeVocabularyTier;
use App\Models\GradingScale;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Configuration-time validation of a grading scale (Phase 2, E1). Enforced on every create
 * and update, and reused by the benchmark validator (E3).
 *
 * Band rules (bands are given in position order, worst first):
 *  - every band has a label, and labels are unique within the scale (ignoring case);
 *  - score_max set   → every band has a whole-number score in 1..score_max, unique, rising
 *                      from the worst band to the best;
 *  - score_max null  → the scale is label-only: no band has a score;
 *  - master_ordinal  → every label is an ACTIVE Master Grade Vocabulary tier, and the bands
 *                      follow the vocabulary's order (Very Poor → Excellent);
 *  - qualitative     → labels are scale-local and free.
 */
class GradingScaleValidator
{
    public const MIN_BANDS = 2;

    public const MAX_BANDS = 20;

    public const MAX_SCORE = 20;

    /**
     * Validate a whole scale definition. Returns the normalised definition.
     *
     * @param  array<string, mixed>  $input  key, name, type, score_max, active, bands: list<array{label, score}>
     * @return array{key: string, name: string, type: GradingScaleType, score_max: int|null, active: bool, bands: list<array{label: string, score: int|null, position: int}>}
     *
     * @throws ValidationException
     */
    public function validate(array $input, ?GradingScale $existing = null): array
    {
        $input['bands'] = array_values(is_array($input['bands'] ?? null) ? $input['bands'] : []);
        $input['score_max'] = ($input['score_max'] ?? null) === '' ? null : ($input['score_max'] ?? null);

        $validator = Validator::make($input, [
            'key' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('grading_scales', 'key')->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(GradingScaleType::class)],
            'score_max' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_SCORE],
            'active' => ['boolean'],
            'bands' => ['required', 'array', 'min:'.self::MIN_BANDS, 'max:'.self::MAX_BANDS],
            'bands.*' => ['array'],
            'bands.*.label' => ['required', 'string', 'max:50'],
        ], [
            'key.regex' => __('Use lowercase letters, numbers and underscores, starting with a letter (e.g. standard_7).'),
            'bands.min' => __('A scale needs at least :min bands.'),
        ], [
            'score_max' => __('maximum score'),
            'bands.*.label' => __('band label'),
        ]);

        $errors = $validator->errors()->toArray();

        $type = GradingScaleType::tryFrom((string) ($input['type'] ?? ''));
        $scoreMaxValid = ! isset($errors['score_max']);

        // The band rules need a known type and a valid maximum score to be meaningful.
        if ($type !== null && $scoreMaxValid) {
            $scoreMax = $input['score_max'] === null ? null : (int) $input['score_max'];

            foreach ($this->bandErrors($type, $scoreMax, $input['bands']) as $key => $message) {
                $errors[$key] ??= [$message];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var GradingScaleType $type */
        $scoreMax = $input['score_max'] === null ? null : (int) $input['score_max'];

        return [
            'key' => (string) $input['key'],
            'name' => trim((string) $input['name']),
            'type' => $type,
            'score_max' => $scoreMax,
            'active' => (bool) ($input['active'] ?? true),
            'bands' => array_map(fn (array $band, int $index) => [
                'label' => trim((string) $band['label']),
                'score' => $scoreMax === null ? null : (int) $band['score'],
                'position' => $index + 1,
            ], $input['bands'], array_keys($input['bands'])),
        ];
    }

    /**
     * The reusable band rules. Bands are in position order (worst first); each is
     * ['label' => …, 'score' => …]. Returns messages keyed "bands.{index}.label|score"
     * (empty when the bands are consistent with the scale's type and maximum score).
     *
     * @param  array<int, mixed>  $bands
     * @return array<string, string>
     */
    public function bandErrors(GradingScaleType $type, ?int $scoreMax, array $bands): array
    {
        $errors = [];
        $vocabulary = $type === GradingScaleType::MasterOrdinal ? $this->vocabularyOrdinals() : [];

        $seenLabels = [];
        $seenScores = [];
        $previousOrdinal = null;
        $previousScore = null;

        foreach (array_values($bands) as $index => $band) {
            $band = is_array($band) ? $band : [];
            $labelKey = "bands.{$index}.label";
            $scoreKey = "bands.{$index}.score";

            // Label.
            $label = is_string($band['label'] ?? null) ? trim($band['label']) : '';

            if ($label === '') {
                $errors[$labelKey] = __('Each band needs a label.');
            } elseif (isset($seenLabels[mb_strtolower($label)])) {
                $errors[$labelKey] = __('Band labels must be unique within a scale (“:label” is repeated).', ['label' => $label]);
            } elseif ($type === GradingScaleType::MasterOrdinal) {
                if (! array_key_exists($label, $vocabulary)) {
                    $errors[$labelKey] = __('“:label” is not in the grade vocabulary.', ['label' => $label]);
                } else {
                    if ($previousOrdinal !== null && $vocabulary[$label] <= $previousOrdinal) {
                        $errors[$labelKey] = __('Bands must follow the vocabulary order, worst to best (Very Poor → Excellent).');
                    }
                    $previousOrdinal = $vocabulary[$label];
                }
            }

            if ($label !== '') {
                $seenLabels[mb_strtolower($label)] = true;
            }

            // Score.
            $score = $band['score'] ?? null;
            $score = $score === '' ? null : $score;

            if ($scoreMax === null) {
                if ($score !== null) {
                    $errors[$scoreKey] = __('This scale has no maximum score, so its bands are label-only (no score).');
                }

                continue;
            }

            $wholeNumber = is_int($score) || (is_string($score) && preg_match('/^\d+$/', trim($score)) === 1);

            if ($score === null || ! $wholeNumber) {
                $errors[$scoreKey] = __('Each band needs a whole-number score from 1 to :max.', ['max' => $scoreMax]);

                continue;
            }

            $score = (int) $score;

            if ($score < 1 || $score > $scoreMax) {
                $errors[$scoreKey] = __('The score must be from 1 to :max.', ['max' => $scoreMax]);
            } elseif (isset($seenScores[$score])) {
                $errors[$scoreKey] = __('Band scores must be unique within a scale (:score is repeated).', ['score' => $score]);
            } elseif ($previousScore !== null && $score <= $previousScore) {
                $errors[$scoreKey] = __('Scores must rise from the worst band to the best.');
            }

            $seenScores[$score] = true;
            $previousScore = max($previousScore ?? 0, $score);
        }

        return $errors;
    }

    /**
     * @param  array<int, mixed>  $bands
     *
     * @throws ValidationException when the bands are not consistent with the scale
     */
    public function assertBands(GradingScaleType $type, ?int $scoreMax, array $bands): void
    {
        $errors = $this->bandErrors($type, $scoreMax, $bands);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Active vocabulary labels → ordinal.
     *
     * @return array<string, int>
     */
    private function vocabularyOrdinals(): array
    {
        /** @var array<string, int> */
        return GradeVocabularyTier::query()
            ->where('active', true)
            ->pluck('ordinal', 'label')
            ->map(fn ($ordinal) => (int) $ordinal)
            ->all();
    }
}
