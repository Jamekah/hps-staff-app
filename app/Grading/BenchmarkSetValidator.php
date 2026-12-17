<?php

namespace App\Grading;

use App\Enums\TestDirection;
use App\Models\Cohort;
use App\Models\GradingScale;
use App\Models\GradingScaleBand;
use App\Models\TestDefinition;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The config-time BENCHMARK VALIDATOR (Phase 2, E3): the gate every benchmark set must pass
 * before it can become active. A set is valid only if:
 *
 *  a. Scale — it uses its test's grading scale, and that scale awards points.
 *  b. Labels and scores — its bands are EXACTLY the scale's bands (each label once, none
 *     missing, none extra) and each band's score is the scale's score for that label.
 *  c. Contiguous and exhaustive — ordered by lo, the lowest band is open below (lo = null), the
 *     highest is open above (hi = null), every band ends exactly where the next begins (no gaps,
 *     no overlaps) and lo < hi within a band. Canonical convention: x is in a band when
 *     lo ≤ x < hi.
 *  d. Direction — up the measurement axis, scores strictly RISE for a higher-is-better test and
 *     strictly FALL for a lower-is-better test (this catches inverted or mislabelled bands).
 *
 * Boundaries are compared exactly, as whole thousandths (3 decimal places, the column's scale),
 * never as floats. Errors name the band and the rule. bandErrors() is reusable by the derivation
 * tooling (E4), which must produce sets that pass this same gate.
 */
class BenchmarkSetValidator
{
    /** Decimal places a boundary may have (the lo / hi columns are decimal(12, 3)). */
    public const DECIMALS = 3;

    /** Digits before the decimal point (decimal(12, 3) leaves 9). */
    public const MAX_INTEGER_DIGITS = 9;

    public const MAX_NOTE = 500;

    /**
     * @param  array<string, mixed>  $input  test_id, cohort_id, scale_id (optional), bands, note
     * @return array{test: TestDefinition, cohort: Cohort, scale: GradingScale, bands: list<array{label: string, score: int, lo: string|null, hi: string|null, position: int}>, note: string|null}
     *
     * @throws ValidationException
     */
    public function validate(array $input): array
    {
        $input['bands'] = $this->normaliseInputBands($input['bands'] ?? null);
        $input['note'] = is_string($input['note'] ?? null) && trim($input['note']) !== '' ? trim($input['note']) : null;

        $validator = Validator::make($input, [
            'test_id' => ['required', 'integer', Rule::exists('test_definitions', 'id')],
            'cohort_id' => ['required', 'integer', Rule::exists('cohorts', 'id')],
            'scale_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
            'bands' => ['required', 'array', 'min:'.GradingScaleValidator::MIN_BANDS, 'max:'.GradingScaleValidator::MAX_BANDS],
            'bands.*' => ['array'],
            'bands.*.label' => ['required', 'string', 'max:50'],
            'bands.*.score' => ['nullable', 'integer'],
            'bands.*.lo' => ['nullable', $this->boundaryRule()],
            'bands.*.hi' => ['nullable', $this->boundaryRule()],
        ], [], [
            'test_id' => __('test'),
            'cohort_id' => __('cohort'),
            'bands.*.lo' => __('From'),
            'bands.*.hi' => __('To'),
        ]);

        $errors = $validator->errors()->toArray();

        if ($errors === []) {
            $test = TestDefinition::query()->with('gradingScale.bands')->findOrFail((int) $input['test_id']);
            $cohort = Cohort::query()->findOrFail((int) $input['cohort_id']);
            $scale = $test->gradingScale;

            if (! $cohort->active) {
                $errors['cohort_id'] = [$this->message('The cohort “:cohort” is inactive. Activate it before publishing benchmarks for it.', ['cohort' => $cohort->label()])];
            }

            if (($input['scale_id'] ?? null) !== null && (int) $input['scale_id'] !== $test->grading_scale_id) {
                $errors['scale_id'] = [$this->message('A benchmark set uses its test’s grading scale (“:key”), not another one.', ['key' => $scale->key])];
            } elseif (! $scale->awardsPoints()) {
                $errors['scale_id'] = [$this->message('The scale “:key” awards no points, so it cannot grade a benchmark set.', ['key' => $scale->key])];
            } elseif (($bandErrors = $this->bandErrors($test->direction, $scale, $input['bands'])) !== []) {
                $errors['bands'] = $bandErrors;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var TestDefinition $test */
        /** @var Cohort $cohort */
        /** @var GradingScale $scale */
        return [
            'test' => $test,
            'cohort' => $cohort,
            'scale' => $scale,
            'bands' => $this->ordered($scale, $input['bands']),
            'note' => $input['note'],
        ];
    }

    /**
     * Rules b–d for a set of bands against a scale and a direction. An empty list means valid.
     *
     * @param  array<int, array<string, mixed>>  $bands  each: label, score, lo, hi
     * @return list<string>
     */
    public function bandErrors(TestDirection $direction, GradingScale $scale, array $bands): array
    {
        $errors = [];
        $scaleScores = [];

        foreach ($scale->bands as $scaleBand) {
            /** @var GradingScaleBand $scaleBand */
            $scaleScores[$scaleBand->label] = (int) $scaleBand->score;
        }

        // b. Exactly the scale's labels, each once, with the scale's score.
        $seen = [];
        $labelsValid = true;

        foreach (array_values($bands) as $index => $band) {
            $label = trim((string) ($band['label'] ?? ''));
            $name = $this->bandName($label, $index);

            if (! array_key_exists($label, $scaleScores)) {
                $errors[] = $this->message(':band is not a band of “:key” (its bands are :labels).', ['band' => $name, 'key' => $scale->key, 'labels' => implode(', ', array_keys($scaleScores))]);
                $labelsValid = false;

                continue;
            }

            if (isset($seen[$label])) {
                $errors[] = $this->message(':band appears more than once: each band of “:key” is used exactly once.', ['band' => $name, 'key' => $scale->key]);
                $labelsValid = false;

                continue;
            }

            $seen[$label] = true;
            $score = $band['score'] ?? null;

            if (! is_numeric($score) || (int) $score !== $scaleScores[$label] || (string) (int) $score !== trim((string) $score)) {
                $errors[] = $this->message(':band must score :expected (its score in “:key”):given.', [
                    'band' => $name,
                    'expected' => $scaleScores[$label],
                    'key' => $scale->key,
                    'given' => $score === null || $score === '' ? '' : $this->message(', not :score', ['score' => is_scalar($score) ? (string) $score : '?']),
                ]);
            }
        }

        foreach (array_keys($scaleScores) as $label) {
            if (! isset($seen[$label]) && $labelsValid) {
                $errors[] = $this->message('“:label” is missing: every band of “:key” needs a range.', ['label' => $label, 'key' => $scale->key]);
            }
        }

        // Parse the boundaries exactly (whole thousandths).
        $parsed = [];

        foreach (array_values($bands) as $index => $band) {
            $label = trim((string) ($band['label'] ?? ''));

            try {
                $parsed[] = [
                    'index' => $index,
                    'name' => $this->bandName($label, $index),
                    'label' => $label,
                    'lo' => self::toThousandths($band['lo'] ?? null),
                    'hi' => self::toThousandths($band['hi'] ?? null),
                ];
            } catch (InvalidArgumentException) {
                $errors[] = $this->message(':band: From and To must be numbers with at most :places decimal places.', ['band' => $this->bandName($label, $index), 'places' => self::DECIMALS]);

                return $errors;
            }
        }

        if ($parsed === []) {
            return $errors;
        }

        // c. Contiguous and exhaustive along the measurement axis.
        $sorted = $this->sortByLowerBound($parsed);
        $openBelow = array_values(array_filter($sorted, fn (array $band) => $band['lo'] === null));
        $openAbove = array_values(array_filter($sorted, fn (array $band) => $band['hi'] === null));

        if (count($openBelow) > 1) {
            $errors[] = $this->message('Only the lowest band may be open below (blank From), but :bands all are.', ['bands' => $this->names($openBelow)]);
        }

        if (count($openAbove) > 1) {
            $errors[] = $this->message('Only the highest band may be open above (blank To), but :bands all are.', ['bands' => $this->names($openAbove)]);
        }

        $first = $sorted[0];
        $last = $sorted[count($sorted) - 1];

        if ($first['lo'] !== null) {
            $errors[] = $this->message('The lowest band, :band, must be open below: leave its From blank so every result under :value is graded.', ['band' => $first['name'], 'value' => self::fromThousandths($first['lo'])]);
        }

        if ($last['hi'] !== null && count($openAbove) <= 1) {
            $errors[] = $this->message('The highest band, :band, must be open above: leave its To blank so every result from :value up is graded.', ['band' => $last['name'], 'value' => self::fromThousandths($last['hi'])]);
        }

        foreach ($sorted as $band) {
            if ($band['lo'] !== null && $band['hi'] !== null && $band['lo'] >= $band['hi']) {
                $errors[] = $this->message(':band: From (:lo) must be less than To (:hi).', ['band' => $band['name'], 'lo' => self::fromThousandths($band['lo']), 'hi' => self::fromThousandths($band['hi'])]);
            }
        }

        for ($i = 0; $i < count($sorted) - 1; $i++) {
            $below = $sorted[$i];
            $above = $sorted[$i + 1];

            if ($above['lo'] === null) {
                continue; // a second open-below band: reported above
            }

            if ($below['hi'] === null) {
                if (count($openAbove) === 1) {
                    $errors[] = $this->message(':band is open above (blank To) but is not the highest band: :next starts at :value.', ['band' => $below['name'], 'next' => $above['name'], 'value' => self::fromThousandths($above['lo'])]);
                }

                continue;
            }

            if ($below['hi'] < $above['lo']) {
                $errors[] = $this->message('Gap between :band (to :hi) and :next (from :lo): results from :hi up to :lo would match no band.', ['band' => $below['name'], 'next' => $above['name'], 'hi' => self::fromThousandths($below['hi']), 'lo' => self::fromThousandths($above['lo'])]);
            } elseif ($below['hi'] > $above['lo']) {
                $errors[] = $this->message('Overlap: :band (to :hi) runs past the start of :next (from :lo). Each band must end exactly where the next begins.', ['band' => $below['name'], 'next' => $above['name'], 'hi' => self::fromThousandths($below['hi']), 'lo' => self::fromThousandths($above['lo'])]);
            }
        }

        // d. Direction: scores rise (higher is better) or fall (lower is better) up the axis.
        if ($labelsValid) {
            for ($i = 0; $i < count($sorted) - 1; $i++) {
                $below = $sorted[$i];
                $above = $sorted[$i + 1];
                $lowerScore = $scaleScores[$below['label']];
                $upperScore = $scaleScores[$above['label']];

                $inOrder = $direction === TestDirection::HigherIsBetter ? $upperScore > $lowerScore : $upperScore < $lowerScore;

                if (! $inOrder) {
                    $errors[] = $this->message($direction === TestDirection::HigherIsBetter
                        ? 'Inverted bands: :next (score :upper) sits above :band (score :lower), but this test is higher-is-better, so scores must rise as results rise.'
                        : 'Inverted bands: :next (score :upper) sits above :band (score :lower), but this test is lower-is-better, so scores must fall as results rise.', [
                            'band' => $below['name'], 'next' => $above['name'], 'lower' => $lowerScore, 'upper' => $upperScore,
                        ]);
                }
            }
        }

        return $errors;
    }

    /**
     * A boundary as whole thousandths (exact): null for blank; an InvalidArgumentException for
     * anything that is not a number with at most 3 decimal places and 9 whole digits.
     */
    public static function toThousandths(mixed $value): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_int($value)) {
            $value = (string) $value;
        } elseif (is_float($value)) {
            $value = is_finite($value) ? (string) $value : 'x';
        }

        if (! is_string($value) || preg_match('/^([+-])?(\d+)(?:\.(\d+))?$/', trim($value), $match) !== 1) {
            throw new InvalidArgumentException('Not a decimal number.');
        }

        $whole = ltrim($match[2], '0');
        $fraction = rtrim($match[3] ?? '', '0');

        if (strlen($whole) > self::MAX_INTEGER_DIGITS || strlen($fraction) > self::DECIMALS) {
            throw new InvalidArgumentException('Too many digits.');
        }

        $thousandths = (int) ($whole === '' ? '0' : $whole) * 1000 + (int) str_pad($fraction, self::DECIMALS, '0');

        return $match[1] === '-' ? -$thousandths : $thousandths;
    }

    /**
     * Whole thousandths back to the shortest decimal string ("12.5", "-0.25", "40").
     */
    public static function fromThousandths(int $thousandths): string
    {
        $sign = $thousandths < 0 ? '-' : '';
        $absolute = abs($thousandths);
        $fraction = rtrim(str_pad((string) ($absolute % 1000), self::DECIMALS, '0', STR_PAD_LEFT), '0');

        return $sign.intdiv($absolute, 1000).($fraction === '' ? '' : '.'.$fraction);
    }

    /**
     * Any accepted boundary in canonical form ("12.500" → "12.5"); null stays null.
     */
    public static function canonical(mixed $value): ?string
    {
        $thousandths = self::toThousandths($value);

        return $thousandths === null ? null : self::fromThousandths($thousandths);
    }

    /**
     * Blank strings → null; numbers kept as given (rules check them).
     */
    private function normaliseInputBands(mixed $bands): mixed
    {
        if (! is_array($bands)) {
            return $bands;
        }

        return array_values(array_map(function (mixed $band): mixed {
            if (! is_array($band)) {
                return $band;
            }

            foreach (['label', 'score', 'lo', 'hi'] as $field) {
                $value = $band[$field] ?? null;
                $value = is_string($value) ? trim($value) : $value;
                $band[$field] = $value === '' ? null : $value;
            }

            return $band;
        }, $bands));
    }

    /**
     * A validated set, ordered up the measurement axis, with canonical boundaries and positions.
     *
     * @param  array<int, array<string, mixed>>  $bands
     * @return list<array{label: string, score: int, lo: string|null, hi: string|null, position: int}>
     */
    private function ordered(GradingScale $scale, array $bands): array
    {
        $parsed = [];

        foreach (array_values($bands) as $index => $band) {
            $label = trim((string) $band['label']);
            $parsed[] = [
                'index' => $index,
                'name' => $label,
                'label' => $label,
                'lo' => self::toThousandths($band['lo'] ?? null),
                'hi' => self::toThousandths($band['hi'] ?? null),
            ];
        }

        $ordered = [];

        foreach ($this->sortByLowerBound($parsed) as $position => $band) {
            $ordered[] = [
                'label' => $band['label'],
                'score' => (int) $scale->bandLabelled($band['label'])?->score,
                'lo' => $band['lo'] === null ? null : self::fromThousandths($band['lo']),
                'hi' => $band['hi'] === null ? null : self::fromThousandths($band['hi']),
                'position' => $position + 1,
            ];
        }

        return $ordered;
    }

    /**
     * Lowest lower bound first (open below = −∞ first); ties keep their input order.
     *
     * @param  list<array{index: int, name: string, label: string, lo: int|null, hi: int|null}>  $bands
     * @return list<array{index: int, name: string, label: string, lo: int|null, hi: int|null}>
     */
    private function sortByLowerBound(array $bands): array
    {
        usort($bands, fn (array $a, array $b) => [$a['lo'] ?? PHP_INT_MIN, $a['index']] <=> [$b['lo'] ?? PHP_INT_MIN, $b['index']]);

        return $bands;
    }

    /**
     * Validation rule: a number with at most 3 decimal places (and 9 whole digits).
     */
    private function boundaryRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            try {
                self::toThousandths($value);
            } catch (InvalidArgumentException) {
                $fail($this->message('Enter a number with at most :places decimal places (e.g. 12.5).', ['places' => self::DECIMALS]));
            }
        };
    }

    private function bandName(string $label, int $index): string
    {
        return $label === '' ? $this->message('Band :n', ['n' => $index + 1]) : '“'.$label.'”';
    }

    /**
     * @param  list<array{name: string}>  $bands
     */
    private function names(array $bands): string
    {
        return implode(', ', array_map(fn (array $band) => $band['name'], $bands));
    }

    /**
     * A translated message (always a string, never a translation group).
     *
     * @param  array<string, mixed>  $replace
     */
    private function message(string $text, array $replace = []): string
    {
        $translated = __($text, $replace);

        return is_string($translated) ? $translated : $text;
    }
}
