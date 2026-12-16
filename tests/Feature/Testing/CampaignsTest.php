<?php

namespace Tests\Feature\Testing;

use App\Actions\Campaigns\CreateCampaign;
use App\Actions\Campaigns\UpdateCampaign;
use App\Actions\Campaigns\UpdateCampaignBattery;
use App\Actions\Sessions\CreateSession;
use App\Enums\BenchmarkStatus;
use App\Enums\CampaignStatus;
use App\Grading\BenchmarkBands;
use App\Grading\BenchmarkSetValidator;
use App\Grading\BenchmarkSetWriter;
use App\Livewire\Testing\CampaignForm;
use App\Livewire\Testing\CampaignPage;
use App\Livewire\Testing\CampaignsPage;
use App\Livewire\Testing\TeamPage;
use App\Models\BenchmarkSet;
use App\Models\Campaign;
use App\Models\CampaignBenchmarkPin;
use App\Models\Cohort;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Campaigns: one team, an ordered battery of up to 30 tests, benchmark versions pinned when the
 * battery is set, and a battery that locks for good at the first session.
 */
class CampaignsTest extends TestCase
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

    public function test_a_tester_builds_a_campaign_with_an_ordered_battery(): void
    {
        $sprint = $this->testId('sprint_10m');
        $sit = $this->testId('sit_and_reach');
        $jump = $this->testId('vertical_reach_jump');

        $form = Livewire::actingAs($this->tester)
            ->test(CampaignForm::class)
            ->assertSet('teamId', (string) $this->team->id) // the only team is preselected
            ->set('name', ' 2027 Pre-season ')
            ->call('addTest', $sit)
            ->call('addTest', $jump)
            ->call('addTest', $sprint)
            ->call('addTest', $sit) // already in: ignored
            ->call('moveTest', 2, -1) // sprint above the jump
            ->call('removeTest', $jump)
            ->assertSet('battery', [$sit, $sprint])
            ->call('save')
            ->assertHasNoErrors();

        $campaign = Campaign::query()->sole();
        $form->assertRedirect(route('testing.campaigns.show', $campaign));

        $this->assertSame('2027 Pre-season', $campaign->name);
        $this->assertSame($this->team->id, $campaign->team_id);
        $this->assertSame($this->tester->id, $campaign->created_by);
        $this->assertSame(CampaignStatus::Active, $campaign->status);
        $this->assertFalse($campaign->battery_locked);
        $this->assertSame(['sit_and_reach', 'sprint_10m'], $campaign->tests->pluck('key')->all());
    }

    public function test_the_team_comes_from_the_link_on_the_team_page(): void
    {
        $other = Team::factory()->create();

        $this->actingAs($this->tester)
            ->get(route('testing.campaigns.create', ['team' => $other->id]))
            ->assertOk();

        Livewire::withQueryParams(['team' => $other->id])
            ->actingAs($this->tester)
            ->test(CampaignForm::class)
            ->assertSet('teamId', (string) $other->id);

        Livewire::actingAs($this->tester)
            ->test(TeamPage::class, ['team' => $other->id])
            ->assertSee(route('testing.campaigns.create', ['team' => $other->id]), false);
    }

    public function test_a_battery_needs_one_to_thirty_distinct_enabled_tests(): void
    {
        $create = app(CreateCampaign::class);
        $refused = function (array $battery, string $message) use ($create): void {
            try {
                $create->handle($this->tester, $this->team, ['name' => 'X'], $battery);
                $this->fail('Accepted battery '.json_encode($battery));
            } catch (ValidationException $exception) {
                $this->assertStringContainsString($message, $exception->errors()['battery'][0]);
            }
        };

        $sit = $this->testId('sit_and_reach');
        $refused([], 'at least one test');
        $refused([$sit, $sit], 'only be in the battery once');

        $disabled = TestDefinition::query()->where('key', 'sprint_5m')->sole();
        $disabled->forceFill(['active' => false])->save();
        $refused([$sit, $disabled->id], 'Not available: 5m Sprint');

        $this->assertSame(30, Campaign::MAX_TESTS);
        $this->assertSame(0, Campaign::query()->count());

        Livewire::actingAs($this->tester)->test(CampaignForm::class)
            ->set('teamId', (string) $this->team->id)->set('name', 'Empty')
            ->call('save')
            ->assertHasErrors('battery')
            ->assertSee('Add at least one test to the battery.');
    }

    public function test_the_name_and_team_are_required(): void
    {
        Livewire::actingAs($this->tester)->test(CampaignForm::class)
            ->set('teamId', '')
            ->call('addTest', $this->testId('sit_and_reach'))
            ->call('save')
            ->assertHasErrors('teamId');

        Livewire::actingAs($this->tester)->test(CampaignForm::class)
            ->set('teamId', (string) $this->team->id)
            ->call('addTest', $this->testId('sit_and_reach'))
            ->call('save')
            ->assertHasErrors('name');
    }

    public function test_the_current_benchmark_versions_are_pinned_for_every_test_and_gender(): void
    {
        $campaign = $this->makeCampaign($this->tester, $this->team);

        $this->assertSame(4, $campaign->pins()->count()); // 2 tests × Male, Female

        foreach ($campaign->pins()->with('benchmarkSet')->get() as $pin) {
            $this->assertNotNull($pin->benchmarkSet);
            $this->assertSame(BenchmarkStatus::Active, $pin->benchmarkSet->status);
            $this->assertFalse($pin->cohort_fallback);
        }
    }

    public function test_editing_the_battery_before_testing_re_pins_and_the_first_session_locks_it(): void
    {
        $campaign = $this->makeCampaign($this->tester, $this->team);
        $sprint = $this->testId('sprint_10m');

        Livewire::actingAs($this->tester)->test(CampaignForm::class, ['campaign' => $campaign->id])
            ->call('addTest', $sprint)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(6, $campaign->pins()->count());
        $this->assertSame(3, $campaign->tests()->count());

        $this->makeSession($this->tester, $campaign);
        $this->assertTrue($campaign->fresh()->battery_locked);

        // Locked: the action refuses, and the form keeps the battery but still saves details.
        try {
            app(UpdateCampaignBattery::class)->handle($this->tester, $campaign->fresh(), [$sprint]);
            $this->fail('Changed a locked battery.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('locked because testing has begun', $exception->errors()['battery'][0]);
        }

        Livewire::actingAs($this->tester)->test(CampaignForm::class, ['campaign' => $campaign->id])
            ->assertSee('The battery is locked because testing has begun')
            ->call('removeTest', $sprint)
            ->set('name', 'Renamed')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Renamed', $campaign->fresh()->name);
        $this->assertSame(3, $campaign->tests()->count());
    }

    public function test_pins_survive_a_later_benchmark_edit(): void
    {
        $campaign = $this->makeCampaign($this->tester, $this->team, ['sprint_10m']);
        $test = TestDefinition::query()->where('key', 'sprint_10m')->with('gradingScale.bands')->sole();
        $male = Cohort::query()->where('gender', 'Male')->sole();
        $v1 = BenchmarkSet::query()->active()->where('test_id', $test->id)->where('cohort_id', $male->id)->sole();

        $data = app(BenchmarkSetValidator::class)->validate([
            'test_id' => $test->id,
            'cohort_id' => $male->id,
            'bands' => BenchmarkBands::fromCuts($test->gradingScale, $test->direction, ['1.55', '2.05']),
        ]);
        app(BenchmarkSetWriter::class)->write($data['test'], $data['cohort'], $data['scale'], $data['bands'], current: $v1);

        $pin = CampaignBenchmarkPin::query()->where('campaign_id', $campaign->id)->where('cohort_id', $male->id)->sole();
        $this->assertSame($v1->id, $pin->benchmark_set_id);

        // A campaign created afterwards pins the new version.
        $later = $this->makeCampaign($this->tester, $this->team, ['sprint_10m'], 'Later');
        $this->assertNotSame($v1->id, CampaignBenchmarkPin::query()->where('campaign_id', $later->id)->where('cohort_id', $male->id)->value('benchmark_set_id'));
    }

    public function test_a_closed_campaign_takes_no_new_session_until_reopened(): void
    {
        $campaign = $this->makeCampaign($this->tester, $this->team);

        Livewire::actingAs($this->tester)->test(CampaignPage::class, ['campaign' => $campaign->id])
            ->call('setStatus', 'closed')
            ->assertSee('is closed. It is kept, read-only.')
            ->assertDontSee('+ New session');

        try {
            app(CreateSession::class)->handle($this->tester, $campaign->fresh(), ['title' => 'Week 1', 'session_date' => '2027-01-11']);
            $this->fail('Created a session on a closed campaign.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('closed', $exception->errors()['session'][0]);
        }

        Livewire::actingAs($this->tester)->test(CampaignPage::class, ['campaign' => $campaign->id])
            ->call('setStatus', 'active')
            ->assertSee('+ New session');
    }

    public function test_a_new_session_can_take_the_whole_team_and_locks_the_battery(): void
    {
        $athletes = $this->teamWith($this->tester, $this->team, ['Holly Kila:male', 'Grace Wari:female']);
        $campaign = $this->makeCampaign($this->tester, $this->team);

        $page = Livewire::actingAs($this->tester)->test(CampaignPage::class, ['campaign' => $campaign->id])
            ->call('openSessionSheet')
            ->assertSet('addEveryone', true)
            ->assertSee('Add all 2 athletes on PNG Hunters U20')
            ->assertSee('locks the battery')
            ->set('sessionTitle', '')
            ->call('createSession')
            ->assertHasErrors('sessionTitle')
            ->set('sessionTitle', 'Baseline')
            ->set('sessionDate', '2027-01-11')
            ->call('createSession')
            ->assertHasNoErrors();

        $session = TestingSession::query()->sole();
        $page->assertRedirect(route('testing.sessions.show', ['campaign' => $campaign->id, 'session' => $session->id]));

        $this->assertTrue($campaign->fresh()->battery_locked);
        $this->assertEqualsCanonicalizing(
            [$athletes['Holly Kila']->id, $athletes['Grace Wari']->id],
            $session->activeParticipants()->pluck('athlete_id')->all(),
        );

        // Unticked: an empty session.
        Livewire::actingAs($this->tester)->test(CampaignPage::class, ['campaign' => $campaign->id])
            ->call('openSessionSheet')
            ->set('sessionTitle', 'Week 6')->set('addEveryone', false)
            ->call('createSession');

        $this->assertSame(0, TestingSession::query()->where('title', 'Week 6')->sole()->participants()->count());
    }

    public function test_the_list_shows_active_campaigns_first_and_closed_on_request(): void
    {
        $this->makeCampaign($this->tester, $this->team, name: 'Pre-season');
        $closed = $this->makeCampaign($this->tester, $this->team, name: 'Last year');
        app(UpdateCampaign::class)->setStatus($this->tester, $closed, CampaignStatus::Closed);

        Livewire::actingAs($this->tester)->test(CampaignsPage::class)
            ->assertSee('Pre-season')
            ->assertDontSee('Last year')
            ->assertSee('Closed campaigns')
            ->set('showClosed', true)
            ->assertSee('Last year')
            ->set('search', 'hunters')
            ->assertSee('Pre-season');
    }

    public function test_an_archived_teams_campaigns_stay_readable_but_cannot_change(): void
    {
        $campaign = $this->makeCampaign($this->tester, $this->team);
        $this->team->delete();

        $this->actingAs($this->tester)->get(route('testing.campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('Team archived')
            ->assertDontSee('+ New session')
            ->assertDontSee('Close campaign');

        $this->actingAs($this->tester)->get(route('testing.campaigns.edit', $campaign))->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(UpdateCampaign::class)->handle($this->tester, $campaign, ['name' => 'Renamed']);
    }

    public function test_staff_cannot_create_campaigns_through_the_action(): void
    {
        $this->expectException(AuthorizationException::class);

        app(CreateCampaign::class)->handle(User::factory()->create(), $this->team, ['name' => 'X'], [$this->testId('sit_and_reach')]);
    }
}
