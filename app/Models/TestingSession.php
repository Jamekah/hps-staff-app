<?php

namespace App\Models;

use App\Enums\SessionStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A testing session of a campaign (Phase 7, ported from the Hub): a date, a title and its own
 * participants.
 *
 * Sessions are ordered by session_date, then by creation — the order progression compares.
 * The first session locks the campaign's battery. A finalised session is read-only; only an
 * admin may reopen it. Sessions are never deleted.
 *
 * @property int $id
 * @property int $campaign_id
 * @property string $title
 * @property Carbon $session_date
 * @property SessionStatus $status
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Campaign $campaign
 * @property-read Collection<int, SessionParticipant> $participants
 * @property-read Collection<int, AthleteSessionResult> $results
 */
class TestingSession extends Model
{
    /**
     * Nothing is mass assignable: rows are written server-side by the session actions.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (TestingSession $session): void {
            if ($session->isDirty('campaign_id')) {
                throw new LogicException('A session’s campaign never changes.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Testing sessions are never deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'status' => SessionStatus::class,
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
     * @return HasMany<SessionParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(SessionParticipant::class);
    }

    /**
     * @return HasMany<SessionParticipant, $this>
     */
    public function activeParticipants(): HasMany
    {
        return $this->participants()->whereNull('archived_at');
    }

    /**
     * @return HasMany<AthleteSessionResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(AthleteSessionResult::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isFinalised(): bool
    {
        return $this->status === SessionStatus::Finalised;
    }

    /**
     * Chronological: by session date, then by creation.
     *
     * @param  Builder<TestingSession>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('session_date')->orderBy('id');
    }
}
