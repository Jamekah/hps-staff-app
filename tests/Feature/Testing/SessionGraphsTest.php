<?php

namespace Tests\Feature\Testing;

use App\Charts\ChartTheme;
use App\Charts\TestingCharts;
use App\Livewire\Testing\SessionPage;
use App\Models\Athlete;
use App\Models\AthleteSessionResult;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Finalised session page: the grade bars open a list of their athletes, and each test opens its
 * own graph (its own scale, the gender's grade bands behind the results). Ported from the Hub.
 */
class SessionGraphsTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private User $tester;

    private Campaign $campaign;

    private TestingSession $session;

    /** @var array<string, Athlete> */
    private array $athletes;

    private TestDefinition $sitAndReach;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
        $team = Team::factory()->create(['name' => 'PNG Hunters U20']);
        $this->athletes = $this->teamWith($this->tester, $team, ['Kassman Kapi:male', 'Grace Kila:female', 'Dika Morea:male']);
        $this->campaign = $this->makeCampaign($this->tester, $team, ['sit_and_reach', 'sprint_10m', 'hand_grip_dynamometer'], 'Sprint squad 2027');

        // Kassman and Grace are graded against different genders' benchmarks.
        $this->session = $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [
            [$this->athletes['Kassman Kapi'], ['sit_and_reach' => ['N' => ['35', '', '']], 'sprint_10m' => ['N' => ['1.70', '', '']], 'hand_grip_dynamometer' => ['L' => ['40', '', ''], 'R' => ['42', '', '']]]],
            [$this->athletes['Grace Kila'], ['sit_and_reach' => ['N' => ['30', '', '']]]],
        ]);
        $this->sitAndReach = TestDefinition::query()->where('key', 'sit_and_reach')->sole();
        $this->actingAs($this->tester);
    }

    private function page(?TestingSession $session = null): Testable
    {
        return Livewire::test(SessionPage::class, ['campaign' => $this->campaign->id, 'session' => ($session ?? $this->session)->id]);
    }

    public function test_the_finalised_page_has_the_grade_chart_the_report_and_a_graph_per_recorded_test(): void
    {
        $this->page()
            ->assertSee('Overall grades')
            ->assertSee('data-grade="', false)
            ->assertSee('role="button"', false)
            ->assertSee(route('testing.sessions.report', ['campaign' => $this->campaign->id, 'session' => $this->session->id]), false)
            ->assertSee(route('testing.campaigns.progression', $this->campaign), false)
            ->assertSee('aria-label="Graph of Sit &amp; Reach"', false)
            ->assertDontSee('Open');
    }

    public function test_each_grade_bar_opens_its_athletes_with_total_and_a_progression_link(): void
    {
        $page = $this->page();
        $kassman = $this->athletes['Kassman Kapi'];
        $grade = TestingCharts::gradeKey(AthleteSessionResult::query()->where('athlete_id', $kassman->id)->value('overall_grade'));

        $page->call('openGrade', $grade)
            ->assertSet('gradeKey', $grade)
            ->assertSee('Kassman Kapi')
            ->assertSee(route('testing.campaigns.progression.athlete', ['campaign' => $this->campaign->id, 'athlete' => $kassman->id]), false)
            ->assertSee('progression →');
    }

    public function test_a_test_opens_its_own_graph_with_a_tab_per_gender_showing_only_that_gender(): void
    {
        $page = $this->page()
            ->call('openTestChart', $this->sitAndReach->id)
            ->assertSet('chartTestId', $this->sitAndReach->id)
            ->assertSee('role="tablist"', false)
            ->assertSee('>Excellent</text>', false); // the grade bands, named in the legend

        $genders = $page->viewData('testChart')['genders'];
        $this->assertEqualsCanonicalizing(['Male', 'Female'], array_column($genders, 'key'));

        foreach (['Male' => 'Kassman Kapi', 'Female' => 'Grace Kila'] as $gender => $name) {
            $svg = $page->call('showChartGender', $gender)->viewData('testChart')['svg'];
            $this->assertStringContainsString(">{$name}</text>", $svg);
            $this->assertStringNotContainsString('>'.($name === 'Kassman Kapi' ? 'Grace Kila' : 'Kassman Kapi').'</text>', $svg);
            $this->assertStringContainsString('data-theme="light"', $svg);
        }

        $page->call('closeChart')->assertSet('chartTestId', null)->assertDontSee('role="tablist"', false);
    }

    public function test_graphs_and_grade_lists_are_for_finalised_sessions_and_the_campaigns_own_tests(): void
    {
        $outside = TestDefinition::query()->whereNotIn('id', $this->campaign->tests->pluck('id'))->firstOrFail();
        $this->page()->call('openTestChart', $outside->id)->assertNotFound();

        $open = $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [[$this->athletes['Kassman Kapi'], ['sit_and_reach' => ['N' => ['40', '', '']]]]], finalise: false);

        $this->page($open)
            ->assertDontSee('Overall grades')
            ->assertDontSee('data-grade="', false)
            ->assertDontSee('Graph of', false)
            ->assertDontSee('report.pdf', false);
        $this->page($open)->call('openTestChart', $this->sitAndReach->id)->assertForbidden();
        $this->page($open)->call('openGrade', 'excellent')->assertForbidden();
    }

    public function test_the_value_axis_covers_the_bands_starts_at_zero_when_they_reach_near_it_and_uses_tidy_ticks(): void
    {
        $sitAndReach = [['lo' => null, 'hi' => '1'], ['lo' => '1', 'hi' => '8'], ['lo' => '8', 'hi' => '16'], ['lo' => '16', 'hi' => '21'], ['lo' => '21', 'hi' => '32'], ['lo' => '32', 'hi' => '42'], ['lo' => '42', 'hi' => null]];
        $axis = TestingCharts::valueAxis($sitAndReach, [35, 22]);
        $this->assertSame([0.0, 50.0], [$axis['min'], $axis['max']]);
        $this->assertSame(['0', '10', '20', '30', '40', '50'], array_column($axis['ticks'], 'label'));

        // A timed test stays close to its thresholds instead of starting at zero.
        $sprint = [['lo' => null, 'hi' => '1.80'], ['lo' => '1.80', 'hi' => '1.95'], ['lo' => '1.95', 'hi' => '2.10'], ['lo' => '2.10', 'hi' => null]];
        $axis = TestingCharts::valueAxis($sprint, [1.85]);
        $this->assertSame([1.7, 2.2], [$axis['min'], $axis['max']]);
        $this->assertSame('1.7', $axis['ticks'][0]['label']);

        // A result outside the bands widens the axis to fit it.
        $this->assertGreaterThanOrEqual(63.0, TestingCharts::valueAxis($sitAndReach, [63])['max']);
    }

    public function test_athletes_are_ordered_best_first_by_the_tests_direction(): void
    {
        $charts = app(TestingCharts::class);
        $athletes = [
            ['name' => 'Slow Sam', 'sides' => [['side' => 'N', 'result' => '2.10', 'grade' => null]]],
            ['name' => 'Fast Fay', 'sides' => [['side' => 'N', 'result' => '1.60', 'grade' => null]]],
            ['name' => 'No Result Ned', 'sides' => []],
        ];
        $order = function (string $svg): array {
            preg_match_all('/>(Slow Sam|Fast Fay|No Result Ned)<\/text>/', $svg, $matches);

            return $matches[1];
        };

        $sprint = TestDefinition::query()->where('key', 'sprint_10m')->sole(); // lower is better
        $this->assertSame(['Fast Fay', 'Slow Sam', 'No Result Ned'], $order($charts->testColumns($sprint, $athletes, [], ChartTheme::LIGHT)));
        $this->assertSame(['Slow Sam', 'Fast Fay', 'No Result Ned'], $order($charts->testColumns($this->sitAndReach, $athletes, [], ChartTheme::LIGHT)));
    }

    public function test_each_athletes_grade_has_its_colour_square_and_the_graphs_have_their_own_pdf(): void
    {
        $grade = AthleteSessionResult::query()->where('session_participant_id', $this->participantFor($this->session, $this->athletes['Kassman Kapi'])->id)->sole()->overall_grade;
        $colour = app(TestingCharts::class)->gradeColour($grade);

        $this->page()
            ->assertSee('style="background-color: '.$colour.'"', false)
            ->assertSee(route('testing.sessions.graphs', ['campaign' => $this->campaign->id, 'session' => $this->session->id]), false)
            ->assertSee('Download graphs (PDF)')
            ->assertSee('px-4 text-xs font-bold uppercase', false);
    }
}
