<?php

namespace Tests\Feature\Testing;

use App\Actions\Results\RecordResults;
use App\Actions\Sessions\SetSessionStatus;
use App\Livewire\Testing\SessionResultsPage;
use App\Models\Athlete;
use App\Models\AthleteSessionResult;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\TestResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Result entry: one test at a time for everyone; blank is not done, 0 is a result, more than 3
 * decimal places is refused (never rounded); every save grades against the pinned benchmarks.
 * Finalised results cannot change; reopen, correct and finalise again works.
 */
class ResultEntryTest extends TestCase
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
        $this->athletes = $this->teamWith($this->tester, $team, ['Holly Kila:male', 'Grace Wari:female', 'John Wari:male']);
        $campaign = $this->makeCampaign($this->tester, $team, ['sit_and_reach', 'vertical_reach_jump', 'single_leg_jump']);
        $this->session = $this->makeSession($this->tester, $campaign, array_values($this->athletes));
    }

    private function page(?string $testKey = null)
    {
        return Livewire::withQueryParams($testKey === null ? [] : ['test' => $this->testId($testKey)])
            ->actingAs($this->tester)
            ->test(SessionResultsPage::class, ['campaign' => $this->session->campaign_id, 'session' => $this->session->id]);
    }

    private function pid(string $name): int
    {
        return $this->participantFor($this->session, $this->athletes[$name])->id;
    }

    private function overall(string $name): ?AthleteSessionResult
    {
        return AthleteSessionResult::query()->where('session_participant_id', $this->pid($name))->first();
    }

    public function test_holly_through_the_entry_screen_is_11_of_14_78_6_percent_very_good(): void
    {
        $holly = $this->pid('Holly Kila');

        $this->page()
            ->assertSet('testId', $this->testId('sit_and_reach')) // the first station by default
            ->set("entries.{$holly}.N.0", '33')
            ->set("entries.{$holly}.N.1", '35')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('results-saved')
            ->assertSee('1 athlete’s results saved and graded.')
            ->assertSee('35 cm · Very Good · 6 pts');

        $this->page('vertical_reach_jump')
            ->set("entries.{$holly}.N.reach", '240')
            ->set("entries.{$holly}.N.jump", '295')
            ->call('save')
            ->assertSee('55 cm · Good · 5 pts');

        $result = $this->overall('Holly Kila');
        $this->assertSame('11.0', $result->acquired);
        $this->assertSame(14, $result->maximum);
        $this->assertSame('78.571', $result->total_percent);
        $this->assertSame('Very Good', $result->overall_grade);
        $this->assertSame('Male', $result->gender);
        $this->assertSame($this->tester->id, $result->graded_by);

        // Stamped with the campaign's pinned set.
        $stamp = TestResult::query()->where('athlete_session_result_id', $result->id)->where('test_definition_id', $this->testId('sit_and_reach'))->sole();
        $this->assertSame(
            $this->session->campaign->pins()->where('test_definition_id', $this->testId('sit_and_reach'))->whereHas('cohort', fn ($q) => $q->where('gender', 'Male'))->value('benchmark_set_id'),
            $stamp->benchmark_set_id,
        );
    }

    public function test_blank_is_not_done_and_zero_is_a_real_result(): void
    {
        $holly = $this->pid('Holly Kila');

        $this->page()
            ->set("entries.{$holly}.N.0", '0')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNotNull($this->overall('Holly Kila'), 'A 0 is recorded and graded.');
        $this->assertNull($this->overall('Grace Wari'), 'Nobody is scored 0% for a blank.');

        $sides = TestResult::query()->where('athlete_session_result_id', $this->overall('Holly Kila')->id)->sole()->sides;
        $this->assertSame('0', $sides[0]['result']);
        $this->assertSame([0 => '0', 1 => null, 2 => null], $sides[0]['trials']);

        // Clearing the only value takes the athlete back out of the results.
        $this->page()->set("entries.{$holly}.N.0", '')->call('save');
        $this->assertNull($this->overall('Holly Kila'));
        $this->assertNull($this->overall('Grace Wari'));
    }

    public function test_more_than_three_decimal_places_is_refused_not_rounded_and_nothing_is_saved(): void
    {
        $holly = $this->pid('Holly Kila');
        $john = $this->pid('John Wari');

        $this->page()
            ->set("entries.{$holly}.N.0", '35')
            ->set("entries.{$john}.N.0", '20.1234')
            ->set("entries.{$john}.N.1", 'abc')
            ->call('save')
            ->assertHasErrors(["entries.{$john}.N.0", "entries.{$john}.N.1"])
            ->assertSee('At most 3 decimal places')
            ->assertSee('Enter a number (or leave it blank).')
            ->assertNotDispatched('results-saved')
            // What was typed stays on screen to be corrected.
            ->assertSet("entries.{$john}.N.0", '20.1234');

        $this->assertSame(0, AthleteSessionResult::query()->count(), 'All or nothing: Holly was not saved either.');

        $this->page()->set("entries.{$john}.N.0", '20.123')->set("entries.{$holly}.N.0", '35')->call('save')->assertHasNoErrors();
        $this->assertSame('20.123', TestResult::query()->where('athlete_session_result_id', $this->overall('John Wari')->id)->sole()->sides[0]['result']);
    }

    public function test_left_and_right_are_entered_and_graded_separately(): void
    {
        $holly = $this->pid('Holly Kila');

        $this->page('single_leg_jump')
            ->assertSee('Left')
            ->assertSee('Right')
            ->set("entries.{$holly}.L.0", '1.5')
            ->set("entries.{$holly}.R.0", '1.6')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Left: 1.5 m')
            ->assertSee('Right: 1.6 m');
    }

    public function test_only_the_sessions_participants_and_battery_tests_are_accepted(): void
    {
        $record = app(RecordResults::class);
        $outside = $this->makeSession($this->tester, $this->session->campaign, [], 'Other');
        $test = $this->session->campaign->tests->first();

        try {
            $record->saveTest($this->tester, $outside, $test, [$this->pid('Holly Kila') => ['N' => ['35']]]);
            $this->fail('Saved a result for someone outside the session.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('results', $exception->errors());
        }

        try {
            $record->saveTest($this->tester, $this->session, TestDefinition::query()->where('key', 'sprint_10m')->sole(), [$this->pid('Holly Kila') => ['N' => ['1.9']]]);
            $this->fail('Saved a test that is not in the battery.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('not in this campaign', $exception->errors()['results'][0]);
        }

        // A station outside the battery in the URL falls back to the first test.
        Livewire::withQueryParams(['test' => $this->testId('sprint_10m')])
            ->actingAs($this->tester)
            ->test(SessionResultsPage::class, ['campaign' => $this->session->campaign_id, 'session' => $this->session->id])
            ->assertSet('testId', $this->testId('sit_and_reach'));
    }

    public function test_finalised_results_cannot_change_and_reopen_correct_finalise_again_works(): void
    {
        $holly = $this->pid('Holly Kila');
        $this->page()->set("entries.{$holly}.N.0", '35')->call('save');
        app(SetSessionStatus::class)->finalise($this->tester, $this->session);

        $this->page()
            ->assertSee('This session is finalised')
            ->assertDontSee('Save Sit')
            ->set("entries.{$holly}.N.0", '40')
            ->call('save')
            ->assertHasErrors('results');

        $this->assertSame('35', TestResult::query()->where('athlete_session_result_id', $this->overall('Holly Kila')->id)->sole()->sides[0]['result']);

        $admin = User::factory()->admin()->create();
        app(SetSessionStatus::class)->reopen($admin, $this->session, 'Typo');

        $this->page()->set("entries.{$holly}.N.0", '40')->call('save')->assertHasNoErrors();
        app(SetSessionStatus::class)->finalise($this->tester, $this->session);

        $this->assertSame('40', TestResult::query()->where('athlete_session_result_id', $this->overall('Holly Kila')->id)->sole()->sides[0]['result']);
    }

    public function test_the_page_is_built_for_a_phone_and_keeps_unsaved_entries_on_the_device(): void
    {
        $html = $this->actingAs($this->tester)
            ->get(route('testing.sessions.results', ['campaign' => $this->session->campaign_id, 'session' => $this->session->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('inputmode="decimal"', $html);
        $this->assertStringContainsString('min-h-11', $html);
        // The draft is per user, session and test, so another person on the same phone never sees it.
        $this->assertStringContainsString('hpsResultDraft', $html);
        $this->assertStringContainsString(
            'hps.testing.draft:'.$this->tester->id.':'.$this->session->id.':'.$this->testId('sit_and_reach'),
            $html,
        );
        $this->assertStringContainsString('results-saved', $html);
        $this->assertStringContainsString('Unsaved changes', $html);
        $this->assertStringNotContainsString('Open', strip_tags($html));

        // Logging out clears drafts on the device.
        $this->assertSame(2, substr_count($html, 'hpsClearTestingDrafts'));
        $this->assertStringContainsString('window.hpsClearTestingDrafts = function', file_get_contents(resource_path('js/testing-drafts.js')));
        $this->assertStringContainsString("import './testing-drafts';", file_get_contents(resource_path('js/app.js')));
    }

    public function test_a_save_tells_the_page_the_entries_it_stored(): void
    {
        $holly = $this->pid('Holly Kila');

        $this->page()
            ->set("entries.{$holly}.N.0", ' 35 ')
            ->call('save')
            ->assertDispatched('results-saved', fn (string $event, array $params) => $params['testId'] === $this->testId('sit_and_reach')
                && $params['entries'][$holly]['N'][0] === '35');
    }

    /** The stored trials of an athlete's sit & reach. */
    private function trials(string $name): ?array
    {
        $result = $this->overall($name);

        return $result === null ? null : TestResult::query()->where('athlete_session_result_id', $result->id)
            ->where('test_definition_id', $this->testId('sit_and_reach'))->first()?->sides[0]['trials'];
    }

    public function test_two_testers_on_the_same_test_never_erase_each_others_athletes(): void
    {
        [$holly, $grace] = [$this->pid('Holly Kila'), $this->pid('Grace Wari')];
        $a = $this->page();
        $b = $this->page(); // opened before A saves

        $a->set("entries.{$holly}.N.0", '35')->call('save')->assertHasNoErrors();
        $b->set("entries.{$grace}.N.0", '30')->call('save')
            ->assertHasNoErrors()
            ->assertSee('1 athlete’s results saved and graded.')
            ->assertSet("entries.{$holly}.N.0", '35'); // A's result now shows on B's page

        $this->assertSame('35', $this->trials('Holly Kila')[0]);
        $this->assertSame('30', $this->trials('Grace Wari')[0]);
    }

    public function test_two_testers_can_fill_different_trials_of_one_athlete(): void
    {
        $holly = $this->pid('Holly Kila');
        $a = $this->page();
        $b = $this->page();

        $a->set("entries.{$holly}.N.0", '33')->call('save');
        $b->set("entries.{$holly}.N.1", '35')->call('save')->assertHasNoErrors();

        $this->assertSame(['33', '35', null], $this->trials('Holly Kila'));
    }

    public function test_the_same_value_changed_by_two_testers_is_kept_flagged_and_replaced_only_on_a_second_save(): void
    {
        [$holly, $grace] = [$this->pid('Holly Kila'), $this->pid('Grace Wari')];
        $a = $this->page();
        $b = $this->page();

        $a->set("entries.{$holly}.N.0", '35')->call('save');
        $b->set("entries.{$holly}.N.0", '20')->set("entries.{$grace}.N.0", '30')->call('save')
            ->assertHasErrors(["entries.{$holly}.N.0", 'results'])
            ->assertSee('Already saved: 35')
            ->assertSee('Holly Kila (Trial 1)')
            ->assertSee('1 athlete’s results saved and graded.')
            ->assertSet("entries.{$holly}.N.0", '20')  // still on screen
            ->assertSet("loaded.{$holly}.N.0", '35')
            ->assertDispatched('results-saved', fn (string $event, array $params) => $params['entries'][$holly]['N'][0] === '35' && $params['current'][$holly]['N'][0] === '20');

        $this->assertSame('35', $this->trials('Holly Kila')[0], 'A’s value is kept');
        $this->assertSame('30', $this->trials('Grace Wari')[0], 'the rest of B’s save went through');

        $b->call('save')->assertHasNoErrors();
        $this->assertSame('20', $this->trials('Holly Kila')[0], 'saving again replaces it');
    }

    public function test_both_testers_typing_the_same_value_is_not_a_conflict(): void
    {
        $holly = $this->pid('Holly Kila');
        $a = $this->page();
        $b = $this->page();

        $a->set("entries.{$holly}.N.0", '35')->call('save');
        $b->set("entries.{$holly}.N.0", '35')->call('save')->assertHasNoErrors();

        $this->assertSame('35', $this->trials('Holly Kila')[0]);
    }

    public function test_a_page_with_nothing_changed_writes_nothing(): void
    {
        $holly = $this->pid('Holly Kila');
        $b = $this->page();
        $this->page()->set("entries.{$holly}.N.0", '35')->call('save');
        $before = $this->overall('Holly Kila')->updated_at;

        $this->travel(5)->minutes();
        $b->call('save')->assertHasNoErrors()->assertSee('Nothing new to save for this test.');

        $this->assertSame('35', $this->trials('Holly Kila')[0]);
        $this->assertTrue($before->equalTo($this->overall('Holly Kila')->updated_at));
    }

    public function test_the_guide_is_offered_while_results_can_be_entered(): void
    {
        $this->page()->assertSee('How to use By test')->assertSee('Using By test')->assertSee('hps.testing.byTestGuide:'.$this->tester->id);

        app(SetSessionStatus::class)->finalise($this->tester, $this->session);
        $this->page()->assertDontSee('How to use By test');
    }
}
