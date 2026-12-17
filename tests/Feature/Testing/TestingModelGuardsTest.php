<?php

namespace Tests\Feature\Testing;

use App\Enums\AgeGroup;
use App\Enums\BenchmarkStatus;
use App\Enums\CampaignStatus;
use App\Enums\SessionStatus;
use App\Grading\BenchmarkBands;
use App\Grading\BenchmarkResolver;
use App\Grading\BenchmarkSetValidator;
use App\Grading\BenchmarkSetWriter;
use App\Grading\CampaignPinResolver;
use App\Models\Athlete;
use App\Models\AthleteSessionResult;
use App\Models\AuditLog;
use App\Models\BenchmarkSet;
use App\Models\Campaign;
use App\Models\CampaignBenchmarkPin;
use App\Models\Cohort;
use App\Models\Membership;
use App\Models\SessionParticipant;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\TestResult;
use App\Models\User;
use App\Testing\TestingAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/**
 * The model-level guarantees the Testing screens (steps 2–3) will rely on: what can never be
 * changed or deleted, and what survives an archive. Rows are built directly here; the
 * campaign, session and result actions arrive in step 3.
 */
class TestingModelGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $tester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
    }

    private function campaign(?Team $team = null): Campaign
    {
        $campaign = new Campaign;
        $campaign->forceFill([
            'team_id' => ($team ?? Team::factory()->create(['created_by' => $this->tester->id]))->id,
            'name' => 'Pre-season 2027',
            'status' => CampaignStatus::Active,
            'created_by' => $this->tester->id,
        ])->save();

        return $campaign;
    }

    private function openSession(Campaign $campaign): TestingSession
    {
        $session = new TestingSession;
        $session->forceFill([
            'campaign_id' => $campaign->id,
            'title' => 'Week 1',
            'session_date' => '2027-01-11',
            'status' => SessionStatus::Open,
            'created_by' => $this->tester->id,
        ])->save();

        return $session;
    }

    /**
     * @return array{0: TestingSession, 1: AthleteSessionResult, 2: TestResult, 3: Athlete}
     */
    private function gradedSession(): array
    {
        $session = $this->openSession($this->campaign());
        $athlete = Athlete::factory()->male()->create(['full_name' => 'Holly Kila', 'created_by' => $this->tester->id]);

        $participant = new SessionParticipant;
        $participant->forceFill(['testing_session_id' => $session->id, 'athlete_id' => $athlete->id, 'added_by' => $this->tester->id])->save();

        $result = new AthleteSessionResult;
        $result->forceFill([
            'testing_session_id' => $session->id,
            'session_participant_id' => $participant->id,
            'athlete_id' => $athlete->id,
            'gender' => 'Male',
            'age_group' => AgeGroup::Open,
            'acquired' => '6.0',
            'maximum' => 7,
            'total_percent' => '85.714',
            'overall_grade' => 'Very Good',
        ])->save();

        $testResult = new TestResult;
        $testResult->forceFill([
            'athlete_session_result_id' => $result->id,
            'test_definition_id' => TestDefinition::query()->where('key', 'sit_and_reach')->value('id'),
            'performed' => true,
            'contribution' => '6.0',
            'score_max' => 7,
            'sides' => [['side' => 'N', 'trials' => ['35'], 'result' => '35', 'grade' => 'Very Good', 'score' => 6, 'flag' => null]],
        ])->save();

        return [$session, $result, $testResult, $athlete];
    }

    private function assertRefused(callable $attempt, string $what): void
    {
        try {
            $attempt();
            $this->fail("Allowed: {$what}.");
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_finalised_results_cannot_change_and_reopen_correct_finalise_works(): void
    {
        [$session, $result, $testResult] = $this->gradedSession();

        $session->forceFill(['status' => SessionStatus::Finalised])->save();

        $this->assertRefused(fn () => $result->refresh()->forceFill(['overall_grade' => 'Excellent'])->save(), 'edit a finalised session result');
        $this->assertRefused(fn () => $testResult->refresh()->forceFill(['contribution' => '7.0'])->save(), 'edit a finalised test result');
        $this->assertRefused(fn () => $testResult->refresh()->delete(), 'delete a finalised test result');
        $this->assertRefused(fn () => $result->refresh()->delete(), 'delete a finalised session result');
        $this->assertSame('Very Good', $result->refresh()->overall_grade);

        // Reopen, correct, finalise again.
        $session->forceFill(['status' => SessionStatus::Open])->save();
        $result->refresh()->forceFill(['overall_grade' => 'Excellent'])->save();
        $session->forceFill(['status' => SessionStatus::Finalised])->save();

        $this->assertSame('Excellent', $result->refresh()->overall_grade);
        $this->assertTrue($session->refresh()->isFinalised());
    }

    public function test_campaigns_sessions_and_participants_are_never_deleted_and_never_move(): void
    {
        [$session] = $this->gradedSession();
        $campaign = $session->campaign;
        $participant = $session->participants()->firstOrFail();

        $this->assertRefused(fn () => $campaign->delete(), 'delete a campaign');
        $this->assertRefused(fn () => $session->delete(), 'delete a session');
        $this->assertRefused(fn () => $participant->delete(), 'delete a participant');
        $this->assertRefused(fn () => $campaign->refresh()->forceFill(['team_id' => Team::factory()->create(['created_by' => $this->tester->id])->id])->save(), 'move a campaign to another team');
        $this->assertRefused(fn () => $session->refresh()->forceFill(['campaign_id' => $this->campaign()->id])->save(), 'move a session to another campaign');
        $this->assertRefused(fn () => $participant->refresh()->forceFill(['athlete_id' => Athlete::factory()->create()->id])->save(), 'swap a participant\'s athlete');

        // Archiving a participant is the way out.
        $participant->refresh()->forceFill(['archived_at' => now()])->save();
        $this->assertTrue($participant->refresh()->isArchived());
        $this->assertSame(0, $session->activeParticipants()->count());
    }

    public function test_a_locked_battery_stays_locked(): void
    {
        $campaign = $this->campaign();
        $campaign->forceFill(['battery_locked' => true])->save();

        $this->assertFalse($campaign->refresh()->batteryEditable());
        $this->assertRefused(fn () => $campaign->refresh()->forceFill(['battery_locked' => false])->save(), 'unlock a battery');
        $this->assertTrue($campaign->refresh()->battery_locked);
    }

    public function test_pins_are_immutable_and_survive_later_benchmark_edits(): void
    {
        $campaign = $this->campaign();
        $test = TestDefinition::query()->where('key', 'sprint_10m')->with('gradingScale.bands')->firstOrFail();
        $male = Cohort::query()->where('gender', 'Male')->firstOrFail();
        $v1 = BenchmarkSet::query()->active()->where('test_id', $test->id)->where('cohort_id', $male->id)->firstOrFail();

        $pin = new CampaignBenchmarkPin;
        $pin->forceFill(['campaign_id' => $campaign->id, 'test_definition_id' => $test->id, 'cohort_id' => $male->id, 'benchmark_set_id' => $v1->id, 'created_at' => now()])->save();

        $this->assertRefused(fn () => $pin->refresh()->forceFill(['benchmark_set_id' => null])->save(), 'change a pin');

        // The owner publishes version 2 later.
        $data = app(BenchmarkSetValidator::class)->validate([
            'test_id' => $test->id,
            'cohort_id' => $male->id,
            'bands' => BenchmarkBands::fromCuts($test->gradingScale, $test->direction, ['1.55', '2.05']),
        ]);
        $v2 = app(BenchmarkSetWriter::class)->write($data['test'], $data['cohort'], $data['scale'], $data['bands'], current: $v1);

        // New grading resolves v2; the campaign still grades with the version it pinned.
        $this->assertSame($v2->id, app(BenchmarkResolver::class)->resolveBenchmarkSet($test, 'Male', 'Open')->set?->id);
        $pinned = (new CampaignPinResolver($campaign))->resolveBenchmarkSet($test, 'Male', 'Open');
        $this->assertSame($v1->id, $pinned->set?->id);
        $this->assertSame(BenchmarkStatus::Superseded, $pinned->set?->status);

        // A 1.52 sprint: Acceptable on the pinned v1 (1.51–2.01), Pass on v2 (under 1.55).
        $this->assertSame('Acceptable', app(\App\Grading\Engine\GradingEngine::class)->bandFor($pinned->set, 1_520)?->label);
        $this->assertSame('Pass', app(\App\Grading\Engine\GradingEngine::class)->bandFor($v2, 1_520)?->label);
    }

    public function test_the_audit_log_is_append_only(): void
    {
        $entry = TestingAudit::record($this->tester, TestingAudit::SESSION_FINALISED, $this->campaign(), ['note' => 'x']);

        $this->assertSame($this->tester->id, $entry->actor->id);
        $this->assertSame('Campaign', $entry->target_type);

        $this->assertRefused(fn () => $entry->refresh()->forceFill(['action' => 'rewritten'])->save(), 'edit an audit entry');
        $this->assertRefused(fn () => $entry->refresh()->delete(), 'delete an audit entry');
        $this->assertRefused(fn () => AuditLog::query()->update(['action' => 'rewritten']), 'bulk-edit the audit log');
        $this->assertRefused(fn () => AuditLog::query()->delete(), 'bulk-delete the audit log');
        $this->assertRefused(fn () => AuditLog::query()->truncate(), 'truncate the audit log');

        $this->assertSame(TestingAudit::SESSION_FINALISED, $entry->refresh()->action);
    }

    public function test_archived_teams_and_athletes_keep_their_names_on_past_results(): void
    {
        [$session, $result, , $athlete] = $this->gradedSession();
        $team = $session->campaign->team;

        $athlete->delete();
        $team->delete();

        $this->assertSoftDeleted($athlete);
        $this->assertSoftDeleted($team);
        $this->assertSame('Holly Kila', $result->refresh()->athlete->full_name);
        $this->assertSame('Holly Kila', $session->participants()->firstOrFail()->athlete->full_name);
        $this->assertSame($team->name, $session->campaign()->firstOrFail()->team->name);
    }

    public function test_athletes_carry_only_what_grading_needs(): void
    {
        $columns = Schema::getColumnListing('athletes');

        foreach (['date_of_birth', 'email', 'phone', 'photo_path', 'guardian_name', 'guardian_phone', 'home_province', 'organisation_id'] as $column) {
            $this->assertNotContains($column, $columns, $column);
        }

        foreach (['full_name', 'gender', 'adult_confirmed_at', 'adult_confirmed_by', 'created_by', 'deleted_at'] as $column) {
            $this->assertContains($column, $columns, $column);
        }

        foreach (['suggested_age_group', 'under_15', 'organisation_id'] as $column) {
            $this->assertNotContains($column, Schema::getColumnListing('session_participants'), $column);
        }

        $this->assertNotContains('share_enabled', Schema::getColumnListing('campaigns'));

        $athlete = Athlete::factory()->create(['created_by' => $this->tester->id]);
        $this->assertSame($this->tester->id, $athlete->adultConfirmedBy->id);
        $this->assertNotNull($athlete->adult_confirmed_at);
    }

    public function test_participants_and_results_are_always_graded_as_open_adults(): void
    {
        [$session, $result] = $this->gradedSession();

        $this->assertSame(AgeGroup::Open, $session->participants()->firstOrFail()->age_group);
        $this->assertSame(AgeGroup::Open, $result->refresh()->age_group);
        $this->assertSame(['Open'], array_map(fn (AgeGroup $group) => $group->value, AgeGroup::cases()));
    }

    public function test_an_athlete_may_be_in_several_teams(): void
    {
        $athlete = Athlete::factory()->create(['created_by' => $this->tester->id]);
        $teams = Team::factory()->count(2)->create(['created_by' => $this->tester->id]);

        foreach ($teams as $team) {
            $athlete->teams()->attach($team->id, ['status' => 'active', 'joined_at' => '2027-01-04']);
        }

        $this->assertCount(2, $athlete->teams);
        $this->assertSame(1, $teams[0]->activeMembershipsCount());
        $this->assertInstanceOf(Membership::class, $athlete->teams->first()->membership);
    }
}
