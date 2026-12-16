<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A cohort (ported from the Hub): the population a benchmark set is written for — gender × age
 * group. HPS tests adults only, so there are exactly two: Male / Open and Female / Open. Both
 * are free strings, so a cohort could be added later without a migration.
 *
 * Global configuration, written only by the benchmark owner (manage-benchmarks). An inactive
 * cohort is no longer offered for new benchmark sets; its existing sets keep grading. System
 * cohorts are never hard-deleted. The age group is never shown: label() is the gender alone.
 *
 * @property int $id
 * @property string $gender e.g. "Male", "Female"
 * @property string $age_group Always "Open" in HPS
 * @property bool $active
 * @property bool $is_system
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Cohort extends Model
{
    /** The age group every gender falls back to when its own age group has no benchmark. */
    public const OPEN = 'Open';

    /**
     * Nothing is mass assignable: rows are written server-side by the catalogue service.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::deleting(function (Cohort $cohort): void {
            if ($cohort->is_system) {
                throw new LogicException('System cohorts can be deactivated but never deleted.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * @return HasMany<BenchmarkSet, $this>
     */
    public function benchmarkSets(): HasMany
    {
        return $this->hasMany(BenchmarkSet::class);
    }

    /**
     * Open first, then the other age groups alphabetically; within each, by gender.
     *
     * @param  Builder<Cohort>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderByRaw('case when age_group = ? then 0 else 1 end', [self::OPEN])
            ->orderBy('age_group')
            ->orderBy('gender');
    }

    /**
     * The cohort with this gender and age group, ignoring letter case.
     *
     * @param  Builder<Cohort>  $query
     */
    #[Scope]
    protected function matching(Builder $query, string $gender, string $ageGroup): void
    {
        $query->whereRaw('LOWER(gender) = ?', [mb_strtolower(trim($gender))])
            ->whereRaw('LOWER(age_group) = ?', [mb_strtolower(trim($ageGroup))]);
    }

    /**
     * The benchmark cohort gender an athlete's gender maps to ("male" → "Male"), ignoring letter
     * case — only genders with an ACTIVE cohort count. Null when there is none (results for
     * that athlete stay ungraded until it is resolved).
     */
    public static function genderFor(string $gender): ?string
    {
        $gender = trim($gender);

        if ($gender === '') {
            return null;
        }

        $match = static::query()->where('active', true)->whereRaw('LOWER(gender) = ?', [mb_strtolower($gender)])->value('gender');

        return is_string($match) ? $match : null;
    }

    public function isOpen(): bool
    {
        return strcasecmp($this->age_group, self::OPEN) === 0;
    }

    /**
     * "Male". The Hub prints "Male · Open"; HPS never shows an age group (adults only).
     */
    public function label(): string
    {
        return $this->gender;
    }
}
