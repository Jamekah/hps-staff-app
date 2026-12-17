<?php

namespace App\Models;

use App\Enums\SessionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One battery test's graded result for a participant in a session (Phase 2, E7; schema §7.1
 * TestResult). `sides` holds, per side (N, or L then R), the RAW trials as entered and the
 * graded detail:
 *
 *   [{"side": "N", "trials": ["33", "35", null], "result": "35", "grade": "Very Good", "score": 6, "flag": null}]
 *   (composite trials are keyed: {"reach": "240", "jump": "295"})
 *
 * benchmark_set_id is the STAMP: the campaign-pinned benchmark set that graded it (null with
 * flag "no_benchmark"). Reached through its AthleteSessionResult (organisation-scoped);
 * read-only once the session is finalised.
 *
 * @property int $id
 * @property int $athlete_session_result_id
 * @property int $test_definition_id
 * @property int|null $benchmark_set_id
 * @property bool $cohort_fallback
 * @property bool $performed
 * @property string $contribution Decimal string, e.g. "6.0", "5.5".
 * @property int $score_max
 * @property string|null $flag
 * @property list<array{side: string, trials: array<array-key, string|null>, result: string|null, grade: string|null, score: int, flag: string|null}> $sides
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AthleteSessionResult $athleteSessionResult
 * @property-read TestDefinition $test
 * @property-read BenchmarkSet|null $benchmarkSet
 */
class TestResult extends Model
{
    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $guard = function (TestResult $result): void {
            $sessionId = AthleteSessionResult::withoutGlobalScopes()->whereKey($result->athlete_session_result_id)->value('testing_session_id');

            if (TestingSession::withoutGlobalScopes()->whereKey($sessionId)->value('status') === SessionStatus::Finalised) {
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
            'cohort_fallback' => 'boolean',
            'performed' => 'boolean',
            'contribution' => 'decimal:1',
            'score_max' => 'integer',
            'sides' => 'array',
        ];
    }

    /**
     * @return BelongsTo<AthleteSessionResult, $this>
     */
    public function athleteSessionResult(): BelongsTo
    {
        return $this->belongsTo(AthleteSessionResult::class);
    }

    /**
     * @return BelongsTo<TestDefinition, $this>
     */
    public function test(): BelongsTo
    {
        return $this->belongsTo(TestDefinition::class, 'test_definition_id');
    }

    /**
     * @return BelongsTo<BenchmarkSet, $this>
     */
    public function benchmarkSet(): BelongsTo
    {
        return $this->belongsTo(BenchmarkSet::class);
    }
}
