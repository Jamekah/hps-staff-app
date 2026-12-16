<?php

namespace App\Grading;

use App\Enums\Gender;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\TestDefinition;

/**
 * Finds the benchmark set that grades a result (Phase 2, E3) — what the grading engine (E5)
 * and result capture (E7) call. In order:
 *
 *  1. the ACTIVE set for (test, gender, age group);
 *  2. otherwise the ACTIVE set for (test, gender, Open) — a cohort fallback;
 *  3. otherwise none: the caller records the result UNGRADED (grade null, score 0, flagged).
 *     A grade is never guessed.
 *
 * Resolution never crosses gender and never returns a superseded version. Gender and age group
 * match ignoring letter case, so an athlete's Gender::Male finds the "Male" cohort.
 */
class BenchmarkResolver implements ResolvesBenchmarks
{
    public function resolveBenchmarkSet(TestDefinition|int $test, Gender|string $gender, string $ageGroup): BenchmarkResolution
    {
        $testId = $test instanceof TestDefinition ? $test->id : $test;
        $gender = $gender instanceof Gender ? $gender->value : $gender;

        $exact = $this->activeSet($testId, $gender, $ageGroup);

        if ($exact !== null) {
            return new BenchmarkResolution($exact, false, $gender, $ageGroup);
        }

        if (strcasecmp(trim($ageGroup), Cohort::OPEN) !== 0) {
            $open = $this->activeSet($testId, $gender, Cohort::OPEN);

            if ($open !== null) {
                return new BenchmarkResolution($open, true, $gender, $ageGroup);
            }
        }

        return new BenchmarkResolution(null, false, $gender, $ageGroup);
    }

    /**
     * Resolve for an athlete's assigned cohort.
     */
    public function resolveForCohort(TestDefinition|int $test, Cohort $cohort): BenchmarkResolution
    {
        return $this->resolveBenchmarkSet($test, $cohort->gender, $cohort->age_group);
    }

    private function activeSet(int $testId, string $gender, string $ageGroup): ?BenchmarkSet
    {
        return BenchmarkSet::query()
            ->active()
            ->where('test_id', $testId)
            ->whereHas('cohort', fn ($query) => $query->matching($gender, $ageGroup))
            ->with(['bands', 'cohort'])
            ->first();
    }
}
