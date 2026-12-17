<?php

namespace App\Models;

use App\Enums\AgeGroup;
use App\Enums\SessionStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One participant's graded session (Phase 7, ported from the Hub; schema §7.1
 * AthleteSessionResult): the cohort they were graded under (gender + age group, always Open)
 * and the totals over the tests they performed.
 *
 * Recomputed on every save while the session is open, and read-only (refused) once the session
 * is finalised: the immutable record progression and reports read.
 *
 * @property int $id
 * @property int $testing_session_id
 * @property int $session_participant_id
 * @property int $athlete_id
 * @property string $gender The benchmark cohort gender graded under (e.g. "Male").
 * @property AgeGroup $age_group
 * @property string $acquired Decimal string, e.g. "11.0", "5.5".
 * @property int $maximum
 * @property string|null $total_percent Decimal string (3 places); null when nothing was graded.
 * @property string|null $overall_grade overall_6 label; null when nothing was graded.
 * @property string|null $flag "nothing_graded" when the athlete has data but no test was graded.
 * @property int|null $graded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TestingSession $session
 * @property-read SessionParticipant $participant
 * @property-read Athlete $athlete
 * @property-read Collection<int, TestResult> $testResults
 */
class AthleteSessionResult extends Model
{
    public const FLAG_NOTHING_GRADED = 'nothing_graded';

    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $guard = function (AthleteSessionResult $result): void {
            if (TestingSession::query()->whereKey($result->testing_session_id)->value('status') === SessionStatus::Finalised) {
                throw new LogicException('Results of a finalised session are read-only.');
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'age_group' => AgeGroup::class,
            'acquired' => 'decimal:1',
            'maximum' => 'integer',
            'total_percent' => 'decimal:3',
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
     * @return BelongsTo<SessionParticipant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(SessionParticipant::class, 'session_participant_id');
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

    /**
     * @return HasMany<TestResult, $this>
     */
    public function testResults(): HasMany
    {
        return $this->hasMany(TestResult::class);
    }
}
