<?php

namespace App\Testing\Catalogue;

use App\Grading\BenchmarkSetValidator;
use App\Grading\BenchmarkSetWriter;
use App\Models\BenchmarkSet;
use App\Testing\TestingAudit;
use Illuminate\Support\Facades\DB;

/**
 * The only write path for benchmark sets — the owner's alone (manage-benchmarks). Ported from
 * the Hub's SuperAdmin\BenchmarkCatalogue without derivation, retiring or organisations.
 *
 * Nothing becomes active unless BenchmarkSetValidator passes it. Versioning is copy-on-write per
 * test × gender: publishing over an active set writes version + 1 and supersedes the old row in
 * the same transaction; superseded rows and their bands are never changed or deleted. Campaigns
 * keep grading with the versions they pinned, so an edit reaches new campaigns only. Every
 * publish is in the Testing log with the set's identity, version and old → new bands.
 */
class BenchmarkCatalogue
{
    use AuthorisesOwner;

    public function __construct(private BenchmarkSetValidator $validator, private BenchmarkSetWriter $writer) {}

    /**
     * Publish bands for a test × gender: version 1, or a new version replacing the active one.
     * Bands identical to the active version write nothing and return the active version.
     *
     * @param  array<string, mixed>  $input  test_id, cohort_id, bands (label, score, lo, hi), note
     */
    public function publish(array $input): BenchmarkSet
    {
        $actor = $this->authoriseOwner();
        $data = $this->validator->validate($input);

        return DB::transaction(function () use ($actor, $data): BenchmarkSet {
            $test = $data['test'];
            $cohort = $data['cohort'];

            $current = BenchmarkSet::query()
                ->active()
                ->where('test_id', $test->id)
                ->where('cohort_id', $cohort->id)
                ->with('bands')
                ->lockForUpdate()
                ->first();

            $bands = array_map(fn (array $band) => ['label' => $band['label'], 'score' => $band['score'], 'lo' => $band['lo'], 'hi' => $band['hi']], $data['bands']);

            if ($current !== null && $current->bandsArray() === $bands) {
                return $current;
            }

            $set = $this->writer->write($test, $cohort, $data['scale'], $data['bands'], current: $current, note: $data['note'], createdBy: $actor->id);

            $identity = [
                'test' => $test->key,
                'cohort' => ['gender' => $cohort->gender, 'age_group' => $cohort->age_group],
                'scale' => $data['scale']->key,
                'source' => $set->source->value,
                'note' => $data['note'],
            ];

            if ($current !== null) {
                TestingAudit::record($actor, TestingAudit::BENCHMARK_SET_UPDATED, $set, [
                    ...$identity,
                    'superseded_set_id' => $current->id,
                    'changes' => [
                        'version' => ['from' => $current->version, 'to' => $set->version],
                        'bands' => ['from' => $current->bandsArray(), 'to' => $set->bandsArray()],
                    ],
                ]);
            } else {
                TestingAudit::record($actor, TestingAudit::BENCHMARK_SET_CREATED, $set, [
                    ...$identity,
                    'version' => $set->version,
                    'new' => ['bands' => $set->bandsArray()],
                ]);
            }

            return $set;
        });
    }
}
