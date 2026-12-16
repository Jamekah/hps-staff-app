<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The benchmark set a campaign grades one test × cohort with (Phase 2, E6a): whatever the E3
 * resolver returned as ACTIVE when the battery was set — the cohort's own set, the same
 * gender's Open set (cohort_fallback), or none (flag "no_benchmark").
 *
 * Immutable: a later super-admin benchmark edit never changes a campaign's pins. Pins are only
 * replaced wholesale when an UNLOCKED battery is edited (the campaign actions). Reached only
 * through its campaign, which carries the organisation scope.
 *
 * @property int $id
 * @property int $campaign_id
 * @property int $test_definition_id
 * @property int $cohort_id
 * @property int|null $benchmark_set_id
 * @property bool $cohort_fallback
 * @property string|null $flag
 * @property Carbon|null $created_at
 * @property-read Campaign $campaign
 * @property-read TestDefinition $test
 * @property-read Cohort $cohort
 * @property-read BenchmarkSet|null $benchmarkSet
 */
class CampaignBenchmarkPin extends Model
{
    public const UPDATED_AT = null;

    public const FLAG_NO_BENCHMARK = 'no_benchmark';

    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Benchmark pins are immutable for the campaign’s life.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cohort_fallback' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<TestDefinition, $this>
     */
    public function test(): BelongsTo
    {
        return $this->belongsTo(TestDefinition::class, 'test_definition_id');
    }

    /**
     * @return BelongsTo<Cohort, $this>
     */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /**
     * @return BelongsTo<BenchmarkSet, $this>
     */
    public function benchmarkSet(): BelongsTo
    {
        return $this->belongsTo(BenchmarkSet::class);
    }
}
