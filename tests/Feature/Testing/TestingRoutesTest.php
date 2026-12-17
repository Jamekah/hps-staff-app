<?php

namespace Tests\Feature\Testing;

use App\Actions\Campaigns\CreateCampaign;
use App\Actions\Sessions\CreateSession;
use App\Livewire\Testing\TeamPage;
use App\Livewire\Testing\TeamsPage;
use App\Livewire\Testing\TestersPage;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Who can reach Testing at all. Plain staff and guests get nowhere — not by URL, not by a
 * Livewire call — and see no trace of it in the navigation.
 */
class TestingRoutesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function routesUnderTesting(): array
    {
        return [
            'landing' => ['/testing'],
            'teams' => ['/testing/teams'],
            'a team' => ['/testing/teams/{team}'],
            'testers' => ['/testing/testers'],
            'campaigns' => ['/testing/campaigns'],
            'new campaign' => ['/testing/campaigns/new'],
            'a campaign' => ['/testing/campaigns/{campaign}'],
            'edit campaign' => ['/testing/campaigns/{campaign}/edit'],
            'a session' => ['/testing/campaigns/{campaign}/sessions/{session}'],
            'results' => ['/testing/campaigns/{campaign}/sessions/{session}/results'],
            'progression' => ['/testing/campaigns/{campaign}/progression'],
            'athlete progression' => ['/testing/campaigns/{campaign}/progression/{athlete}'],
            'session report' => ['/testing/campaigns/{campaign}/sessions/{session}/report.pdf'],
            'athlete report' => ['/testing/campaigns/{campaign}/progression/{athlete}/report.pdf'],
        ];
    }

    private function url(string $pattern): string
    {
        $tester = User::factory()->tester()->create();
        $team = Team::factory()->create();
        $campaign = app(CreateCampaign::class)->handle($tester, $team, ['name' => 'Pre-season'], [TestDefinition::query()->value('id')]);
        $session = app(CreateSession::class)->handle($tester, $campaign, ['title' => 'Baseline', 'session_date' => '2027-01-11']);

        // Access is checked before the athlete is looked up, so any id shows the refusal.
        return strtr($pattern, ['{team}' => $team->id, '{campaign}' => $campaign->id, '{session}' => $session->id, '{athlete}' => 1]);
    }

    #[DataProvider('routesUnderTesting')]
    public function test_guests_are_sent_to_login(string $pattern): void
    {
        $this->get($this->url($pattern))->assertRedirect(route('login'));
    }

    #[DataProvider('routesUnderTesting')]
    public function test_plain_staff_are_refused_everywhere(string $pattern): void
    {
        $url = $this->url($pattern);

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        // Clinic privileges grant nothing here.
        $this->actingAs(User::factory()->booker()->clinician()->create())->get($url)->assertForbidden();
    }

    public function test_plain_staff_cannot_reach_the_components_directly(): void
    {
        $staff = User::factory()->create();
        $team = Team::factory()->create();

        Livewire::actingAs($staff)->test(TeamsPage::class)->assertForbidden();
        Livewire::actingAs($staff)->test(TeamPage::class, ['team' => $team->id])->assertForbidden();
        Livewire::actingAs($staff)->test(TestersPage::class)->assertForbidden();
    }

    public function test_a_tester_reaches_teams_but_not_testers(): void
    {
        $tester = User::factory()->tester()->create();
        $team = Team::factory()->create(['name' => 'PNG Hunters U20']);

        $this->actingAs($tester)->get('/testing')->assertRedirect('/testing/campaigns');
        $this->actingAs($tester)->get('/testing/campaigns')->assertOk();
        $this->actingAs($tester)->get('/testing/teams')->assertOk()->assertSee('PNG Hunters U20');
        $this->actingAs($tester)->get("/testing/teams/{$team->id}")->assertOk();

        $this->actingAs($tester)->get('/testing/testers')->assertForbidden();
        Livewire::actingAs($tester)->test(TestersPage::class)->assertForbidden();

        // …and the Testers tab is not offered to them.
        $this->actingAs($tester)->get('/testing/teams')->assertDontSee(route('testing.testers'));
    }

    public function test_admins_and_the_super_admin_reach_everything(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->superAdmin()->create()] as $user) {
            $this->actingAs($user)->get('/testing/teams')->assertOk()->assertSee(route('testing.testers'));
            $this->actingAs($user)->get('/testing/testers')->assertOk();
        }
    }

    public function test_the_benchmarks_tab_shows_for_the_owner_alone(): void
    {
        config(['testing.owner_email' => 'owner@hps.test']);
        $owner = User::factory()->superAdmin()->create(['email' => 'owner@hps.test']);
        $otherSuperAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($owner)->get('/testing/teams')->assertOk()->assertSee(route('testing.benchmarks'));

        foreach ([$otherSuperAdmin, User::factory()->admin()->create(), User::factory()->tester()->create()] as $user) {
            $this->actingAs($user)->get('/testing/teams')->assertOk()->assertDontSee(route('testing.benchmarks'))->assertDontSee('Benchmarks');
        }
    }

    public function test_the_navigation_shows_testing_only_to_those_who_can_use_it(): void
    {
        $this->actingAs(User::factory()->create())->get('/calendar')
            ->assertOk()
            ->assertDontSee(route('testing.index'))
            ->assertDontSee('>Testing<', false);

        $this->actingAs(User::factory()->tester()->create())->get('/calendar')
            ->assertOk()
            ->assertSee(route('testing.index'));
    }

    public function test_the_desktop_bar_waits_for_room_for_everyones_links(): void
    {
        // Up to five links: one row from 1024px. Six or more: from 1280px.
        $this->actingAs(User::factory()->tester()->create())->get('/calendar')
            ->assertSee('lg:flex lg:items-center lg:gap-7', false)
            ->assertDontSee('xl:flex xl:items-center xl:gap-6', false);

        $this->actingAs(User::factory()->superAdmin()->clinician()->create())->get('/calendar')
            ->assertSee('xl:flex xl:items-center xl:gap-6', false)
            ->assertDontSee('lg:flex lg:items-center lg:gap-7', false);
    }
}
