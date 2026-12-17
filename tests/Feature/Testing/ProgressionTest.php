<?php

namespace Tests\Feature\Testing;

use App\Livewire\Testing\AthleteProgressionPage;
use App\Livewire\Testing\ProgressionPage;
use App\Models\Athlete;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;
use App\Testing\Progression;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Progression within a campaign, derived from finalised results (ported from the Hub's E8 tests).
 */
class ProgressionTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private User $tester;

    private Team $team;

    private Campaign $campaign;

    /** @var array<string, Athlete> */
    private array $athletes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
        $this->team = Team::factory()->create(['name' => 'PNG Hunters U20']);
        $this->athletes = $this->teamWith($this->tester, $this->team, ['Kassman Kapi:male', 'Grace Kila:female', 'Dika Morea:male']);
        $this->campaign = $this->makeCampaign($this->tester, $this->team, ['sit_and_reach', 'sprint_10m', 'hand_grip_dynamometer'], 'Sprint squad 2027');
        $this->actingAs($this->tester);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function timelineOf(string $name, ?Campaign $campaign = null): array
    {
        return app(Progression::class)->forAthlete($campaign ?? $this->campaign, $this->athletes[$name]->id);
    }

    /**
     * @param  array<string, array<string, array<array-key, string>>>  $tests
     * @return array{0: Athlete, 1: array<string, array<string, array<array-key, string>>>}
     */
    private function row(string $name, array $tests): array
    {
        return [$this->athletes[$name], $tests];
    }

    private static function sit(string $value): array
    {
        return ['N' => [$value, '', '']];
    }

    public function test_the_first_session_with_data_is_the_baseline_and_a_late_entrant_gets_a_new_baseline(): void
    {
        $s1 = $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35')])]);
        $s2 = $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [
            $this->row('Kassman Kapi', ['sit_and_reach' => self::sit('42')]),
            $this->row('Grace Kila', ['sit_and_reach' => self::sit('30')]),
        ]);

        [$k1, $k2] = $this->timelineOf('Kassman Kapi');
        [$g2] = $this->timelineOf('Grace Kila');

        $this->assertSame($s1->id, $k1['session']->id);
        $this->assertSame(Progression::NOT_AVAILABLE, $k1['status']);
        $this->assertTrue($k1['baseline']);
        $this->assertNull($k1['overall_delta']);
        $this->assertSame(Progression::PROGRESSION, $k2['status']);
        $this->assertSame($s1->id, $k2['prior_session_id']);
        $this->assertSame('14.286', $k2['overall_delta']);
        $this->assertSame($s2->id, $g2['session']->id);
        $this->assertTrue($g2['baseline']);
    }

    public function test_progression_regression_and_unchanged_come_from_total_percent_and_output_is_deterministic(): void
    {
        foreach (['2026-11-10' => '35', '2026-12-10' => '42', '2027-01-10' => '33', '2027-02-10' => '34'] as $date => $value) {
            $this->sessionWith($this->tester, $this->campaign, $date, [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit($value)])]);
        }

        $timeline = $this->timelineOf('Kassman Kapi');

        $this->assertSame(['85.714', '100', '85.714', '85.714'], array_column($timeline, 'percent'));
        $this->assertSame([Progression::NOT_AVAILABLE, Progression::PROGRESSION, Progression::REGRESSION, Progression::UNCHANGED], array_column($timeline, 'status'));
        $this->assertSame([null, '14.286', '-14.286', '0'], array_column($timeline, 'overall_delta'));

        $project = fn (array $timeline) => array_map(fn (array $entry) => [$entry['session']->id, $entry['percent'], $entry['status'], $entry['overall_delta'], $entry['ideal'],
            array_map(fn (array $test) => [$test['status'], $test['score_delta'], $test['sides']], $entry['tests'])], $timeline);
        $this->assertSame($project($timeline), $project($this->timelineOf('Kassman Kapi')));
    }

    public function test_a_faster_sprint_is_progression_and_its_raw_change_an_improvement(): void
    {
        $grip = fn (string $left) => ['L' => [$left, '', ''], 'R' => ['', '', '']];
        $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sprint_10m' => ['N' => ['1.70', '', '']], 'hand_grip_dynamometer' => $grip('40')])]);
        $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [$this->row('Kassman Kapi', ['sprint_10m' => ['N' => ['1.45', '1.50', '']], 'hand_grip_dynamometer' => $grip('42')])]);
        $this->sessionWith($this->tester, $this->campaign, '2027-01-10', [$this->row('Kassman Kapi', ['sprint_10m' => ['N' => ['1.40', '', '']]])]);
        $this->sessionWith($this->tester, $this->campaign, '2027-02-10', [$this->row('Kassman Kapi', ['sprint_10m' => ['N' => ['1.48', '', '']]])]);

        $sprint = $this->testId('sprint_10m');
        $gripId = $this->testId('hand_grip_dynamometer');
        [, $t2, $t3, $t4] = $this->timelineOf('Kassman Kapi');

        // 1.70 → 1.45: the number went DOWN, and that is progress.
        $this->assertSame(Progression::PROGRESSION, $t2['tests'][$sprint]['status']);
        $this->assertSame('1', $t2['tests'][$sprint]['score_delta']);
        $this->assertSame(['result' => '1.45', 'prior_result' => '1.7', 'change' => '-0.25', 'indicator' => Progression::IMPROVED],
            array_intersect_key($t2['tests'][$sprint]['sides'][0], array_flip(['result', 'prior_result', 'change', 'indicator'])));

        // Same grade but faster: points unchanged, raw change still an improvement; then slower.
        $this->assertSame(Progression::UNCHANGED, $t3['tests'][$sprint]['status']);
        $this->assertSame(['-0.05', Progression::IMPROVED], [$t3['tests'][$sprint]['sides'][0]['change'], $t3['tests'][$sprint]['sides'][0]['indicator']]);
        $this->assertSame(['0.08', Progression::DECLINED], [$t4['tests'][$sprint]['sides'][0]['change'], $t4['tests'][$sprint]['sides'][0]['indicator']]);

        // Higher-is-better grip, left side: a bigger number is the improvement; the blank right side has no change.
        $this->assertSame(['L', '2', Progression::IMPROVED], [$t2['tests'][$gripId]['sides'][0]['side'], $t2['tests'][$gripId]['sides'][0]['change'], $t2['tests'][$gripId]['sides'][0]['indicator']]);
        $this->assertSame(['R', null, null], [$t2['tests'][$gripId]['sides'][1]['side'], $t2['tests'][$gripId]['sides'][1]['result'], $t2['tests'][$gripId]['sides'][1]['change']]);

        // The athlete page spells it out.
        Livewire::test(AthleteProgressionPage::class, ['campaign' => $this->campaign->id, 'athlete' => $this->athletes['Kassman Kapi']->id])
            ->assertSeeInOrder(['-0.25 sec', 'improved'])
            ->assertSeeInOrder(['+0.08 sec', 'declined']);
    }

    public function test_a_missed_session_is_skipped(): void
    {
        $s1 = $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [
            $this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35')]),
            $this->row('Dika Morea', ['sit_and_reach' => self::sit('25')]),
        ]);
        $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('36')])]);
        $s3 = $this->sessionWith($this->tester, $this->campaign, '2027-01-10', [
            $this->row('Kassman Kapi', ['sit_and_reach' => self::sit('37')]),
            $this->row('Dika Morea', ['sit_and_reach' => self::sit('33')]),
        ]);

        [$d1, $d3] = $this->timelineOf('Dika Morea');
        $sit = $this->testId('sit_and_reach');

        $this->assertTrue($d1['baseline']);
        $this->assertSame($s3->id, $d3['session']->id);
        $this->assertSame($s1->id, $d3['prior_session_id']);
        $this->assertSame(Progression::PROGRESSION, $d3['status']);
        $this->assertSame($s1->id, $d3['tests'][$sit]['prior_session_id']);
        $this->assertSame('8', $d3['tests'][$sit]['sides'][0]['change']);
    }

    public function test_each_test_compares_with_its_own_last_graded_result(): void
    {
        $s1 = $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sprint_10m' => ['N' => ['1.70', '', '']]])]);
        $s2 = $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35')])]);
        $this->sessionWith($this->tester, $this->campaign, '2027-01-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('36'), 'sprint_10m' => ['N' => ['1.45', '', '']]])]);

        $sit = $this->testId('sit_and_reach');
        $sprint = $this->testId('sprint_10m');
        [, $t2, $t3] = $this->timelineOf('Kassman Kapi');

        $this->assertSame($s1->id, $t2['prior_session_id']);
        $this->assertSame(Progression::NOT_AVAILABLE, $t2['tests'][$sit]['status']);
        $this->assertNull($t2['tests'][$sit]['sides'][0]['change']);

        $this->assertSame($s2->id, $t3['prior_session_id']);
        $this->assertSame($s1->id, $t3['tests'][$sprint]['prior_session_id']);
        $this->assertSame(Progression::PROGRESSION, $t3['tests'][$sprint]['status']);
        $this->assertSame($s2->id, $t3['tests'][$sit]['prior_session_id']);
        $this->assertSame(Progression::UNCHANGED, $t3['tests'][$sit]['status']);
    }

    public function test_comparison_never_crosses_campaigns_and_only_finalised_sessions_count(): void
    {
        $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35')])]);

        $other = $this->makeCampaign($this->tester, $this->team, ['sit_and_reach'], 'Another campaign');
        $o1 = $this->sessionWith($this->tester, $other, '2026-12-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('42')])]);

        [$first] = $this->timelineOf('Kassman Kapi', $other);
        $this->assertSame($o1->id, $first['session']->id);
        $this->assertTrue($first['baseline']);
        $this->assertCount(1, $this->timelineOf('Kassman Kapi'));

        // A session still in progress is not compared yet.
        $this->sessionWith($this->tester, $this->campaign, '2027-01-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('20')])], finalise: false);
        $this->assertCount(1, $this->timelineOf('Kassman Kapi'));

        Livewire::test(ProgressionPage::class, ['campaign' => $this->campaign->id])
            ->assertSee('1 session still in progress is not included until finalised.');
    }

    public function test_the_ideal_athlete_flag(): void
    {
        $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35'), 'sprint_10m' => ['N' => ['1.45', '', '']]])]); // 6 + 3 → 90%
        $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35'), 'sprint_10m' => ['N' => ['1.70', '', '']]])]); // sprint only Acceptable
        $this->sessionWith($this->tester, $this->campaign, '2027-01-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('42'), 'sprint_10m' => ['N' => ['1.45', '', '']]])]); // 7 + 3 → 100%

        $this->assertSame([true, false, true], array_column($this->timelineOf('Kassman Kapi'), 'ideal'));

        Livewire::test(AthleteProgressionPage::class, ['campaign' => $this->campaign->id, 'athlete' => $this->athletes['Kassman Kapi']->id])
            ->assertSee('★ Ideal');
    }

    public function test_the_overview_shows_each_athletes_total_and_change_and_links_to_them(): void
    {
        $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35')])]);
        $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [
            $this->row('Kassman Kapi', ['sit_and_reach' => self::sit('42')]),
            $this->row('Grace Kila', ['sit_and_reach' => self::sit('30')]),
        ]);
        $kassman = $this->athletes['Kassman Kapi'];

        Livewire::test(ProgressionPage::class, ['campaign' => $this->campaign->id])
            ->assertSee('85.7%')
            ->assertSee('▲')
            ->assertSee('+14.3%')
            ->assertSee('Baseline')
            ->assertSee('Latest session: overall grades')
            ->assertSee(route('testing.campaigns.progression.athlete', ['campaign' => $this->campaign->id, 'athlete' => $kassman->id]), false)
            ->assertDontSee('Open');

        // The campaign page links here once a session is finalised.
        $this->get(route('testing.campaigns.show', $this->campaign))->assertSee(route('testing.campaigns.progression', $this->campaign), false);
        $this->get(route('testing.campaigns.progression', $this->campaign))->assertOk();

        // No result in this campaign → not found.
        $this->get(route('testing.campaigns.progression.athlete', ['campaign' => $this->campaign->id, 'athlete' => $this->athletes['Dika Morea']->id]))->assertNotFound();
    }

    public function test_before_anything_is_finalised_the_page_says_so_and_the_campaign_has_no_link(): void
    {
        $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35')])], finalise: false);

        $this->get(route('testing.campaigns.show', $this->campaign))->assertDontSee(route('testing.campaigns.progression', $this->campaign), false);
        $this->get(route('testing.campaigns.progression', $this->campaign))->assertOk()->assertSee('No finalised results yet.');
    }

    public function test_only_testers_and_admins_see_progression(): void
    {
        $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [$this->row('Kassman Kapi', ['sit_and_reach' => self::sit('35')])]);
        $urls = [
            route('testing.campaigns.progression', $this->campaign),
            route('testing.campaigns.progression.athlete', ['campaign' => $this->campaign->id, 'athlete' => $this->athletes['Kassman Kapi']->id]),
        ];

        foreach ($urls as $url) {
            $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
            $this->actingAs(User::factory()->create(['can_book' => true, 'is_clinician' => true]))->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get($urls[0])->assertRedirect(route('login'));
    }
}
