<?php

namespace App\Grading;

use App\Enums\TrialKind;
use App\Models\TestDefinition;
use Illuminate\Validation\ValidationException;

/**
 * The trial fields a test captures (Phase 2, E7), from its trial configuration:
 *
 *  - single    → one field;  repeated(n) → n fields;  composite → its named parts (reach, jump)
 *  - bilateral → the same fields for Left and Right; otherwise one side "N".
 *
 * Raw entries are kept as typed (trimmed) strings, null for blank: side → field → value. A value
 * must be a number with at most 3 decimal places — refused otherwise, never rounded. Blank is
 * absence (allowed); 0 is a real measurement.
 */
final readonly class TrialLayout
{
    /**
     * @param  list<string>  $sides  ['N'] or ['L', 'R']
     * @param  list<int|string>  $fields  [0, 1, 2] or ['reach', 'jump']
     * @param  array<int|string, string>  $labels  field → label
     */
    public function __construct(
        public array $sides,
        public array $fields,
        public array $labels,
    ) {}

    public static function for(TestDefinition $test): self
    {
        $sides = $test->bilateral ? ['L', 'R'] : ['N'];

        if ($test->trial_kind === TrialKind::Composite) {
            $fields = $test->trial_fields ?? [];
            $labels = array_combine($fields, array_map(fn (string $field) => ucfirst($field), $fields));

            return new self($sides, $fields, $labels);
        }

        $count = $test->trial_kind === TrialKind::Repeated ? max(1, (int) $test->trial_count) : 1;
        $fields = range(0, $count - 1);
        $labels = $count === 1
            ? [0 => __('Result')]
            : array_combine($fields, array_map(fn (int $i) => __('Trial :n', ['n' => $i + 1]), $fields));

        return new self($sides, $fields, $labels);
    }

    public function isComposite(): bool
    {
        return is_string($this->fields[0] ?? null);
    }

    public static function sideLabel(string $side): string
    {
        return match ($side) {
            'L' => __('Left'),
            'R' => __('Right'),
            default => '',
        };
    }

    /**
     * Empty entry fields (for a form).
     *
     * @return array<string, array<int|string, string>>
     */
    public function blank(): array
    {
        return array_fill_keys($this->sides, array_fill_keys($this->fields, ''));
    }

    /**
     * Validate and normalise one participant's entry for this test (side → field → value).
     *
     * @param  array<array-key, mixed>  $entry
     * @return array<string, array<int|string, string|null>>
     *
     * @throws ValidationException keyed "{$errorPrefix}.{side}.{field}"
     */
    public function normalise(array $entry, string $errorPrefix = 'entry'): array
    {
        $normalised = [];
        $errors = [];

        foreach ($this->sides as $side) {
            $values = is_array($entry[$side] ?? null) ? $entry[$side] : [];

            foreach ($this->fields as $field) {
                $value = $values[$field] ?? null;
                $value = is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : ($value === null ? '' : 'invalid');

                if ($value === '') {
                    $normalised[$side][$field] = null;

                    continue;
                }

                if (preg_match('/^-?\d{1,9}(\.\d{1,3})?$/', $value) !== 1) {
                    $errors["{$errorPrefix}.{$side}.{$field}"] = [preg_match('/^-?\d+\.\d{4,}$/', $value) === 1
                        ? __('At most 3 decimal places — enter the value as measured, not rounded.')
                        : __('Enter a number (or leave it blank).')];

                    continue;
                }

                $normalised[$side][$field] = $value;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalised;
    }

    /**
     * Whether a normalised entry holds any value at all.
     *
     * @param  array<string, array<int|string, string|null>>  $raw
     */
    public function hasData(array $raw): bool
    {
        foreach ($raw as $values) {
            foreach ($values as $value) {
                if ($value !== null && $value !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The grading engine's trial input for a normalised entry.
     *
     * @param  array<string, array<int|string, string|null>>  $raw
     * @return array<array-key, mixed>
     */
    public function engineInput(array $raw): array
    {
        if ($this->sides === ['L', 'R']) {
            return ['left' => $raw['L'] ?? [], 'right' => $raw['R'] ?? []];
        }

        return $raw['N'] ?? [];
    }
}
