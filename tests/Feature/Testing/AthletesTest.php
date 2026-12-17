<?php

namespace Tests\Feature\Testing;

use App\Actions\Athletes\AddMembership;
use App\Actions\Athletes\SaveAthlete;
use App\Enums\Gender;
use App\Enums\MembershipStatus;
use App\Livewire\Testing\TeamPage;
use App\Models\Athlete;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Adding athletes to a team: name, gender and an 18-or-over tick, nothing else. The sheet stays
 * open for the next person; a same-name-and-gender match warns but never blocks.
 */
class AthletesTest extends TestCase
{
    use RefreshDatabase;

    private User $tester;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
        $this->team = Team::factory()->create(['name' => 'PNG Hunters U20']);
    }

    private function page()
    {
        return Livewire::actingAs($this->tester)->test(TeamPage::class, ['team' => $this->team->id]);
    }

    private function athlete(string $name, Gender $gender, ?Team $team = null): Athlete
    {
        $athlete = Athlete::factory()->create(['full_name' => $name, 'gender' => $gender]);

        if ($team !== null) {
            app(AddMembership::class)->handle($this->tester, $team, $athlete);
        }

        return $athlete;
    }

    public function test_an_athlete_needs_a_name_a_gender_and_the_18_or_over_tick(): void
    {
        $this->page()
            ->call('openAddSheet')
            ->call('addNew')
            ->assertHasErrors(['full_name', 'gender', 'adult_confirmed'])
            ->set('newName', 'Holly Kila')
            ->set('newGender', 'female')
            ->call('addNew')
            ->assertHasErrors(['adult_confirmed'])
            ->assertHasNoErrors(['full_name', 'gender'])
            ->assertSee('Confirm the athlete is 18 or over');

        $this->assertSame(0, Athlete::query()->count());
    }

    public function test_the_server_refuses_an_athlete_without_the_tick_or_with_a_made_up_gender(): void
    {
        $save = app(SaveAthlete::class);

        foreach ([
            ['full_name' => 'Holly Kila', 'gender' => 'female'],
            ['full_name' => 'Holly Kila', 'gender' => 'female', 'adult_confirmed' => false],
            ['full_name' => 'Holly Kila', 'gender' => 'other', 'adult_confirmed' => true],
            ['full_name' => '   ', 'gender' => 'female', 'adult_confirmed' => true],
        ] as $input) {
            try {
                $save->create($this->tester, $input);
                $this->fail('Saved an athlete it should have refused: '.json_encode($input));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, Athlete::query()->count());
    }

    public function test_saving_records_the_confirmation_and_keeps_the_sheet_open_for_the_next_person(): void
    {
        $this->page()
            ->call('openAddSheet')
            ->set('newName', '  Holly   Kila ')
            ->set('newGender', 'female')
            ->set('newAdultConfirmed', true)
            ->call('addNew')
            ->assertHasNoErrors()
            ->assertDispatched('athlete-added')
            // Ready for the next one: name and tick cleared, gender kept, sheet still open.
            ->assertSet('showAddSheet', true)
            ->assertSet('newName', '')
            ->assertSet('newAdultConfirmed', false)
            ->assertSet('newGender', 'female')
            ->assertSet('addedNames', ['Holly Kila'])
            ->set('newName', 'Grace Wari')
            ->set('newAdultConfirmed', true)
            ->call('addNew')
            ->assertSet('addedNames', ['Grace Wari', 'Holly Kila'])
            ->assertSee('Added 2:');

        $holly = Athlete::query()->where('full_name', 'Holly Kila')->sole();
        $this->assertSame(Gender::Female, $holly->gender);
        $this->assertSame($this->tester->id, $holly->adult_confirmed_by);
        $this->assertSame($this->tester->id, $holly->created_by);
        $this->assertNotNull($holly->adult_confirmed_at);
        $this->assertSame(2, $this->team->activeMembershipsCount());
    }

    public function test_a_same_name_and_gender_match_warns_and_offers_the_existing_athlete(): void
    {
        $other = Team::factory()->create(['name' => 'Orchids']);
        $existing = $this->athlete('Holly Kila', Gender::Female, $other);

        $page = $this->page()
            ->call('openAddSheet')
            ->set('newName', 'holly  KILA')
            ->set('newGender', 'female')
            ->set('newAdultConfirmed', true)
            ->call('addNew')
            ->assertHasNoErrors()
            ->assertSee('Is this the same person?')
            ->assertSee('On Orchids')
            ->assertSee('Same person — add them');

        $this->assertSame(1, Athlete::query()->count(), 'Nothing is saved until the tester decides.');

        // Same person: the existing athlete joins this team too.
        $page->call('addExisting', $existing->id)->assertSet('addedNames', ['Holly Kila']);

        $this->assertSame(1, Athlete::query()->count());
        $this->assertEqualsCanonicalizing(['Orchids', 'PNG Hunters U20'], $existing->teams()->pluck('name')->all());
    }

    public function test_a_different_person_with_the_same_name_is_added_after_the_warning(): void
    {
        $this->athlete('Holly Kila', Gender::Female);

        $this->page()
            ->call('openAddSheet')
            ->set('newName', 'Holly Kila')
            ->set('newGender', 'female')
            ->set('newAdultConfirmed', true)
            ->call('addNew')
            ->assertSee('Is this the same person?')
            ->call('addNewAnyway')
            ->assertHasNoErrors()
            ->assertSet('addedNames', ['Holly Kila']);

        $this->assertSame(2, Athlete::query()->where('full_name', 'Holly Kila')->count());
    }

    public function test_the_acknowledgement_never_carries_over_to_the_next_name(): void
    {
        $this->athlete('Holly Kila', Gender::Female);
        $this->athlete('Grace Wari', Gender::Female);

        $this->page()
            ->call('openAddSheet')
            ->set('newName', 'Holly Kila')->set('newGender', 'female')->set('newAdultConfirmed', true)
            ->call('addNewAnyway')
            ->assertSet('duplicateAcknowledged', false)
            // A different duplicate is warned about afresh.
            ->set('newName', 'Grace Wari')->set('newAdultConfirmed', true)
            ->call('addNew')
            ->assertSee('Is this the same person?');

        $this->assertSame(1, Athlete::query()->where('full_name', 'Grace Wari')->count());
    }

    public function test_the_same_name_with_another_gender_is_not_a_duplicate(): void
    {
        $this->athlete('Jordan Kila', Gender::Male);

        $this->page()
            ->call('openAddSheet')
            ->set('newName', 'Jordan Kila')->set('newGender', 'female')->set('newAdultConfirmed', true)
            ->call('addNew')
            ->assertDontSee('Is this the same person?');

        $this->assertSame(2, Athlete::query()->count());
    }

    public function test_a_match_already_on_this_team_is_said_so_and_cannot_be_added_twice(): void
    {
        $holly = $this->athlete('Holly Kila', Gender::Female, $this->team);

        $this->page()
            ->call('openAddSheet')
            ->set('newName', 'Holly Kila')->set('newGender', 'female')
            ->call('addNew')
            ->assertSee('Already on this team')
            ->assertDontSee('Same person — add them')
            ->call('addExisting', $holly->id)
            ->assertHasErrors('roster')
            ->assertSet('addedNames', []);
    }

    public function test_an_existing_athlete_is_found_by_search_and_added(): void
    {
        $peter = $this->athlete('Peter Morea', Gender::Male, Team::factory()->create());
        $this->athlete('John Wari', Gender::Male, $this->team);

        $this->page()
            ->call('openAddSheet', 'existing')
            ->assertViewHas('existing', fn ($found) => $found->pluck('full_name')->all() === ['Peter Morea']) // John is already on the team
            ->set('existingSearch', 'pete')
            ->assertViewHas('existing', fn ($found) => $found->pluck('full_name')->all() === ['Peter Morea'])
            ->set('existingSearch', 'nobody')
            ->assertSee('No athletes match that search.')
            ->call('addExisting', $peter->id)
            ->assertHasNoErrors();

        $this->assertTrue($this->team->athletes()->whereKey($peter->id)->exists());
    }

    public function test_removing_archives_the_membership_and_adding_back_reuses_the_row(): void
    {
        $holly = $this->athlete('Holly Kila', Gender::Female, $this->team);
        $membership = Membership::query()->where('athlete_id', $holly->id)->sole();
        $joined = $membership->joined_at->toDateString();

        $this->page()
            ->call('removeAthlete', $holly->id)
            ->assertViewHas('roster', fn ($roster) => $roster->isEmpty())
            ->assertSee('Their results are kept.');

        $membership->refresh();
        $this->assertSame(MembershipStatus::Archived, $membership->status);
        $this->assertSame(today()->toDateString(), $membership->archived_at->toDateString());
        $this->assertNotSoftDeleted($holly);

        $this->page()->call('openAddSheet', 'existing')->call('addExisting', $holly->id);

        $this->assertSame(1, Membership::query()->where('athlete_id', $holly->id)->count());
        $membership->refresh();
        $this->assertSame(MembershipStatus::Active, $membership->status);
        $this->assertNull($membership->archived_at);
        $this->assertSame($joined, $membership->joined_at->toDateString());
    }

    public function test_an_athletes_name_and_gender_can_be_corrected(): void
    {
        $athlete = $this->athlete('Jon Wari', Gender::Female, $this->team);

        $this->page()
            ->call('openEditAthlete', $athlete->id)
            ->assertSet('editName', 'Jon Wari')
            ->set('editName', '')
            ->call('saveAthlete')
            ->assertHasErrors('editFullName')
            ->set('editName', 'John Wari')
            ->set('editGender', 'male')
            ->call('saveAthlete')
            ->assertHasNoErrors()
            ->assertSet('editingAthleteId', null);

        $athlete->refresh();
        $this->assertSame(['John Wari', Gender::Male], [$athlete->full_name, $athlete->gender]);
    }

    public function test_no_page_shows_an_age_group(): void
    {
        $this->athlete('Holly Kila', Gender::Female, $this->team);
        $this->athlete('Peter Morea', Gender::Male, $this->team);

        foreach (['/testing/teams', "/testing/teams/{$this->team->id}"] as $url) {
            $this->actingAs($this->tester)->get($url)
                ->assertOk()
                ->assertDontSee('Open')
                ->assertDontSee('15-18')
                ->assertDontSee('15–18')
                ->assertDontSee('U18');
        }

        $this->page()->call('openAddSheet')->assertDontSee('Open')->assertDontSee('Age');
    }

    public function test_athletes_carry_no_contact_details_date_of_birth_or_photo_fields_on_the_form(): void
    {
        $this->page()->call('openAddSheet')
            ->assertDontSee('Date of birth')
            ->assertDontSee('Email')
            ->assertDontSee('Phone')
            ->assertDontSee('Photo');
    }
}
