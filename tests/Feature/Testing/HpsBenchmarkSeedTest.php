<?php

namespace Tests\Feature\Testing;

use App\Enums\BenchmarkSource;
use App\Enums\BenchmarkStatus;
use App\Grading\BenchmarkBands;
use App\Grading\BenchmarkSetValidator;
use App\Grading\BenchmarkSetWriter;
use App\Grading\Hps\HpsBenchmarks;
use App\Grading\Hps\HpsBenchmarkSeeder;
use App\Grading\Hps\SchemaBenchmarkTables;
use App\Models\AuditLog;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\TestDefinition;
use App\Testing\TestingAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * The HPS adult battery (ported from the Hub's E4 suite, without the 15-18 derivation): the
 * schema's Open tables, every set through the validator, seeded on deploy by a migration.
 */
class HpsBenchmarkSeedTest extends TestCase
{
    use RefreshDatabase;

    private const TEN_M_MALE = ['Pass' => [null, '1.51', 3], 'Acceptable' => ['1.51', '2.01', 2], 'Poor' => ['2.01', null, 1]];

    private function set(string $testKey, string $gender): BenchmarkSet
    {
        return BenchmarkSet::query()
            ->active()
            ->whereHas('test', fn ($query) => $query->where('key', $testKey))
            ->whereHas('cohort', fn ($query) => $query->where('gender', $gender)->where('age_group', 'Open'))
            ->with(['bands', 'test.gradingScale.bands', 'cohort'])
            ->sole();
    }

    /**
     * A set's bands as compact rows: label => [lo, hi, score].
     *
     * @return array<string, array{0: string|null, 1: string|null, 2: int}>
     */
    private function bandMap(BenchmarkSet $set): array
    {
        return collect($set->bandsArray())->mapWithKeys(fn (array $band) => [$band['label'] => [$band['lo'], $band['hi'], $band['score']]])->all();
    }

    /**
     * The label of the band a result falls in, under lo ≤ x < hi (exact, in thousandths).
     */
    private function bandContaining(BenchmarkSet $set, string $value): ?string
    {
        $x = BenchmarkSetValidator::toThousandths($value);

        foreach ($set->bandsArray() as $band) {
            $lo = BenchmarkSetValidator::toThousandths($band['lo']);
            $hi = BenchmarkSetValidator::toThousandths($band['hi']);

            if (($lo === null || $lo <= $x) && ($hi === null || $x < $hi)) {
                return $band['label'];
            }
        }

        return null;
    }

    private function clearSeededBenchmarks(): void
    {
        DB::table('benchmark_bands')->delete();
        DB::table('benchmark_sets')->delete();
    }

    public function test_36_sets_seed_18_tests_by_2_genders_all_version_1_active_valid_and_gap_free(): void
    {
        $sets = BenchmarkSet::query()->with(['bands', 'test.gradingScale.bands', 'cohort'])->get();
        $validator = app(BenchmarkSetValidator::class);

        $this->assertCount(36, $sets);
        $this->assertTrue($sets->every(fn (BenchmarkSet $set) => $set->version === 1 && $set->status === BenchmarkStatus::Active));
        $this->assertTrue($sets->every(fn (BenchmarkSet $set) => $set->source === BenchmarkSource::Manual && $set->derived_from_id === null && $set->derivation === null));
        $this->assertCount(18, $sets->groupBy('test_id'));
        $this->assertCount(2, $sets->groupBy('cohort_id'));
        $this->assertCount(36, $sets->groupBy(fn (BenchmarkSet $set) => $set->test_id.'-'.$set->cohort_id));

        foreach ($sets as $set) {
            $name = "{$set->test->key} {$set->cohort->label()}";
            $bands = $set->bandsArray();

            // The validator passes the stored set…
            $this->assertSame([], $validator->bandErrors($set->test->direction, $set->test->gradingScale, $bands), $name);

            // …and, explicitly: open at both ends, every band meeting the next exactly, lo < hi.
            $this->assertNull($bands[0]['lo'], $name);
            $this->assertNull(end($bands)['hi'], $name);
            $this->assertSame($set->test->grading_scale_id, $set->scale_id, $name);

            $cuts = BenchmarkBands::cutsOf($bands); // throws on any gap or overlap
            $thousandths = array_map(fn (string $cut) => BenchmarkSetValidator::toThousandths($cut), $cuts);
            $ascending = $thousandths;
            sort($ascending);

            $this->assertSame($ascending, $thousandths, $name);
            $this->assertSame(count($thousandths), count(array_unique($thousandths)), $name);
        }
    }

    public function test_adults_only_two_cohorts_and_nothing_for_15_18(): void
    {
        $this->assertSame(
            [['Female', 'Open'], ['Male', 'Open']],
            Cohort::query()->orderBy('gender')->get()->map(fn (Cohort $cohort) => [$cohort->gender, $cohort->age_group])->all(),
        );

        $this->assertSame(0, Cohort::query()->where('age_group', '!=', 'Open')->count());
        $this->assertSame(0, BenchmarkSet::query()->whereHas('cohort', fn ($query) => $query->where('age_group', '15-18'))->count());

        // The label never shows an age group.
        $this->assertSame(['Female', 'Male'], Cohort::query()->orderBy('gender')->get()->map->label()->all());
    }

    public function test_spot_checks_match_the_schema_exactly(): void
    {
        $sit = $this->bandMap($this->set('sit_and_reach', 'Male'));
        $this->assertSame(['32', '42', 6], $sit['Very Good']);
        $this->assertSame(['42', null, 7], $sit['Excellent']);

        $tTest = $this->bandMap($this->set('t_test_agility', 'Male'));
        $this->assertSame([null, '9.01', 7], $tTest['Excellent']);
        $this->assertSame(['11.51', null, 1], $tTest['Very Poor']);

        $this->assertSame([
            'Pass' => [null, '1.01', 3],
            'Acceptable' => ['1.01', '1.51', 2],
            'Poor' => ['1.51', null, 1],
        ], $this->bandMap($this->set('sprint_5m', 'Male')));

        // Correction: Pro-Agility's 6-point band is "Very Good" — exactly one band scores 6.
        $this->assertSame(['Very Good'], $this->set('pro_agility', 'Male')->bands->where('score', 6)->pluck('label')->values()->all());

        // Correction: 5-0-5 female Very Poor = > 4.5 (so it starts at 4.51).
        $this->assertSame(['4.51', null, 1], $this->bandMap($this->set('five_0_five_agility', 'Female'))['Very Poor']);

        // Yo-Yo levels are recorded to 0.1: Excellent starts one 0.1 step above the bound.
        $maleYoyo = $this->set('yoyo_intermittent_recovery', 'Male');
        $femaleYoyo = $this->set('yoyo_intermittent_recovery', 'Female');
        $this->assertSame(['18.1', null, 7], $this->bandMap($maleYoyo)['Excellent']);
        $this->assertSame(['16.6', null, 7], $this->bandMap($femaleYoyo)['Excellent']);
        $this->assertSame('Excellent', $this->bandContaining($maleYoyo, '18.1'));
        $this->assertSame('Very Good', $this->bandContaining($maleYoyo, '18.0'));
        $this->assertSame('Good', $this->bandContaining($maleYoyo, '15.4'));
        $this->assertSame('Very Good', $this->bandContaining($femaleYoyo, '16.5'));

        // 10m Sprint · Male holds the schema values (the Hub needed a correction migration).
        $this->assertSame(self::TEN_M_MALE, $this->bandMap($this->set('sprint_10m', 'Male')));

        // Correction: the Ergo Rower's rebuilt contiguous bands (minutes).
        $this->assertSame(['1.2', '1.3', '1.4', '1.8', '2', '2.2'], BenchmarkBands::cutsOf($this->set('ergo_rower_500m', 'Male')->bandsArray()));

        // The three sprints use sprint_3; everything else standard_7.
        foreach (BenchmarkSet::query()->with(['test', 'scale'])->get() as $set) {
            $this->assertSame(str_starts_with($set->test->key, 'sprint_') ? 'sprint_3' : 'standard_7', $set->scale->key, $set->test->key);
        }
    }

    public function test_the_transcribed_tables_match_the_committed_schema_document_exactly(): void
    {
        $schema = (string) file_get_contents(base_path('docs/hps-performance-engine-schema.md'));
        $printed = SchemaBenchmarkTables::parse($schema, '### 9.2', '### 9.4');

        $this->assertEqualsCanonicalizing(array_keys(HpsBenchmarks::OPEN), array_keys($printed));

        foreach (HpsBenchmarks::OPEN as $key => $byGender) {
            $this->assertEquals($byGender, $printed[$key], $key);
        }
    }

    public function test_the_deploy_seed_is_audited_once_with_no_actor(): void
    {
        $entry = AuditLog::query()->where('action', TestingAudit::BENCHMARK_SEED_RUN)->sole();

        $this->assertNull($entry->actor_id);
        $this->assertSame(36, $entry->metadata['created']);
        $this->assertCount(36, $entry->metadata['sets']);
        $this->assertSame('Open', $entry->metadata['sets'][0]['cohort']['age_group']);
    }

    public function test_seeding_is_idempotent_and_never_overwrites_an_edited_set(): void
    {
        $seeder = app(HpsBenchmarkSeeder::class);
        $before = BenchmarkSet::query()->orderBy('id')->pluck('version', 'id')->all();

        $summary = $seeder->seed();
        $this->assertSame([], $summary['created']);
        $this->assertCount(36, $summary['unchanged']);
        $this->assertSame([], $summary['kept']);
        $this->assertSame($before, BenchmarkSet::query()->orderBy('id')->pluck('version', 'id')->all());

        // The owner publishes version 2 of one set; a re-run keeps it and adds nothing.
        $set = $this->set('sprint_10m', 'Male');
        $data = app(BenchmarkSetValidator::class)->validate([
            'test_id' => $set->test_id,
            'cohort_id' => $set->cohort_id,
            'bands' => BenchmarkBands::fromCuts($set->test->gradingScale, $set->test->direction, ['1.55', '2.05']),
        ]);
        app(BenchmarkSetWriter::class)->write($data['test'], $data['cohort'], $data['scale'], $data['bands'], current: $set);

        $summary = $seeder->seed();
        $this->assertSame(['sprint_10m · Male'], $summary['kept']);
        $this->assertSame([], $summary['created']);
        $this->assertSame(37, BenchmarkSet::query()->count());
        $this->assertSame(2, $this->set('sprint_10m', 'Male')->version);

        // A pair with NO active set (retired) is filled again with the seed, as the next version.
        $retired = $this->set('sprint_20m', 'Female');
        $retired->forceFill(['status' => BenchmarkStatus::Superseded, 'superseded_at' => now()])->save();

        $summary = $seeder->seed();
        $this->assertSame(['sprint_20m · Female'], $summary['created']);
        $this->assertSame(2, $this->set('sprint_20m', 'Female')->version);
        $this->assertSame(
            $seeder->openBands(TestDefinition::query()->where('key', 'sprint_20m')->with('gradingScale.bands')->firstOrFail(), 'Female'),
            $this->set('sprint_20m', 'Female')->bandsArray(),
        );
    }

    public function test_restore_seed_republishes_a_drifted_set_as_a_new_version_and_is_otherwise_a_no_op(): void
    {
        $seeder = app(HpsBenchmarkSeeder::class);

        $this->assertSame([], $seeder->restoreSeed('sprint_10m', ['Male', 'Female'], 'Nothing to do.'));

        $set = $this->set('sprint_10m', 'Male');
        $data = app(BenchmarkSetValidator::class)->validate([
            'test_id' => $set->test_id,
            'cohort_id' => $set->cohort_id,
            'bands' => BenchmarkBands::fromCuts($set->test->gradingScale, $set->test->direction, ['1.55', '2.05']),
        ]);
        app(BenchmarkSetWriter::class)->write($data['test'], $data['cohort'], $data['scale'], $data['bands'], current: $set);

        $changes = $seeder->restoreSeed('sprint_10m', ['Male', 'Female'], 'Correction.');

        $this->assertCount(1, $changes);
        $this->assertSame(2, $changes[0]['from']->version);
        $this->assertSame(3, $changes[0]['to']->version);
        $this->assertSame(self::TEN_M_MALE, $this->bandMap($this->set('sprint_10m', 'Male')));
        // The edited version is kept, superseded — never edited in place.
        $this->assertSame(3, BenchmarkSet::query()->where('test_id', $set->test_id)->where('cohort_id', $set->cohort_id)->count());
    }

    public function test_the_seeder_fails_loudly_and_seeds_nothing_when_any_set_is_invalid(): void
    {
        $this->clearSeededBenchmarks();
        $seeder = app(HpsBenchmarkSeeder::class);

        // A test whose direction no longer matches its printed table: rejected, nothing written.
        DB::table('test_definitions')->where('key', 'sit_and_reach')->update(['direction' => 'lowerIsBetter']);

        try {
            $seeder->seed();
            $this->fail('The seeder accepted an invalid set.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('nothing was seeded', $exception->getMessage());
            $this->assertStringContainsString('sit_and_reach · Male', $exception->getMessage());
        }

        $this->assertSame(0, BenchmarkSet::query()->count());
        DB::table('test_definitions')->where('key', 'sit_and_reach')->update(['direction' => 'higherIsBetter']);

        // An inactive cohort refuses the whole run.
        DB::table('cohorts')->where('gender', 'Female')->update(['active' => false]);

        try {
            $seeder->seed();
            $this->fail('The seeder seeded an inactive cohort.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('The cohort “Female” is inactive.', $exception->getMessage());
        }

        $this->assertSame(0, BenchmarkSet::query()->count());
        DB::table('cohorts')->update(['active' => true]);

        // An unknown unit has no precision step: refused, not guessed.
        DB::table('test_definitions')->where('key', 'hand_grip_dynamometer')->update(['unit' => 'lbs']);

        try {
            $seeder->seed();
            $this->fail('The seeder guessed a precision step.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('No precision step for the unit “lbs”', $exception->getMessage());
        }

        $this->assertSame(0, BenchmarkSet::query()->count());

        // Fixed: everything seeds.
        DB::table('test_definitions')->where('key', 'hand_grip_dynamometer')->update(['unit' => 'kg']);
        $this->assertCount(36, $seeder->seed()['created']);
    }

    public function test_a_missing_test_definition_refuses_the_seed(): void
    {
        $this->clearSeededBenchmarks();
        DB::table('test_definitions')->where('key', 'ergo_rower_500m')->delete();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('missing test definition(s) ergo_rower_500m');

        app(HpsBenchmarkSeeder::class)->seed();
    }
}
