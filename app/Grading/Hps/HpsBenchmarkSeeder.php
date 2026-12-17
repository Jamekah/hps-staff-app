<?php

namespace App\Grading\Hps;

use App\Enums\BenchmarkSource;
use App\Grading\BenchmarkBands;
use App\Grading\BenchmarkSetValidator;
use App\Grading\BenchmarkSetWriter;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Seeds the HPS adult benchmark battery: 18 tests × {Male, Female} Open = 36 sets.
 *
 * Ported from the Hub's seeder WITHOUT its 15-18 derivation step — HPS tests adults only.
 *
 *  - Every set comes from the transcribed schema §9.2–9.3 Open tables (HpsBenchmarks::OPEN)
 *    via the canonical conversion (DisplayRanges).
 *  - HARD GATE: every set goes through BenchmarkSetValidator. If any one fails, the seeder throws
 *    listing every failure and the transaction rolls back — nothing partially seeds.
 *  - IDEMPOTENT: a test × cohort that already has an active set is left alone (identical →
 *    "unchanged"; different, e.g. edited by the benchmark owner → "kept"). Only pairs with no
 *    active set get a new version, so re-running never duplicates or re-versions anything.
 *
 * Run once on deploy by the seed migration. HPS benchmarks are HPS's own: nothing syncs with
 * the Hub.
 */
class HpsBenchmarkSeeder
{
    public const GENDERS = ['Male', 'Female'];

    public function __construct(
        private BenchmarkSetValidator $validator,
        private BenchmarkSetWriter $writer,
    ) {}

    /**
     * The summary's `sets` are the BenchmarkSets this run wrote, for the audit trail.
     *
     * @return array{created: list<string>, unchanged: list<string>, kept: list<string>, sets: list<BenchmarkSet>}
     */
    public function seed(): array
    {
        return DB::transaction(function (): array {
            $tests = $this->tests();
            $summary = ['created' => [], 'unchanged' => [], 'kept' => [], 'sets' => []];
            $errors = [];

            // 1. Plan and validate every set before writing anything.
            $plan = [];

            foreach ($tests as $key => $test) {
                foreach (self::GENDERS as $gender) {
                    $cohort = $this->cohort($gender);

                    try {
                        $plan[$key][$gender] = $this->validated($test, $cohort, $this->openBands($test, $gender), $this->note($test));
                    } catch (InvalidArgumentException|ValidationException $exception) {
                        $errors[] = $this->failure($test, $cohort, $exception);
                    }
                }
            }

            $this->failIfAny($errors);

            // 2. Write them (or keep the active ones).
            foreach ($plan as $key => $byGender) {
                foreach ($byGender as $data) {
                    $this->writeUnlessActive($tests[$key], $data, $summary);
                }
            }

            return $summary;
        });
    }

    /**
     * Repairs one test's benchmark sets back to the seed (copy-on-write, never in place), for
     * targeted data corrections shipped as migrations: for each gender, if the ACTIVE set
     * differs from the current seed — or is missing — the seed is published as the next version
     * (the old one is superseded and kept).
     *
     * Sets that already match write nothing, so re-running is a no-op. Every new set passes the
     * validator (a failure throws and rolls everything back). Returns the replaced → new pairs
     * for the audit trail ("from" is null when there was no active set).
     *
     * @param  list<string>  $genders
     * @return list<array{from: BenchmarkSet|null, to: BenchmarkSet}>
     */
    public function restoreSeed(string $testKey, array $genders, string $reason): array
    {
        return DB::transaction(function () use ($testKey, $genders, $reason): array {
            $test = $this->tests()[$testKey] ?? throw new RuntimeException("No HPS test {$testKey}.");
            $changes = [];

            foreach ($genders as $gender) {
                $cohort = $this->cohort($gender);
                $active = BenchmarkSet::query()->active()->where('test_id', $test->id)->where('cohort_id', $cohort->id)->with('bands')->lockForUpdate()->first();
                $seedBands = $this->openBands($test, $gender);

                if ($active !== null && $active->bandsArray() === $seedBands) {
                    continue;
                }

                $data = $this->validated($test, $cohort, $seedBands, $this->note($test).' '.$reason);
                $changes[] = ['from' => $active, 'to' => $this->writer->write($test, $cohort, $data['scale'], $data['bands'], BenchmarkSource::Manual, current: $active, note: $data['note'])];
            }

            return $changes;
        });
    }

