<?php

namespace App\Models;

use App\Enums\BenchmarkSource;
use App\Enums\BenchmarkStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use LogicException;

/**
 * One VERSION of the benchmark for a test × cohort (Phase 2, E3): contiguous, exhaustive bands
 * under the canonical convention lo ≤ x < hi, each carrying the label and score it awards.
 *
 * GLOBAL platform configuration — no organisation, no tenant scope. Readable by every signed-in
 * user; written only by the super admin through the audited benchmark catalogue service, and
 * only after App\Grading\BenchmarkSetValidator passes it.
 *
 * Copy-on-write: a set is never edited in place. Publishing a change writes a new version and
 * supersedes the old one; the only change a stored row ever accepts is active → superseded.
 * Sets are never deleted, so a graded result (E7) can always reload the exact version it
 * stamped.
 *
 * @property int $id
 * @property int $test_id
 * @property int $cohort_id
 * @property int $scale_id Always the test's grading scale at publish time.
 * @property int $version 1, 2, … per test × cohort.
 * @property BenchmarkStatus $status
 * @property BenchmarkSource $source
 * @property int|null $derived_from_id The set the derivation tooling (E4) started from.
 * @property array<string, mixed>|null $derivation The inputs that reproduce a derived set (coefficient, rounding, parent cuts).
 * @property int|null $created_by
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $superseded_at
 * @property-read TestDefinition $test
 * @property-read Cohort $cohort
 * @property-read GradingScale $scale
 * @property-read User|null $creator
 * @property-read Collection<int, BenchmarkBand> $bands
 */
class BenchmarkSet extends Model
{
    public const UPDATED_AT = null;

    /**
     * Nothing is mass assignable: rows are written server-side by the catalogue service.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (BenchmarkSet $set): void {
            $retiring = $set->getOriginal('status') === BenchmarkStatus::Active
                && $set->status === BenchmarkStatus::Superseded
                && array_diff(array_keys($set->getDirty()), ['status', 'superseded_at']) === [];

            if (! $retiring) {
                throw new LogicException('Benchmark sets are immutable: publish a new version instead.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Benchmark sets are never deleted: supersede them instead.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => BenchmarkStatus::class,
            'source' => BenchmarkSource::class,
            'derivation' => 'array',
            'created_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TestDefinition, $this>
     */
    public function test(): BelongsTo
    {
        return $this->belongsTo(TestDefinition::class, 'test_id');
    }

    /**
     * @return BelongsTo<Cohort, $this>
     */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /**
     * @return BelongsTo<GradingScale, $this>
     */
    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'scale_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<BenchmarkSet, $this>
     */
    public function derivedFrom(): BelongsTo
    {
        return $this->belongsTo(BenchmarkSet::class, 'derived_from_id');
    }

    /**
     * Bands along the measurement axis, lowest values first.
     *
     * @return HasMany<BenchmarkBand, $this>
     */
    public function bands(): HasMany
    {
        return $this->hasMany(BenchmarkBand::class)->orderBy('position');
    }

    /**
     * @param  Builder<BenchmarkSet>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', BenchmarkStatus::Active);
    }

    public function isActive(): bool
    {
        return $this->status === BenchmarkStatus::Active;
    }

    /**
     * The bands in the validator's input shape (also the audit snapshot), lowest values first.
     *
     * @return list<array{label: string, score: int, lo: string|null, hi: string|null}>
     */
    public function bandsArray(): array
    {
        return array_values($this->bands
            ->map(fn (BenchmarkBand $band) => ['label' => $band->label, 'score' => $band->score, 'lo' => $band->lowerBound(), 'hi' => $band->upperBound()])
            ->all());
    }
}
