<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A team HPS staff test (Phase 7, ported from the Hub). Archiving a team soft-deletes it, so
 * its campaigns and results keep their name. There is no cap on teams or members.
 *
 * @property int $id
 * @property string $name
 * @property string $sport
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Membership $membership The pivot, when loaded through Athlete::teams().
 * @property-read User $creator
 */
#[Fillable(['name', 'sport'])]
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Athletes on this team; archived memberships included, mistaken ones (soft-deleted
     * pivots) excluded.
     *
     * @return BelongsToMany<Athlete, $this, Membership, 'membership'>
     */
    public function athletes(): BelongsToMany
    {
        return $this->belongsToMany(Athlete::class)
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
     * @return HasMany<Campaign, $this>
     */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Whether another team (archived ones included) already uses this name, ignoring case and
     * surrounding spaces.
     */
    public static function nameIsTaken(string $name, ?int $ignoreTeamId = null): bool
    {
        return static::withTrashed()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreTeamId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreTeamId))
            ->exists();
    }

    public function activeMembershipsCount(): int
    {
        return $this->memberships()->where('status', MembershipStatus::Active)->count();
    }
}
