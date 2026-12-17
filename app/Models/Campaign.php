<?php

namespace App\Models;

use App\Enums\CampaignContext;
use App\Enums\CampaignStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A testing campaign (Phase 7, ported from the Hub): one team's programme of testing, with an
 * ordered battery of catalogue tests and the benchmark versions pinned for it.
 *
 *  - The battery is editable only while battery_locked is false; the first session locks it,
 *    and a locked battery never unlocks.
 *  - The team never changes; campaigns are closed, never deleted.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property string|null $description
 * @property CampaignContext|null $context
 * @property Carbon|null $start_date
 * @property CampaignStatus $status
 * @property bool $battery_locked
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read Collection<int, TestDefinition> $tests
 * @property-read Collection<int, CampaignBenchmarkPin> $pins
 * @property-read Collection<int, TestingSession> $sessions
 * @property-read User $creator
 */
class Campaign extends Model
{
    /** The most tests one battery may hold. */
    public const MAX_TESTS = 30;

    /**
     * Nothing is mass assignable: rows are written server-side by the campaign actions.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (Campaign $campaign): void {
            if ($campaign->isDirty('battery_locked') && $campaign->getOriginal('battery_locked') === true) {
                throw new LogicException('A campaign battery, once locked, stays locked.');
            }

            if ($campaign->isDirty('team_id')) {
                throw new LogicException('A campaign’s team never changes.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Campaigns are closed, never deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => CampaignContext::class,
            'start_date' => 'date',
            'status' => CampaignStatus::class,
            'battery_locked' => 'boolean',
        ];
    }

    /**
     * The team, even once archived (soft-deleted): a campaign keeps its team's name.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)->withTrashed();
    }

    /**
     * The battery, in order.
     *
     * @return BelongsToMany<TestDefinition, $this>
     */
    public function tests(): BelongsToMany
    {
        return $this->belongsToMany(TestDefinition::class, 'campaign_tests')
            ->withPivot('position')
            ->withTimestamps()
            ->orderByPivot('position');
    }

    /**
     * @return HasMany<CampaignBenchmarkPin, $this>
     */
    public function pins(): HasMany
    {
        return $this->hasMany(CampaignBenchmarkPin::class);
    }

    /**
     * @return HasMany<TestingSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(TestingSession::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->status === CampaignStatus::Active;
    }

    public function batteryEditable(): bool
    {
        return ! $this->battery_locked && $this->isActive();
    }
}
