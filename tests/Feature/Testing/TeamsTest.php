<?php

namespace Tests\Feature\Testing;

use App\Actions\Athletes\AddMembership;
use App\Actions\Teams\CreateTeam;
use App\Livewire\Testing\TeamPage;
use App\Livewire\Testing\TeamsPage;
use App\Models\Athlete;
use App\Models\Team;
use App\Models\User;
use App\Support\Sports;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Testing → Teams: add, rename, archive, restore. One name per team across HPS; no caps.
 */
class TeamsTest extends TestCase
{
    use RefreshDatabase;

    private User $tester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
    }

    public function test_a_tester_creates_a_team_and_lands_on_it(): void
    {
        $component = Livewire::actingAs($this->tester)
            ->test(TeamsPage::class)
            ->call('openCreate')
            ->set('name', '  PNG Hunters U20 ')
            ->set('sport', 'Rugby League')
            ->call('saveTeam')
            ->assertHasNoErrors();

        $team = Team::query()->sole();

        $component->assertRedirect(route('testing.teams.show', $team));
        $this->assertSame('PNG Hunters U20', $team->name);
        $this->assertSame('Rugby League', $team->sport);
        $this->assertSame($this->tester->id, $team->created_by);
    }

    public function test_other_sport_takes_free_text_and_a_listed_sport_typed_in_is_stored_as_listed(): void
    {
        Livewire::actingAs($this->tester)->test(TeamsPage::class)
            ->set('name', 'Dragon boats')->set('sport', Sports::OTHER)->set('customSport', '')
            ->call('saveTeam')
            ->assertHasErrors(['customSport' => 'required']);

        Livewire::actingAs($this->tester)->test(TeamsPage::class)
            ->set('name', 'Dragon boats')->set('sport', Sports::OTHER)->set('customSport', 'Dragon Boat Racing')
            ->call('saveTeam')->assertHasNoErrors();

        Livewire::actingAs($this->tester)->test(TeamsPage::class)
            ->set('name', 'Kumuls')->set('sport', Sports::OTHER)->set('customSport', 'rugby league')
            ->call('saveTeam')->assertHasNoErrors();

        $this->assertSame('Dragon Boat Racing', Team::query()->where('name', 'Dragon boats')->value('sport'));
        $this->assertSame('Rugby League', Team::query()->where('name', 'Kumuls')->value('sport'));
    }

    public function test_a_team_name_is_unique_ignoring_case_and_spaces(): void
    {
        Team::factory()->create(['name' => 'PNG Hunters U20']);

        Livewire::actingAs($this->tester)->test(TeamsPage::class)
            ->call('openCreate')
            ->set('name', ' png hunters u20')->set('sport', 'Rugby League')
            ->call('saveTeam')
            ->assertHasErrors('name')
            ->assertSee('A team called');

        $this->assertSame(1, Team::query()->count());
    }

    public function test_an_archived_teams_name_points_to_restoring_it(): void
    {
        Team::factory()->create(['name' => 'Orchids'])->delete();

        Livewire::actingAs($this->tester)->test(TeamsPage::class)
            ->call('openCreate')
            ->set('name', 'Orchids')->set('sport', 'Netball')
            ->call('saveTeam')
            ->assertHasErrors('name')
            ->assertSee('Restore it from the archived list instead');
    }

    public function test_renaming_keeps_its_own_name_and_refuses_another_teams(): void
    {
        $team = Team::factory()->create(['name' => 'Orchids', 'sport' => 'Netball']);
        Team::factory()->create(['name' => 'Pukpuks']);

        Livewire::actingAs($this->tester)->test(TeamsPage::class)
            ->call('openEdit', $team->id)
            ->assertSet('sport', 'Netball')
            ->set('sport', 'Basketball')
            ->call('saveTeam')
            ->assertHasNoErrors()
            ->call('openEdit', $team->id)
            ->set('name', 'PUKPUKS')
            ->call('saveTeam')
            ->assertHasErrors('name');

        $this->assertSame(['Orchids', 'Basketball'], [$team->fresh()->name, $team->fresh()->sport]);
    }

    public function test_archiving_keeps_the_team_and_its_athletes_and_restoring_brings_it_back(): void
    {
        $team = Team::factory()->create(['name' => 'Orchids']);
        $athlete = Athlete::factory()->create();
        app(AddMembership::class)->handle($this->tester, $team, $athlete);

        Livewire::actingAs($this->tester)->test(TeamPage::class, ['team' => $team->id])
            ->call('archive')
            ->assertRedirect(route('testing.teams'));

        $this->assertSoftDeleted($team);
        $this->assertNotSoftDeleted($athlete);
        $this->assertDatabaseHas('athlete_team', ['team_id' => $team->id, 'athlete_id' => $athlete->id, 'status' => 'active']);

        Livewire::actingAs($this->tester)->test(TeamsPage::class)
            ->assertViewHas('teams', fn ($teams) => $teams->isEmpty())
            ->set('showArchived', true)
            ->assertViewHas('archivedTeams', fn ($teams) => $teams->pluck('name')->all() === ['Orchids'])
            ->call('restore', $team->id)
            ->assertViewHas('teams', fn ($teams) => $teams->pluck('name')->all() === ['Orchids']);

        $this->assertNotSoftDeleted($team->fresh());
    }

    public function test_an_archived_team_is_read_only(): void
    {
        $team = Team::factory()->create();
        $athlete = Athlete::factory()->create();
        $team->delete();

        Livewire::actingAs($this->tester)->test(TeamPage::class, ['team' => $team->id])
            ->assertOk()
            ->assertSee('This team is archived')
            ->assertDontSee('+ Add athletes')
            ->call('openAddSheet')
            ->assertForbidden();

        $this->expectException(ValidationException::class);
        app(AddMembership::class)->handle($this->tester, $team, $athlete);
    }

    public function test_there_is_no_cap_on_teams_or_team_size(): void
    {
        // The Hub stopped at 5 teams and 25 athletes a team. HPS doesn't.
        foreach (range(1, 8) as $i) {
            app(CreateTeam::class)->handle($this->tester, "Team {$i}", 'Netball');
        }

        $team = Team::query()->firstOrFail();
        foreach (Athlete::factory()->count(30)->create() as $athlete) {
            app(AddMembership::class)->handle($this->tester, $team, $athlete);
        }

        $this->assertSame(8, Team::query()->count());
        $this->assertSame(30, $team->activeMembershipsCount());
    }

    public function test_staff_cannot_create_teams_through_the_action(): void
    {
        $this->expectException(AuthorizationException::class);

        app(CreateTeam::class)->handle(User::factory()->create(), 'Sneaky', 'Netball');
    }
}
