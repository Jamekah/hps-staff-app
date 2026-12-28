<?php

namespace Tests\Feature\Testing;

use App\Actions\Results\RecordResults;
use App\Actions\Sessions\ArrangeSheets;
use App\Actions\Sessions\ManageParticipants;
use App\Actions\Sessions\SetSessionStatus;
use App\Livewire\Testing\SessionResultsPage;
use App\Livewire\Testing\SessionSheetsPage;
use App\Models\Athlete;
use App\Models\AthleteSessionResult;
use App\Models\SessionParticipant;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\TestResult;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paper sheets: results are written on paper, a few athletes across each sheet in line-up order.
 * A tester rebuilds each sheet (athletes in column order) and types it in laid out like the
 * paper, athletes across and every test and trial down. Only the order is stored; the results
 * are the same ones "By test" enters, graded the same way.
 */
class SessionSheetsTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private User $tester;

    private TestingSession $session;

    /** @var array<string, Athlete> */
    private array $athletes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
        $team = Team::factory()->create(['name' => 'PNG Hunters U20']);
        $this->athletes = $this->teamWith($this->tester, $team, ['Holly Kila:male', 'Grace Wari:female', 'John Wari:male', 'Dika Morea:male']);
        $campaign = $this->makeCampaign($this->tester, $team, ['sit_and_reach', 'vertical_reach_jump', 'single_leg_jump']);
        $this->session = $this->makeSession($this->tester, $campaign, array_values($this->athletes));
    }

    private function pid(string $name): int
    {
        return $this->participantFor($this->session, $this->athletes[$name])->id;
    }

    /** @return array<int, array{int, int}> participant id → [sheet, column] */
    private function layout(): array
    {
        return SessionParticipant::query()->where('testing_session_id', $this->session->id)->whereNotNull('sheet')
            ->orderBy('sheet')->orderBy('sheet_position')->get()
            ->mapWithKeys(fn (SessionParticipant $participant) => [$participant->id => [$participant->sheet, $participant->sheet_position]])
            ->all();
    }

    private function arrange(?int $sheet, array $names): int
    {
        return app(ArrangeSheets::class)->save($this->tester, $this->session, $sheet, array_map(fn (string $name) => $this->pid($name), $names));
    }

    private function page(?int $sheet = null): Testable
    {
        return Livewire::withQueryParams($sheet === null ? [] : ['sheet' => $sheet])
            ->actingAs($this->tester)
            ->test(SessionSheetsPage::class, ['campaign' => $this->session->campaign_id, 'session' => $this->session->id]);
    }

    public function test_a_sheet_keeps_the_papers_column_order_and_sheets_number_on(): void
    {
        $this->assertSame(1, $this->arrange(null, ['John Wari', 'Holly Kila']));
        $this->assertSame(2, $this->arrange(null, ['Grace Wari']));

        $this->assertSame([
            $this->pid('John Wari') => [1, 1],
            $this->pid('Holly Kila') => [1, 2],
            $this->pid('Grace Wari') => [2, 1],
        ], $this->layout());
    }

    public function test_editing_a_sheet_reorders_it_and_moving_someone_closes_up_the_sheet_they_left(): void
    {
        $this->arrange(null, ['John Wari', 'Holly Kila', 'Dika Morea']);
        $this->arrange(null, ['Grace Wari']);

        // Grace moves to sheet 1, between the others: sheet 2 is left empty and goes.
        $this->assertSame(1, $this->arrange(1, ['Holly Kila', 'Grace Wari', 'John Wari']));

        $this->assertSame([
            $this->pid('Holly Kila') => [1, 1],
            $this->pid('Grace Wari') => [1, 2],
            $this->pid('John Wari') => [1, 3],
        ], $this->layout(), 'Dika came off the sheet, and the emptied sheet 2 was removed');
    }

    public function test_moving_the_only_athlete_off_an_earlier_sheet_renumbers_the_later_ones(): void
    {
        $this->arrange(null, ['Grace Wari']);
        $this->arrange(null, ['John Wari']);
        $this->arrange(null, ['Holly Kila']);

        // Grace joins sheet 3: sheet 1 empties, so sheet 3 is now sheet 2.
        $this->assertSame(2, $this->arrange(3, ['Holly Kila', 'Grace Wari']));
        $this->assertSame([
            $this->pid('John Wari') => [1, 1],
            $this->pid('Holly Kila') => [2, 1],
            $this->pid('Grace Wari') => [2, 2],
        ], $this->layout());
    }

    public function test_removing_a_sheet_keeps_its_athletes_and_their_results_and_renumbers(): void
    {
        $this->arrange(null, ['Holly Kila']);
        $this->arrange(null, ['Grace Wari']);
        app(RecordResults::class)->saveSheet($this->tester, $this->session, [
            $this->pid('Holly Kila') => [$this->testId('sit_and_reach') => ['N' => ['35', '', '']]],
        ]);

        app(ArrangeSheets::class)->remove($this->tester, $this->session, 1);

        $this->assertSame([$this->pid('Grace Wari') => [1, 1]], $this->layout());
        $this->assertSame(4, $this->session->activeParticipants()->count());
        $this->assertTrue(TestResult::query()->where('test_definition_id', $this->testId('sit_and_reach'))->exists());
    }

    public function test_a_sheet_needs_someone_at_most_ten_no_repeats_and_only_this_sessions_athletes(): void
    {
        $sheets = app(ArrangeSheets::class);

        foreach ([[], [$this->pid('Holly Kila'), $this->pid('Holly Kila')], array_fill(0, 11, $this->pid('Holly Kila'))] as $ids) {
            try {
                $sheets->save($this->tester, $this->session, null, $ids);
                $this->fail('A bad sheet was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('picked', $exception->errors());
            }
        }

        $other = $this->makeSession($this->tester, $this->session->campaign, [$this->athletes['Holly Kila']], 'Week 6');
        $outsider = $this->participantFor($other, $this->athletes['Holly Kila'])->id;

        $this->expectException(ValidationException::class);
        $sheets->save($this->tester, $this->session, null, [$outsider]);
    }

    public function test_removed_athletes_cannot_be_put_on_a_sheet(): void
    {
        app(ManageParticipants::class)->archive($this->tester, $this->participantFor($this->session, $this->athletes['Dika Morea']));

        $this->expectException(ValidationException::class);
        $this->arrange(null, ['Dika Morea']);
    }

    public function test_someone_without_testing_cannot_arrange_sheets(): void
    {
        $this->arrange(null, ['Holly Kila']);

        $this->expectException(AuthorizationException::class);
        app(ArrangeSheets::class)->save(User::factory()->create(), $this->session, null, [$this->pid('Grace Wari')]);
    }

    public function test_a_finalised_sessions_sheets_cannot_change(): void
    {
        $this->arrange(null, ['Holly Kila']);
        app(SetSessionStatus::class)->finalise($this->tester, $this->session);

        try {
            $this->arrange(null, ['Grace Wari']);
            $this->fail('A finalised session’s sheets changed.');
        } catch (ValidationException) {
            $this->assertSame([$this->pid('Holly Kila') => [1, 1]], $this->layout());
        }
    }

    public function test_the_sheet_grid_has_athletes_across_in_paper_order_and_every_test_and_trial_down(): void
    {
        $this->arrange(null, ['John Wari', 'Holly Kila']);

        $this->page()
            ->assertSet('sheetNo', 1)
            ->assertSeeInOrder(['John Wari', 'Holly Kila', 'Sit &amp; Reach', 'Trial 1', 'Trial 2', 'Trial 3', 'Vertical Reach', 'Reach', 'Jump', 'Left', 'Right'], false)
            ->assertSee('wire:model="sheetEntries.'.$this->pid('John Wari').'.'.$this->testId('sit_and_reach').'.N.0"', false)
            ->assertSee('wire:model="sheetEntries.'.$this->pid('Holly Kila').'.'.$this->testId('single_leg_jump').'.R.0"', false)
            ->assertSee('inputmode="decimal"', false)
            ->assertSee('hps.testing.draft:'.$this->tester->id.':'.$this->session->id.':sheet:1', false)
            ->assertSee("prop: 'sheetEntries'", false)
            ->assertSee('Tab key moves')
            ->assertSee('x-data="hpsSheetKeys()"', false)
            ->assertSee('data-tab-order="across"', false)
            ->assertSee('data-tab-order="down"', false)
            ->assertSee('x-on:keydown.tab="tab($event)"', false)
            ->assertSee('x-on:keydown.enter.prevent="enter($event)"', false)
            ->assertSee('2 athletes are not on a sheet yet.')
            // Room for the Save bar and the pinned test column when Tab scrolls the page.
            ->assertSee('data-save-bar', false)
            ->assertSee('overflow-x-auto scroll-pl-36 sm:scroll-pl-52', false)
            ->assertDontSee('Open');
    }

    public function test_saving_a_sheet_grades_each_athlete_like_by_test_does(): void
    {
        $this->arrange(null, ['John Wari', 'Holly Kila']);
        $holly = $this->pid('Holly Kila');
        $sitAndReach = $this->testId('sit_and_reach');
        $vertical = $this->testId('vertical_reach_jump');

        $this->page()
            ->set("sheetEntries.{$holly}.{$sitAndReach}.N.0", '33')
            ->set("sheetEntries.{$holly}.{$sitAndReach}.N.1", '35')
            ->set("sheetEntries.{$holly}.{$vertical}.N.reach", '240')
            ->set("sheetEntries.{$holly}.{$vertical}.N.jump", '295')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('results-saved')
            ->assertSee('1 athlete’s results saved and graded.')
            ->assertSee('Very Good');

        // The same numbers as ResultEntryTest's Holly, entered there by test.
        $overall = AthleteSessionResult::query()->where('session_participant_id', $holly)->sole();
        $this->assertSame(2, $overall->testResults()->count());
        $this->assertNull(AthleteSessionResult::query()->where('session_participant_id', $this->pid('John Wari'))->first(), 'nothing typed for John, so nothing saved');
    }

    public function test_a_save_sends_only_what_changed_so_it_never_undoes_another_testers_save(): void
    {
        $this->arrange(null, ['Holly Kila']);
        $holly = $this->pid('Holly Kila');
        $sitAndReach = $this->testId('sit_and_reach');
        $vertical = $this->testId('vertical_reach_jump');

        $page = $this->page();

        // Meanwhile, at the sit & reach station, someone saves Holly's result by test.
        app(RecordResults::class)->saveTest($this->tester, $this->session, TestDefinition::find($sitAndReach), [$holly => ['N' => ['40', '', '']]]);

        $page->set("sheetEntries.{$holly}.{$vertical}.N.reach", '240')
            ->set("sheetEntries.{$holly}.{$vertical}.N.jump", '295')
            ->call('save')
            ->assertHasNoErrors();

        $stored = TestResult::query()->where('test_definition_id', $sitAndReach)->sole();
        $this->assertSame('40', $stored->sides[0]['result'], 'the sit & reach saved by test survived the sheet save');
    }

    public function test_bad_values_are_refused_per_cell_and_nothing_is_saved(): void
    {
        $this->arrange(null, ['Holly Kila', 'John Wari']);
        $holly = $this->pid('Holly Kila');
        $john = $this->pid('John Wari');
        $sitAndReach = $this->testId('sit_and_reach');

        $this->page()
            ->set("sheetEntries.{$holly}.{$sitAndReach}.N.0", '35')
            ->set("sheetEntries.{$john}.{$sitAndReach}.N.0", '12.3456')
            ->call('save')
            ->assertHasErrors(["sheetEntries.{$john}.{$sitAndReach}.N.0", 'results'])
            ->assertSee('Fix 1 value on this sheet: John Wari (Sit &amp; Reach, Trial 1).', false);

        $this->assertSame(0, AthleteSessionResult::query()->count());
    }

    public function test_save_sheet_refuses_a_finalised_session_and_tests_outside_the_battery(): void
    {
        $holly = $this->pid('Holly Kila');

        try {
            app(RecordResults::class)->saveSheet($this->tester, $this->session, [$holly => [$this->testId('sprint_10m') => ['N' => ['1.7', '', '']]]]);
            $this->fail('A test outside the battery was saved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('results', $exception->errors());
        }

        app(SetSessionStatus::class)->finalise($this->tester, $this->session);

        $this->expectException(ValidationException::class);
        app(RecordResults::class)->saveSheet($this->tester, $this->session, [$holly => [$this->testId('sit_and_reach') => ['N' => ['35', '', '']]]]);
    }

    public function test_the_builder_picks_in_order_moves_columns_and_makes_the_sheet(): void
    {
        $page = $this->page()
            ->assertSee('Make one sheet for each paper result sheet')
            ->call('startNewSheet')
            ->assertSet('arranging', true)
            ->call('pick', $this->pid('Grace Wari'))
            ->call('pick', $this->pid('Holly Kila'))
            ->call('pick', $this->pid('Grace Wari')) // already picked: ignored
            ->call('movePicked', 1, -1)
            ->assertSet('picked', [$this->pid('Holly Kila'), $this->pid('Grace Wari')])
            ->call('saveArrangement')
            ->assertHasNoErrors()
            ->assertSet('arranging', false)
            ->assertSet('sheetNo', 1)
            ->assertSee('Sheet 1 saved.');

        $this->assertSame([$this->pid('Holly Kila') => [1, 1], $this->pid('Grace Wari') => [1, 2]], $this->layout());

        $page->call('startNewSheet')->call('saveArrangement')->assertHasErrors('picked');
    }

    public function test_a_finalised_session_shows_its_sheets_read_only(): void
    {
        $this->arrange(null, ['Holly Kila']);
        app(SetSessionStatus::class)->finalise($this->tester, $this->session);

        $this->page()
            ->assertSee('This session is finalised')
            ->assertDontSee('+ New sheet')
            ->assertDontSee('Save sheet 1')
            ->assertDontSee('Tab key moves')
            ->assertSee('disabled', false);
    }

    public function test_by_sheet_and_by_test_link_to_each_other_and_the_session_page_starts_by_sheet(): void
    {
        $params = ['campaign' => $this->session->campaign_id, 'session' => $this->session->id];

        $this->page()->assertSee(route('testing.sessions.results', $params), false);

        Livewire::actingAs($this->tester)->test(SessionResultsPage::class, $params)
            ->assertSee(route('testing.sessions.sheets', $params), false)
            ->assertSee('By sheet');

        $this->actingAs($this->tester)->get(route('testing.sessions.show', $params))
            ->assertOk()
            ->assertSee(route('testing.sessions.sheets', $params), false);
    }

    public function test_people_without_testing_cannot_reach_sheets(): void
    {
        $params = ['campaign' => $this->session->campaign_id, 'session' => $this->session->id];

        $this->actingAs(User::factory()->create())->get(route('testing.sessions.sheets', $params))->assertForbidden();
        $this->actingAs($this->tester)->get(route('testing.sessions.sheets', $params))->assertOk();
    }
}