    /**
     * The Open bands for a test and gender, from the transcribed table.
     *
     * @return list<array{label: string, score: int, lo: string|null, hi: string|null}>
     */
    public function openBands(TestDefinition $test, string $gender): array
    {
        $display = HpsBenchmarks::OPEN[$test->key][$gender] ?? throw new InvalidArgumentException("No Open table for {$test->key} ({$gender}).");
        $labels = array_column(BenchmarkBands::labelsUpTheAxis($test->gradingScale, $test->direction), 'label');
        $cuts = DisplayRanges::cuts($display, $labels, $this->precision($test));

        return BenchmarkBands::fromCuts($test->gradingScale, $test->direction, $cuts);
    }

    /**
     * One step of the unit's recording precision (where an open band starts).
     */
    public function precision(TestDefinition $test): string
    {
        return HpsBenchmarks::PRECISION_BY_UNIT[$test->unit] ?? throw new InvalidArgumentException("No precision step for the unit “{$test->unit}” ({$test->key}).");
    }

    /**
     * The 18 HPS tests, keyed by test key, with their scales.
     *
     * @return array<string, TestDefinition>
     */
    private function tests(): array
    {
        $keys = array_keys(HpsBenchmarks::OPEN);
        $tests = TestDefinition::query()->with('gradingScale.bands')->whereIn('key', $keys)->get()->keyBy('key');

        if (($missing = array_diff($keys, $tests->keys()->all())) !== []) {
            throw new RuntimeException('HPS benchmark seed refused: missing test definition(s) '.implode(', ', $missing).'.');
        }

        /** @var array<string, TestDefinition> */
        return $tests->all();
    }

    private function cohort(string $gender): Cohort
    {
        return Cohort::query()->matching($gender, Cohort::OPEN)->first()
            ?? throw new RuntimeException("HPS benchmark seed refused: the {$gender} cohort does not exist.");
    }

    /**
     * Run the validator on exactly these bands (throws ValidationException).
     *
     * @param  list<array{label: string, score: int, lo: string|null, hi: string|null}>  $bands
     * @return array{test: TestDefinition, cohort: Cohort, scale: GradingScale, bands: list<array{label: string, score: int, lo: string|null, hi: string|null, position: int}>, note: string|null}
     */
    private function validated(TestDefinition $test, Cohort $cohort, array $bands, string $note): array
    {
        return $this->validator->validate(['test_id' => $test->id, 'cohort_id' => $cohort->id, 'bands' => $bands, 'note' => $note]);
    }

    /**
     * @param  array{test: TestDefinition, cohort: Cohort, scale: GradingScale, bands: list<array{label: string, score: int, lo: string|null, hi: string|null, position: int}>, note: string|null}  $data
     * @param  array{created: list<string>, unchanged: list<string>, kept: list<string>, sets: list<BenchmarkSet>}  $summary
     */
    private function writeUnlessActive(TestDefinition $test, array $data, array &$summary): BenchmarkSet
    {
        $cohort = $data['cohort'];
        $name = "{$test->key} · {$cohort->label()}";

        $current = BenchmarkSet::query()->active()->where('test_id', $test->id)->where('cohort_id', $cohort->id)->with('bands')->lockForUpdate()->first();

        if ($current !== null) {
            $planned = array_map(fn (array $band) => ['label' => $band['label'], 'score' => $band['score'], 'lo' => $band['lo'], 'hi' => $band['hi']], $data['bands']);
            $summary[$current->bandsArray() === $planned ? 'unchanged' : 'kept'][] = $name;

            return $current;
        }

        $summary['created'][] = $name;

        return $summary['sets'][] = $this->writer->write($test, $cohort, $data['scale'], $data['bands'], BenchmarkSource::Manual, note: $data['note']);
    }

    private function note(TestDefinition $test): string
    {
        $section = $test->gradingScale->key === GradingScale::SPRINT ? '§9.3' : '§9.2';

        return 'HPS default — adult, from '.HpsBenchmarks::SOURCE." {$section}.";
    }

    private function failure(TestDefinition $test, Cohort $cohort, InvalidArgumentException|ValidationException $exception): string
    {
        $message = $exception instanceof ValidationException
            ? implode(' ', array_merge(...array_values($exception->errors())))
            : $exception->getMessage();

        return "{$test->key} · {$cohort->label()}: {$message}";
    }

    /**
     * @param  list<string>  $errors
     */
    private function failIfAny(array $errors): void
    {
        if ($errors !== []) {
            throw new RuntimeException("HPS benchmark seed refused — nothing was seeded. Invalid set(s):\n - ".implode("\n - ", $errors));
        }
    }
}
