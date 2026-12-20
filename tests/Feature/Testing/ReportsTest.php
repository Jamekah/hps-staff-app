<?php

namespace Tests\Feature\Testing;

use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\TestingSession;
use App\Models\User;
use App\Reports\ReportPdf;
use App\Reports\TestingReports;
use App\Testing\TestingAudit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The PDF session and athlete reports over finalised results (ported from the Hub's E9 tests),
 * and how HPS delivers them: a 5-minute signed link on S3 (the Android app cannot save a download
 * from the app's own address), a stream locally, and an hourly prune of stored files.
 *
 * What a PDF says is checked on the HTML dompdf renders from (ReportPdf::html), since dompdf
 * compresses its text; the PDF itself is checked for being a real PDF.
 */
class ReportsTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private User $tester;

    private Campaign $campaign;

    private TestingSession $s1;

    private TestingSession $s2;

    /** @var array<string, Athlete> */
    private array $athletes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tester = User::factory()->tester()->create();
        $team = Team::factory()->create(['name' => 'PNG Hunters U20', 'sport' => 'Rugby League']);
        $this->athletes = $this->teamWith($this->tester, $team, ['Kassman Kapi:male', 'Grace Kila:female', 'Dika Morea:male']);
        $this->campaign = $this->makeCampaign($this->tester, $team, ['sit_and_reach', 'sprint_10m', 'hand_grip_dynamometer'], 'Sprint squad 2027');

        $kassman = $this->athletes['Kassman Kapi'];
        $grace = $this->athletes['Grace Kila'];
        $this->s1 = $this->sessionWith($this->tester, $this->campaign, '2026-11-10', [
            [$kassman, ['sit_and_reach' => ['N' => ['35', '', '']], 'sprint_10m' => ['N' => ['1.70', '', '']], 'hand_grip_dynamometer' => ['L' => ['40', '', ''], 'R' => ['42', '', '']]]],
            [$grace, ['sit_and_reach' => ['N' => ['30', '', '']]]],
        ]);
        $this->s2 = $this->sessionWith($this->tester, $this->campaign, '2026-12-10', [
            [$kassman, ['sit_and_reach' => ['N' => ['42', '', '']], 'sprint_10m' => ['N' => ['1.45', '', '']], 'hand_grip_dynamometer' => ['L' => ['44', '', ''], 'R' => ['45', '', '']]]],
            [$grace, ['sit_and_reach' => ['N' => ['33', '', '']]]],
        ]);
        $this->actingAs($this->tester);
    }

    private function sessionUrl(?TestingSession $session = null): string
    {
        return route('testing.sessions.report', ['campaign' => $this->campaign->id, 'session' => ($session ?? $this->s2)->id]);
    }

    private function athleteUrl(string $name = 'Kassman Kapi'): string
    {
        return route('testing.campaigns.progression.athlete.report', ['campaign' => $this->campaign->id, 'athlete' => $this->athletes[$name]->id]);
    }

    private static function text(string $html): string
    {
        return (string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));
    }

    public function test_a_session_report_is_a_pdf_streamed_locally_and_logged(): void
    {
        $response = $this->get($this->sessionUrl());

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment', $response->headers->get('content-disposition'));
        $this->assertStringContainsString('sprint-squad-2027-session-2026-12-10-2026-12-10.pdf', $response->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $this->assertSame('%PDF-', substr($response->getContent(), 0, 5));
        $this->assertGreaterThan(10_000, strlen($response->getContent()));

        $entry = AuditLog::query()->where('action', TestingAudit::REPORT_DOWNLOADED)->sole();
        $this->assertSame($this->tester->id, $entry->actor_id);
        $this->assertSame('session', $entry->metadata['report']);
        $this->assertSame($this->s2->id, $entry->metadata['session_id']);
        $this->assertSame(2, $entry->metadata['athletes']);
    }

    public function test_the_session_report_says_who_did_what_against_which_benchmark(): void
    {
        $text = self::text(app(ReportPdf::class)->html('reports.session', app(TestingReports::class)->session($this->s2)));

        foreach ([
            'Session report', 'High-Performance Sports', 'Sprint squad 2027', 'PNG Hunters U20 · Rugby League',
            'Kassman Kapi', 'Grace Kila', 'Sit & Reach', 'Hand Grip', '1.45 sec',
            'Excellent', // sit and reach 42
            'Pass',      // sprint 1.45 on the three-grade sprint scale
            'Graded as Male', 'Male, v1', 'Distribution of overall grades',
            'Comparability:', 'benchmark version used', '(PNG time)',
            'Dika Morea', // in the team, never added: not in this report
        ] as $needle) {
            if ($needle === 'Dika Morea') {
                $this->assertStringNotContainsString($needle, $text);

                continue;
            }
            $this->assertStringContainsString($needle, $text);
        }

        // Bilateral: both sides listed.
        $this->assertMatchesRegularExpression('/\bL\b.*44.*\bR\b.*45/u', $text);

        // The hidden adult age group is never printed.
        $this->assertStringNotContainsString('Open', $text);
        $this->assertStringNotContainsString('15-18', $text);
    }

    public function test_an_athlete_report_carries_both_charts_and_direction_aware_changes(): void
    {
        $response = $this->get($this->athleteUrl());
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame('%PDF-', substr($response->getContent(), 0, 5));

        $html = app(ReportPdf::class)->html('reports.athlete', app(TestingReports::class)->athlete($this->campaign, $this->athletes['Kassman Kapi']));
        $text = self::text($html);

        $this->assertSame(2, substr_count($html, 'src="data:image/svg+xml;base64,'));
        foreach (['Athlete report', 'Kassman Kapi', 'Total % by session', 'Score by test', 'S1', 'S2', 'Baseline', '-0.25 sec, improved', 'pts, progression', 'Male, v1', 'Comparability:'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertStringNotContainsString('Open', $text);

        $entry = AuditLog::query()->where('action', TestingAudit::REPORT_DOWNLOADED)->sole();
        $this->assertSame(['athlete', $this->athletes['Kassman Kapi']->id], [$entry->metadata['report'], $entry->metadata['athlete_id']]);
    }

    public function test_results_recorded_before_release_b_appear_with_no_re_entry(): void
    {
        // Holly's acceptance case, entered as in Release A and finalised.
        $holly = $this->teamWith($this->tester, $this->campaign->team, ['Holly Kila:male'])['Holly Kila'];
        $campaign = $this->makeCampaign($this->tester, $this->campaign->team, ['sit_and_reach', 'vertical_reach_jump'], 'Pre-season');
        $this->sessionWith($this->tester, $campaign, '2027-01-11', [
            [$holly, ['sit_and_reach' => ['N' => ['33', '35', '']], 'vertical_reach_jump' => ['N' => ['reach' => '240', 'jump' => '295']]]],
        ]);

        $this->get(route('testing.campaigns.progression', $campaign))->assertSeeInOrder(['Holly Kila', '78.6%', 'Very Good', 'Baseline']);

        $text = self::text(app(ReportPdf::class)->html('reports.athlete', app(TestingReports::class)->athlete($campaign, $holly)));
        $this->assertStringContainsString('78.6%', $text);
        $this->assertStringContainsString('Very Good', $text);
        $this->assertStringContainsString('11 / 14', $text);
    }

    public function test_on_s3_the_pdf_is_stored_privately_and_the_download_is_a_five_minute_signed_link(): void
    {
        config(['filesystems.default' => 's3', 'filesystems.disks.s3.driver' => 's3']);
        Storage::fake('s3');

        $response = $this->get($this->sessionUrl());

        $response->assertRedirect();
        $files = Storage::disk('s3')->files(ReportPdf::STORAGE_DIRECTORY);
        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('#^testing-reports/[A-Za-z0-9]{40}\.pdf$#', $files[0]);
        $this->assertSame('%PDF-', substr(Storage::disk('s3')->get($files[0]), 0, 5));
        $this->assertStringContainsString($files[0], $response->headers->get('location'));
        $this->assertStringContainsString('expiration=', $response->headers->get('location'));
    }

    public function test_stored_reports_are_pruned_after_an_hour_and_the_prune_runs_hourly(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('testing-reports/old.pdf', '%PDF-old');
        $disk->put('testing-reports/new.pdf', '%PDF-new');
        $disk->put('documents/keep.pdf', '%PDF-doc');
        touch($disk->path('testing-reports/old.pdf'), now()->subMinutes(61)->getTimestamp());

        $this->artisan('testing:prune-reports')->expectsOutput('1 report deleted.')->assertSuccessful();

        $this->assertFalse($disk->exists('testing-reports/old.pdf'));
        $this->assertTrue($disk->exists('testing-reports/new.pdf'));
        $this->assertTrue($disk->exists('documents/keep.pdf'));

        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'testing:prune-reports'));
        $this->assertNotNull($event, 'testing:prune-reports is not scheduled.');
        $this->assertSame('0 * * * *', $event->expression);
    }

    public function test_a_session_still_in_progress_cannot_be_exported(): void
    {
        $open = $this->sessionWith($this->tester, $this->campaign, '2027-01-10', [[$this->athletes['Kassman Kapi'], ['sit_and_reach' => ['N' => ['40', '', '']]]]], finalise: false);

        $this->get($this->sessionUrl($open))->assertForbidden();
        $this->assertSame(0, AuditLog::query()->where('action', TestingAudit::REPORT_DOWNLOADED)->count());
    }

    public function test_an_athlete_with_no_finalised_result_in_the_campaign_has_no_report(): void
    {
        $this->get($this->athleteUrl('Dika Morea'))->assertNotFound();
    }

    public function test_the_logo_is_optional(): void
    {
        $this->assertStringStartsWith('data:image/png;base64,', ReportPdf::logoDataUri(public_path('images/logo.png')));
        $this->assertNull(ReportPdf::logoDataUri(public_path('images/missing.png')));
        $this->assertNull(ReportPdf::logoDataUri(base_path('composer.json'))); // not an image
    }

    public function test_rendering_raises_a_low_memory_limit_but_never_lowers_one(): void
    {
        $original = ini_get('memory_limit');

        try {
            $this->assertSame(128 * 1024 ** 2, ReportPdf::bytes('128M'));
            $this->assertSame(1024 ** 3, ReportPdf::bytes('1G'));
            $this->assertSame(-1, ReportPdf::bytes('-1'));

            ini_set('memory_limit', '128M');
            ReportPdf::ensureMemory();
            $this->assertSame(ReportPdf::MEMORY_LIMIT, ini_get('memory_limit'));

            ini_set('memory_limit', '1G');
            ReportPdf::ensureMemory();
            $this->assertSame('1G', ini_get('memory_limit'));

            ini_set('memory_limit', '-1');
            ReportPdf::ensureMemory();
            $this->assertSame('-1', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $original);
        }
    }

    public function test_only_testers_and_admins_get_reports(): void
    {
        foreach ([$this->sessionUrl(), $this->athleteUrl()] as $url) {
            $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
            $this->actingAs(User::factory()->create(['can_book' => true, 'is_clinician' => true]))->get($url)->assertForbidden();
        }

        // Another campaign's session id under this campaign is not found.
        $other = $this->makeCampaign($this->tester, $this->campaign->team, ['sit_and_reach'], 'Other');
        $this->actingAs($this->tester)->get(route('testing.sessions.report', ['campaign' => $other->id, 'session' => $this->s2->id]))->assertNotFound();

        auth()->logout();
        $this->get($this->sessionUrl())->assertRedirect(route('login'));
    }

    public function test_the_graphs_pdf_has_the_grade_chart_then_each_tests_graph_per_gender_and_is_logged(): void
    {
        $url = route('testing.sessions.graphs', ['campaign' => $this->campaign->id, 'session' => $this->s2->id]);

        $response = $this->get($url);
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('sprint-squad-2027-session-2026-12-10-graphs-2026-12-10.pdf', $response->headers->get('content-disposition'));
        $this->assertSame('%PDF-', substr($response->getContent(), 0, 5));
        $this->assertSame('session_graphs', AuditLog::query()->where('action', TestingAudit::REPORT_DOWNLOADED)->sole()->metadata['report']);

        $html = app(ReportPdf::class)->html('reports.session-graphs', app(TestingReports::class)->sessionGraphs($this->s2));
        $text = self::text($html);

        // Sit & Reach was done by both genders; the sprint and grip by Kassman (male) only.
        $this->assertStringContainsString('Distribution of overall grades', $text);
        $this->assertStringContainsString('Sit & Reach · Male', $text);
        $this->assertStringContainsString('Sit & Reach · Female', $text);
        $this->assertStringContainsString('10m Sprint · Male', $text);
        $this->assertStringNotContainsString('10m Sprint · Female', $text);
        $this->assertSame(5, substr_count($html, 'src="data:image/svg+xml;base64,'), 'the distribution plus four test graphs');
        $this->assertStringNotContainsString('Results by athlete', $text, 'graphs only, no tables');
        $this->assertStringNotContainsString('Open', $text);
    }

    public function test_the_graphs_pdf_is_for_finalised_sessions_and_testers_only(): void
    {
        $session = $this->sessionWith($this->tester, $this->campaign, '2027-01-10', [[$this->athletes['Dika Morea'], ['sit_and_reach' => ['N' => ['30', '', '']]]]], finalise: false);

        $this->get(route('testing.sessions.graphs', ['campaign' => $this->campaign->id, 'session' => $session->id]))->assertForbidden();
        $this->actingAs(User::factory()->create())
            ->get(route('testing.sessions.graphs', ['campaign' => $this->campaign->id, 'session' => $this->s2->id]))
            ->assertForbidden();
    }
}
