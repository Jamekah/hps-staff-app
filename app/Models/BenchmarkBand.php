<?php

namespace App\Models;

use App\Grading\BenchmarkSetValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One band of a benchmark set (Phase 2, E3): a result x falls in it when lo ≤ x < hi, with a
 * null lo meaning −∞ (the lowest band) and a null hi meaning +∞ (the highest band). The label
 * and score are copied from the grading scale when the set is published. Immutable.
 *
 * @property int $id
 * @property int $benchmark_set_id
 * @property string $label
 * @property int $score
 * @property string|null $lo Decimal string (3 places); null = −∞.
 * @property string|null $hi Decimal string (3 places); null = +∞.
 * @property int $position 1 = lowest values on the measurement axis.
 * @property-read BenchmarkSet $benchmarkSet
 */
class BenchmarkBand extends Model
{
    public $timestamps = false;

    /**
     * Nothing is mass assignable: rows are written server-side by the catalogue service.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Benchmark bands are immutable: publish a new version of the set instead.');
        });

        static::deleting(function (): void {
            throw new LogicException('Benchmark bands are never deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'lo' => 'decimal:3',
            'hi' => 'decimal:3',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<BenchmarkSet, $this>
     */
    public function benchmarkSet(): BelongsTo
    {
        return $this->belongsTo(BenchmarkSet::class);
    }

    /**
     * The lower bound in canonical form ("12.5", not "12.500"); null = −∞.
     */
    public function lowerBound(): ?string
    {
        return BenchmarkSetValidator::canonical($this->lo);
    }

    /**
     * The upper bound in canonical form; null = +∞.
     */
    public function upperBound(): ?string
    {
        return BenchmarkSetValidator::canonical($this->hi);
    }
}
