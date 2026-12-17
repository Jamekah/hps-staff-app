<?php

namespace App\Models;

use App\Enums\GradingScaleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use LogicException;

/**
 * A grading scale (Phase 2): an ordered set of grade bands defining which labels exist and
 * what each is worth. Benchmark sets (E3) define the cut points; the scale defines the points.
 *
 * GLOBAL platform configuration — no organisation, no tenant scope. Readable by every signed-in
 * user; written only by the super admin, through the audited grading catalogue service, and
 * always checked by App\Grading\GradingScaleValidator. System scales (standard_7, sprint_3,
 * overall_6) can be deactivated but never hard-deleted.
 *
 * @property int $id
 * @property string $key Unique, e.g. "standard_7".
 * @property string $name
 * @property GradingScaleType $type
 * @property int|null $score_max Null for a label-only scale (overall_6 classifies Total %).
 * @property bool $active
 * @property bool $is_system
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, GradingScaleBand> $bands
 */
class GradingScale extends Model
{
    /** The default scale for ordinal tests. */
    public const STANDARD = 'standard_7';

    public const SPRINT = 'sprint_3';

    public const OVERALL = 'overall_6';

    /**
     * Nothing is mass assignable: rows are written server-side by the catalogue service.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::deleting(function (GradingScale $scale): void {
            if ($scale->is_system) {
                throw new LogicException('System grading scales can be deactivated but never deleted.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GradingScaleType::class,
            'score_max' => 'integer',
            'active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * The tests this scale grades.
     *
     * @return HasMany<TestDefinition, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(TestDefinition::class, 'grading_scale_id');
    }

    /**
     * Bands ordered worst (position 1) to best.
     *
     * @return HasMany<GradingScaleBand, $this>
     */
    public function bands(): HasMany
    {
        return $this->hasMany(GradingScaleBand::class, 'scale_id')->orderBy('position');
    }

    public function awardsPoints(): bool
    {
        return $this->score_max !== null;
    }

    /**
     * The band with this label, if the scale has one (E3 checks benchmark bands against it).
     */
    public function bandLabelled(string $label): ?GradingScaleBand
    {
        return $this->bands->first(fn (GradingScaleBand $band) => $band->label === $label);
    }

    /**
     * The bands as plain arrays, in position order (the validator's input shape; audit snapshots).
     *
     * @return list<array{label: string, score: int|null}>
     */
    public function bandsArray(): array
    {
        return array_values($this->bands
            ->map(fn (GradingScaleBand $band) => ['label' => $band->label, 'score' => $band->score])
            ->all());
    }
}
