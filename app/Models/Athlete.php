<?php

namespace App\Models;

use App\Enums\Gender;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An athlete HPS staff test (Phase 7, ported from the Hub). Staff are never the subjects.
 *
 * Only what grading needs is kept: a name and a gender. There is no date of birth, contact
 * detail or photo. Testing is adults only, so adding an athlete records that a member of
 * staff confirmed they are 18 or over (adult_confirmed_at / adult_confirmed_by) — the adult
 * benchmark tables would otherwise grade an under-18 without warning.
 *
 * Soft-deleted, deliberately unlike the rest of the app, so past results always keep the
 * athlete's name. Teams are linked through memberships (athlete_team).
 *
 * Keep this free of SM Clinic assumptions: a link to clinic_clients may be added later.
 *
 * @property int $id
 * @property string $full_name
 * @property Gender $gender
 * @property Carbon $adult_confirmed_at
 * @property int $adult_confirmed_by
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Membership $membership The pivot, when loaded through Team::athletes().
 * @property-read User $adultConfirmedBy
 * @property-read User $creator
 */
#[Fillable(['full_name', 'gender'])]
class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'adult_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Teams this athlete belongs to; archived memberships included, mistaken ones (soft-deleted
     * pivots) excluded.
     *
     * @return BelongsToMany<Team, $this, Membership, 'membership'>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot(['id', 'status', 'joined_at', 'archived_at', 'deleted_at'])
            ->withTimestamps()
            ->wherePivotNull('deleted_at');
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * The member of staff who confirmed this athlete is 18 or over.
     *
     * @return BelongsTo<User, $this>
     */
    public function adultConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adult_confirmed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Other athletes with the same name and gender. With no date of birth stored, two people can
     * look identical, so adding one WARNS and offers the existing athlete — it never blocks.
     *
     * @return Collection<int, Athlete>
     */
    public static function sameNameAndGender(string $fullName, Gender|string $gender, ?int $ignoreId = null): Collection
    {
        $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $fullName)));

        if ($name === '') {
            return new Collection;
        }

        return static::query()
            ->whereRaw('LOWER(full_name) = ?', [$name])
            ->where('gender', $gender instanceof Gender ? $gender->value : $gender)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->with(['teams' => fn ($teams) => $teams->wherePivot('status', 'active')->orderBy('name')])
            ->orderBy('id')
            ->get();
    }
}
