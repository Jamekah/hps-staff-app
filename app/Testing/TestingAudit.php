<?php

namespace App\Testing;

use App\Models\AuditLog;
use App\Models\BenchmarkSet;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The single writer of the Testing audit log (Phase 7). The Hub split this between
 * App\SuperAdmin\Audit (catalogue changes) and App\Testing\TestingAudit (session and report
 * events), both carrying an organisation; HPS has one organisation, so the two are merged here
 * and the organisation is gone. The action names are the Hub's, so entries read the same.
 */
class TestingAudit
{
    // Benchmark catalogue: grade vocabulary and grading scales.
    public const GRADE_TIER_CREATED = 'grade_tier.created';

    public const GRADE_TIER_UPDATED = 'grade_tier.updated';

    public const GRADE_TIER_DELETED = 'grade_tier.deleted';

    public const GRADING_SCALE_CREATED = 'grading_scale.created';

    public const GRADING_SCALE_UPDATED = 'grading_scale.updated';

    public const GRADING_SCALE_DELETED = 'grading_scale.deleted';

    // Benchmark catalogue: test definitions and their guidance.
    public const TEST_DEFINITION_CREATED = 'test_definition.created';

    public const TEST_DEFINITION_UPDATED = 'test_definition.updated';

    public const TEST_DEFINITION_DELETED = 'test_definition.deleted';

    // Benchmark catalogue: cohorts and versioned benchmark sets.
    public const COHORT_CREATED = 'cohort.created';

    public const COHORT_UPDATED = 'cohort.updated';

    public const COHORT_DELETED = 'cohort.deleted';

    /** Version 1 (or the first after a retirement) of a test × cohort benchmark. */
    public const BENCHMARK_SET_CREATED = 'benchmark_set.created';

    /** A new version replaced the active one (copy-on-write; the old one is superseded). */
    public const BENCHMARK_SET_UPDATED = 'benchmark_set.updated';

    /** The active version was retired with no replacement. */
    public const BENCHMARK_SET_SUPERSEDED = 'benchmark_set.superseded';

    /** A run of the HPS adult benchmark seed that wrote sets: each set and its bands. */
    public const BENCHMARK_SEED_RUN = 'benchmark_seed.run';

    // Sessions and reports.
    public const SESSION_FINALISED = 'testing_session.finalised';

    public const SESSION_REOPENED = 'testing_session.reopened';

    public const REPORT_DOWNLOADED = 'testing_report.downloaded';

    /**
     * @param  User|null  $actor  null only for migrations and console commands
     * @param  array<string, mixed>  $metadata
     */
    public static function record(?User $actor, string $action, ?Model $target = null, array $metadata = []): AuditLog
    {
        $entry = new AuditLog;
        $entry->forceFill([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $target === null ? null : class_basename($target),
            'target_id' => $target?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
            // No IP for console-originated entries (migrations, artisan); tests and web requests record it.
            'ip_address' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ])->save();

        return $entry;
    }

    /**
     * Audits a run of the HPS adult benchmark seed (made by the system, not a person): ONE entry
     * for the run, listing every set it wrote with its bands. A run that wrote nothing is not
     * logged. (The Hub's BenchmarkCatalogue::auditSeedRun, without the derivation fields.)
     *
     * @param  iterable<BenchmarkSet>  $sets
     */
    public static function recordSeedRun(iterable $sets, string $reason): ?AuditLog
    {
        $entries = [];

        foreach ($sets as $set) {
            $set->loadMissing(['test', 'cohort', 'scale', 'bands']);

            $entries[] = [
                'set_id' => $set->id,
                'test' => $set->test->key,
                'cohort' => ['gender' => $set->cohort->gender, 'age_group' => $set->cohort->age_group],
                'scale' => $set->scale->key,
                'version' => $set->version,
                'source' => $set->source->value,
                'written_at' => $set->created_at?->toIso8601String(),
                'new' => ['bands' => $set->bandsArray()],
            ];
        }

        if ($entries === []) {
            return null;
        }

        return static::record(null, self::BENCHMARK_SEED_RUN, null, [
            'reason' => $reason,
            'created' => count($entries),
            'sets' => $entries,
        ]);
    }
}
