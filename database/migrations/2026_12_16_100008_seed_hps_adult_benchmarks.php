<?php

use App\Grading\Hps\HpsBenchmarkSeeder;
use App\Testing\TestingAudit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Phase 7: seeds the 36 HPS adult benchmark sets (18 tests × Male / Female) on deploy.
 *
 * This is a migration, not a seeder, because Laravel Cloud runs `migrate` on deploy but never
 * runs seeders. Unlike the other data migrations it uses application code on purpose: every
 * set must pass App\Grading\BenchmarkSetValidator, and if any one fails the whole seed throws
 * and nothing is written — the deploy fails loudly rather than grading against a broken table.
 *
 * Idempotent: a test × cohort that already has an active set is left alone.
 *
 * The Hub's later correction migrations (Yo-Yo top band, 10m sprint) are not needed: they
 * re-published the same in-code tables this seed reads, so a new database already has them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $summary = app(HpsBenchmarkSeeder::class)->seed();

            TestingAudit::recordSeedRun($summary['sets'], 'HPS adult benchmark battery seeded on deploy (Phase 7).');
        });
    }

    /**
     * Benchmark sets are never deleted (graded results stamp them), so this does nothing.
     */
    public function down(): void {}
};
