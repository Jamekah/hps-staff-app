<?php

namespace App\Grading;

use App\Enums\BenchmarkSource;
use App\Enums\BenchmarkStatus;
use App\Models\BenchmarkBand;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use Illuminate\Support\Facades\DB;

/**
 * Writes one benchmark set version, copy-on-write (Phase 2, E3/E4): supersedes the current
 * active version (if any) and inserts version max + 1 with its bands.
 *
 * Shared by the super admin's catalogue service and the HPS seed. It does NOT authorise or
 * validate — callers must already have run BenchmarkSetValidator on exactly these bands.
 */
class BenchmarkSetWriter
{
    /**
     * @param  list<array{label: string, score: int, lo: string|null, hi: string|null, position: int}>  $bands  validated
     * @param  array<string, mixed>|null  $derivation  the inputs that reproduce a derived set
     */
    public function write(
        TestDefinition $test,
        Cohort $cohort,
        GradingScale $scale,
        array $bands,
        BenchmarkSource $source = BenchmarkSource::Manual,
        ?BenchmarkSet $current = null,
        ?BenchmarkSet $derivedFrom = null,
        ?array $derivation = null,
        ?string $note = null,
        ?int $createdBy = null,
    ): BenchmarkSet {
        return DB::transaction(function () use ($test, $cohort, $scale, $bands, $source, $current, $derivedFrom, $derivation, $note, $createdBy): BenchmarkSet {
            $version = (int) BenchmarkSet::query()->where('test_id', $test->id)->where('cohort_id', $cohort->id)->max('version') + 1;

            // Supersede first: the database allows only one active row per test × cohort.
            $current?->forceFill(['status' => BenchmarkStatus::Superseded, 'superseded_at' => now()])->save();

            $set = new BenchmarkSet;
            $set->forceFill([
                'test_id' => $test->id,
                'cohort_id' => $cohort->id,
                'scale_id' => $scale->id,
                'version' => $version,
                'status' => BenchmarkStatus::Active,
                'source' => $source,
                'derived_from_id' => $derivedFrom?->id,
                'derivation' => $derivation,
                'created_by' => $createdBy,
                'note' => $note,
                'created_at' => now(),
            ])->save();

            foreach ($bands as $band) {
                $row = new BenchmarkBand;
                $row->forceFill([
                    'benchmark_set_id' => $set->id,
                    'label' => $band['label'],
                    'score' => $band['score'],
                    'lo' => $band['lo'],
                    'hi' => $band['hi'],
                    'position' => $band['position'],
                ])->save();
            }

            return $set->load('bands');
        });
    }
}
