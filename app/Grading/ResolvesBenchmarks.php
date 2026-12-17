<?php

namespace App\Grading;

use App\Enums\Gender;
use App\Models\TestDefinition;

/**
 * Finds the active benchmark set for a test and an athlete's cohort (exact → same-gender Open →
 * none). The grading engine (E5) depends on this contract only, so it can grade against the
 * database (BenchmarkResolver) or against sets held in memory.
 */
interface ResolvesBenchmarks
{
    public function resolveBenchmarkSet(TestDefinition|int $test, Gender|string $gender, string $ageGroup): BenchmarkResolution;
}
