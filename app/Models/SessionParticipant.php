<?php

namespace App\Models;

use App\Enums\AgeGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * An athlete taking part in one testing session (Phase 7, ported from the Hub). Each session
 * has its own participants.
 *
 *  - age_group: always Open — HPS tests adults only. The column is kept so the grading engine
 *    runs unmodified and an age group could be added later without rewriting results. It is
 *    never shown.
 *  - gender_unmapped: the athlete's gender matched no benchmark cohort when added — results
 *    stay ungraded until that is resolved.
 *  - Removing a participant archives it (archived_at); rows are never deleted.
 *
 * @property int $id
 * @property int $testing_session_id
 * @property int $athlete_id
 * @property AgeGroup $age_group
 * @property bool $gender_unmapped
 * @property Carbon|null $archived_at
 * @property int|null $added_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TestingSession $session
 * @property-read Athlete $athlete
 */
class SessionParticipant extends Model
{
    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (SessionParticipant $participant): void {
            if ($participant->isDirty(['testing_session_id', 'athlete_id'])) {
                throw new LogicException('A participant row always belongs to the same session and athlete.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Participants are archived, never deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'age_group' => AgeGroup::class,
            'gender_unmapped' => 'boolean',
            'archived_at' => 'datetime',
            'sheet' => 'integer',
            'sheet_position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TestingSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TestingSession::class, 'testing_session_id');
    }

    /**
     * The athlete, even once archived (soft-deleted).
     *
     * @return BelongsTo<Athlete, $this>
     */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class)->withTrashed();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
