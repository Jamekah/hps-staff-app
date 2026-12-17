<?php

namespace App\Testing;

use App\Models\AuditLog;
use Illuminate\Support\Str;

/**
 * Turns Testing log entries into plain words for the owner's History tab: what happened, to
 * what, and each change old → new. Reads only the entry's own metadata (written when it
 * happened), plus test names looked up once per page.
 */
class AuditHistory
{
    /** Changes to the test catalogue: benchmarks, tests, scales and the seed run. */
    public const CATALOGUE_ACTIONS = [
        TestingAudit::BENCHMARK_SET_CREATED,
        TestingAudit::BENCHMARK_SET_UPDATED,
        TestingAudit::BENCHMARK_SET_SUPERSEDED,
        TestingAudit::BENCHMARK_SEED_RUN,
        TestingAudit::TEST_DEFINITION_CREATED,
        TestingAudit::TEST_DEFINITION_UPDATED,
        TestingAudit::TEST_DEFINITION_DELETED,
        TestingAudit::GRADING_SCALE_CREATED,
        TestingAudit::GRADING_SCALE_UPDATED,
        TestingAudit::GRADING_SCALE_DELETED,
        TestingAudit::GRADE_TIER_CREATED,
        TestingAudit::GRADE_TIER_UPDATED,
        TestingAudit::GRADE_TIER_DELETED,
        TestingAudit::COHORT_CREATED,
        TestingAudit::COHORT_UPDATED,
        TestingAudit::COHORT_DELETED,
    ];

    private const FIELDS = [
        'trial_kind' => 'Trials',
        'trial_count' => 'Number of trials',
        'trial_fields' => 'Parts',
        'result_rule' => 'Result',
        'direction' => 'Better results are',
        'bilateral' => 'Left and right',
        'grading_scale' => 'Grading scale',
        'active' => 'On',
        'notes' => 'Internal notes',
        'description' => 'What it measures',
        'instructions' => 'How to run it',
        'video_tutorial_url' => 'Video link',
        'sample_image_path' => 'Sample image',
        'score_max' => 'Maximum points',
        'type' => 'Band names',
    ];

    /**
     * @param  array<string, string>  $testNames  test key → name
     * @return array{title: string, note: string|null, changes: list<array{field: string, from: string|list<string>, to: string|list<string>}>, bands: list<string>}
     */
    public static function describe(AuditLog $entry, array $testNames): array
    {
        $m = $entry->metadata ?? [];
        $test = fn (?string $key) => $key === null ? 'a test' : ($testNames[$key] ?? $key);
        $cell = fn () => $test($m['test'] ?? null).' · '.($m['cohort']['gender'] ?? '?');
        $version = $m['changes']['version']['to'] ?? $m['version'] ?? null;

        $title = match ($entry->action) {
            TestingAudit::BENCHMARK_SET_CREATED => 'Published '.$cell().', version '.$version,
            TestingAudit::BENCHMARK_SET_UPDATED => 'Published '.$cell().', version '.$version.' (replacing version '.($m['changes']['version']['from'] ?? '?').')',
            TestingAudit::BENCHMARK_SET_SUPERSEDED => 'Retired '.$cell().', version '.$version,
            TestingAudit::BENCHMARK_SEED_RUN => 'Set up the adult benchmarks ('.($m['created'] ?? 0).' versions)',
            TestingAudit::TEST_DEFINITION_CREATED => 'Added the test '.$test($m['key'] ?? null),
            TestingAudit::TEST_DEFINITION_UPDATED => 'Changed the test '.$test($m['key'] ?? null),
            TestingAudit::TEST_DEFINITION_DELETED => 'Deleted the test '.($m['old']['name'] ?? $m['key'] ?? ''),
            TestingAudit::GRADING_SCALE_CREATED => 'Added the scale '.($m['new']['name'] ?? $m['key'] ?? ''),
            TestingAudit::GRADING_SCALE_UPDATED => 'Changed the scale '.($m['key'] ?? ''),
            TestingAudit::GRADING_SCALE_DELETED => 'Deleted the scale '.($m['old']['name'] ?? $m['key'] ?? ''),
            TestingAudit::SESSION_FINALISED => 'Finalised the session “'.($m['title'] ?? '').'”',
            TestingAudit::SESSION_REOPENED => 'Reopened the session “'.($m['title'] ?? '').'”',
            TestingAudit::REPORT_DOWNLOADED => 'Downloaded '.(($m['report'] ?? '') === 'athlete' ? 'an athlete report' : 'a session report')
                .(isset($m['session']) ? ' (“'.$m['session'].'”)' : ''),
            default => Str::of($entry->action)->replace(['.', '_'], ' ')->ucfirst()->toString(),
        };

        $changes = [];
        foreach ($m['changes'] ?? [] as $field => $change) {
            if (in_array($field, ['version', 'bands'], true) || ! is_array($change)) {
                continue;
            }
            $changes[] = ['field' => self::FIELDS[$field] ?? Str::of($field)->replace('_', ' ')->ucfirst()->toString(), 'from' => self::value($change['from'] ?? null), 'to' => self::value($change['to'] ?? null)];
        }

        if (isset($m['changes']['bands'])) {
            $changes[] = ['field' => 'Bands', 'from' => self::bands($m['changes']['bands']['from'] ?? []), 'to' => self::bands($m['changes']['bands']['to'] ?? [])];
        }

        return [
            'title' => $title,
            'note' => $m['note'] ?? $m['reason'] ?? null,
            'changes' => $changes,
            // What a new benchmark version or scale started with.
            'bands' => is_array($m['new']['bands'] ?? null) ? self::bands($m['new']['bands']) : [],
        ];
    }

    /**
     * Bands as readable lines ("Good: 21 to under 32").
     *
     * @param  mixed  $bands
     * @return list<string>
     */
    public static function bands($bands): array
    {
        if (! is_array($bands)) {
            return [];
        }

        return array_values(array_map(function ($band): string {
            if (! is_array($band)) {
                return (string) json_encode($band);
            }
            $lo = $band['lo'] ?? null;
            $hi = $band['hi'] ?? null;
            $range = match (true) {
                ! array_key_exists('lo', $band) && ! array_key_exists('hi', $band) => (isset($band['score']) ? $band['score'].' pts' : ''),
                $lo === null && $hi === null => 'any result',
                $lo === null => 'below '.$hi,
                $hi === null => $lo.' or more',
                default => $lo.' to under '.$hi,
            };

            return trim(($band['label'] ?? '?').': '.$range, ': ');
        }, $bands));
    }

    /**
     * @return string|list<string>
     */
    private static function value(mixed $value): string|array
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) && array_is_list($value) && isset($value[0]) && is_array($value[0]) => self::bands($value),
            is_array($value) => implode(', ', array_map(fn ($item) => is_scalar($item) ? (string) $item : (string) json_encode($item), $value)),
            default => Str::limit((string) $value, 160),
        };
    }
}
