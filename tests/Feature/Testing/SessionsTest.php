<?php

namespace Tests\Feature\Testing;

use App\Actions\Athletes\DropMembership;
use App\Actions\Results\RecordResults;
use App\Actions\Sessions\ManageParticipants;
use App\Actions\Sessions\SetSessionStatus;
use App\Enums\AgeGroup;
use App\Enums\SessionStatus;
use App\Livewire\Testing\SessionPage;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use App\Testing\TestingAudit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Sessions: participants from the campaign's team, archived not deleted; finalise by any tester,
 * reopen by an admin only, both in the Testing log.
 */
class SessionsTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private User $tester;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
        $this->team = Team::factory()->create(['name' => 'PNG Hunters U20']);
    }

    public function test_participants_are_active_members_of_the_campaigns_team_always_graded_as_adults(): void
    {
        $athletes = $this->teamWith($this->tester, $this->team, ['Holly Kila:male', 'Grace Wari:female', 'Left Team:male']);
        $outsider = $this->teamWith($this->tester, Team::factory()->create(), ['Other Team:male'])['Other Team'];
        app(DropMembership::class)->handle($this->tester, Membership::query()->where('athlete_id', $athletes['Left Team']->id)->sole());

        $session = $this->makeSession($this->tester, $this->makeCampaign($this->tester, $this->team));

        $page = Livewire::actingAs($this->tester)
            ->test(SessionPage::class, ['campaign' => $session->campaign_id, 'session' => $session->id])
            ->call('openAddSheet')
            ->assertSee('Holly Kila')
            ->assertSee('Grace Wari')
            ->assertDontSee('Left Team')
            ->assertDontSee('Other Team')
            ->call('selectAll')
            ->call('addSelected')
            ->assertHasNoErrors()
            ->assertSee('2 athletes added.');

        $this->assertSame(2, $session->activeParticipants()->count());
        $this->assertSame([AgeGroup::Open], $session->participants()->get()->pluck('age_group')->unique()->values()->all());

        // An outsider, or someone who has left the team, is refused by the action itself.
        foreach ([$outsider, $athletes['Left Team']] as $athlete) {
            try {
                app(ManageParticipants::class)->add($this->tester, $session, [$athlete->id]);
                $this->fail("Added {$athlete->full_name}.");
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('Only active members of PNG Hunters U20', $exception->errors()['athletes'][0]);
            }
        }

        $page->call('openAddSheet')->call('addSelected')->assertHasErrors('selected');
    }

    public function test_removing_a_participant_archives_them_and_adding_back_reuses_the_row(): void
    {
        $holly = $this->teamWith($this->tester, $this->team, ['Holly Kila:male'])['Holly Kila'];
        $session = $this->makeSession($this->tester, $this->makeCampaign($this->tester, $this->team), [$holly]);
        $participant = $this->participantFor($session, $holly);

        app(RecordResults::class)->saveTest($this->tester, $session, $session->campaign->tests->first(), [$participant->id => ['N' => ['35']]]);

        $page = Livewire::actingAs($this->tester)
            ->test(SessionPage::class, ['campaign' => $session->campaign_id, 'session' => $session->id])
            ->call('archive', $participant->id)
            ->assertSee('Anything recorded is kept')
            ->assertSee('Removed from this session');

        $this->assertNotNull($participant->fresh()->archived_at);
        $this->assertSame(1, $session->results()->count());

        $page->call('restore', $participant->id)->assertSee('is back in this session');

        $this->assertNull($participant->fresh()->archived_at);
        $this->assertSame(1, $session->participants()->count());
    }

    public function test_finalising_locks_the_session_and_is_logged(): void
    {
        $holly = $this->teamWith($this->tester, $this->team, ['Holly Kila:male'])['Holly Kila'];
        $session = $this->makeSession($this->tester, $this->makeCampaign($this->tester, $this->team), [$holly]);

        Livewire::actingAs($this->tester)
            ->test(SessionPage::class, ['campaign' => $session->campaign_id, 'session' => $session->id])
            ->assertSee('In progress')
            ->call('finalise')
            ->assertSee('Session finalised')
            ->assertSee('Only an admin can reopen it.')
            ->assertDontSee('Reopen for corrections')
            ->assertDontSee('+ Add athletes');

        $this->assertSame(SessionStatus::Finalised, $session->fresh()->status);
        $entry = AuditLog::query()->where('action', TestingAudit::SESSION_FINALISED)->sole();
        $this->assertSame($this->tester->id, $entry->actor_id);
        $this->assertSame($session->id, $entry->target_id);

        // Nothing about the participants changes now.
        try {
            app(ManageParticipants::class)->archive($this->tester, $this->participantFor($session, $holly));
            $this->fail('Archived a participant of a finalised session.');
        } catch (ValidationException) {
            $this->assertNull($this->participantFor($session, $holly)->archived_at);
        }

        // Having finalised, the tester now appears in the Testing log, which blocks deleting them.
        $this->assertContains('1 testing log entry', $this->tester->deletionBlockers());
    }

    public function test_only_an_admin_can_reopen_a_finalised_session(): void
    {
        $holly = $this->teamWith($this->tester, $this->team, ['Holly Kila:male'])['Holly Kila'];
        $session = $this->makeSession($this->tester, $this->makeCampaign($this->tester, $this->team), [$holly]);
        app(SetSessionStatus::class)->finalise($this->tester, $session);
        $params = ['campaign' => $session->campaign_id, 'session' => $session->id];

        // A tester: refused by the screen and by the action.
        Livewire::actingAs($this->tester)->test(SessionPage::class, $params)
            ->call('openReopenSheet')
            ->assertForbidden();

        try {
            app(SetSessionStatus::class)->reopen($this->tester, $session);
            $this->fail('A tester reopened a session.');
        } catch (AuthorizationException) {
            $this->assertSame(SessionStatus::Finalised, $session->fresh()->status);
        }

        // An admin, with a reason that goes in the log.
        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(SessionPage::class, $params)
            ->assertSee('Reopen for corrections')
            ->call('openReopenSheet')
            ->set('reopenReason', 'Sprint times entered against the wrong athletes')
            ->call('reopen')
            ->assertSee('Session reopened for corrections');

        $this->assertSame(SessionStatus::Open, $session->fresh()->status);
        $entry = AuditLog::query()->where('action', TestingAudit::SESSION_REOPENED)->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame('Sprint times entered against the wrong athletes', $entry->metadata['reason']);
    }

    public function test_the_session_page_shows_progress_per_test_and_each_athletes_overall_result(): void
    {
        $athletes = $this->teamWith($this->tester, $this->team, ['Holly Kila:male', 'Grace Wari:female']);
        $session = $this->makeSession($this->tester, $this->makeCampaign($this->tester, $this->team), array_values($athletes));
        [$sit, $jump] = $session->campaign->tests->all();
        $holly = $this->participantFor($session, $athletes['Holly Kila']);

        $record = app(RecordResults::class);
        $record->saveTest($this->tester, $session, $sit, [$holly->id => ['N' => ['33', '35', '']]]);
        $record->saveTest($this->tester, $session, $jump, [$holly->id => ['N' => ['reach' => '240', 'jump' => '295']]]);

        Livewire::actingAs($this->tester)
            ->test(SessionPage::class, ['campaign' => $session->campaign_id, 'session' => $session->id])
            ->assertSeeInOrder(['Holly Kila', '2 of 2 tests', 'Very Good', '78.6%'])
            ->assertSeeInOrder(['Sit &amp; Reach', '1 / 2'], false)
            ->assertDontSee('Open');
    }

    public function test_an_archived_teams_sessions_are_read_only(): void
    {
        $holly = $this->teamWith($this->tester, $this->team, ['Holly Kila:male'])['Holly Kila'];
        $session = $this->makeSession($this->tester, $this->makeCampaign($this->tester, $this->team), [$holly]);
        $this->team->delete();

        Livewire::actingAs($this->tester)
            ->test(SessionPage::class, ['campaign' => $session->campaign_id, 'session' => $session->id])
            ->assertOk()
            ->assertDontSee('Finalise session')
            ->call('openAddSheet')
            ->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(SetSessionStatus::class)->finalise($this->tester, $session->fresh());
    }
}
