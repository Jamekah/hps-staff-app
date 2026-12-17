<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An athlete's membership of a team (athlete_team). An athlete may be in several teams.
 *
 * status = archived is the normal "dropped from team" state. deleted_at is only
 * for correcting a membership entered by mistake. Rows are never hard-deleted.
 *
 * @property int $id
 * @property int $athlete_id
 * @property int $team_id
 * @property MembershipStatus $status
 * @property Carbon $joined_at
 * @property Carbon|null $archived_at Date the athlete was dropped from the team.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Membership extends Pivot
{
    use SoftDeletes;

    protected $table = 'athlete_team';

    public $incrementing = true;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'joined_at' => 'date',
            'archived_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Athlete, $this>
     */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
