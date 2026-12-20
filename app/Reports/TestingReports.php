<?php

namespace App\Reports;

use App\Charts\ChartTheme;
use App\Charts\TestingCharts;
use App\Models\Athlete;
use App\Models\AthleteSessionResult;
use App\Models\BenchmarkSet;
use App\Models\Campaign;
use App\Models\SessionParticipant;
use App\Models\TestingSession;
use App\Testing\Progression;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Builds the data for the two PDF reports (ported from the Hub) from the FROZEN record only —
 * a finalised session's stored results and the progression over finalised sessions. Callers
 * authorize.
 *
 *  - Session report: one finalised session — every participant's per-test results (both sides
 *    for bilateral tests), with the benchmark (cohort + version) each was graded under, the
 *    totals, flags and the session's grade distribution chart.
 *  - Athlete report: one athlete within one campaign — their results per session, the Total %
 *    trend and per-test comparison charts, and the direction-aware progression deltas.
 */
class TestingReports
{
    public function __construct(
        private readonly Progression $progression,
        private readonly TestingCharts $charts,
    ) {
        //
    }

    /**
     * @return array<string, mixed>
     */
    public function session(TestingSession $session): array
    {
        if (! $session->isFinalised()) {
            throw new LogicException('Only finalised sessions can be reported.');
        }

        $session->loadMissing(['campaign.team', 'campaign.tests']);
        $campaign = $session->campaign;

        $results = $session->results()->with(['testResults', 'athlete', 'participant'])->get();
        $benchmarks = $this->benchmarksFor($results);
        $order = $campaign->tests->pluck('id')->flip();

        $rows = $results
            ->sortBy(fn (AthleteSessionResult $result) => mb_strtolower($result->athlete->full_name))
            ->values()
            ->map(fn (AthleteSessionResult $result) => [
                'result' => $result,
                'athlete' => $result->athlete,
                'archived' => $result->participant->isArchived(),
                'tests' => $result->testResults
                    ->sortBy(fn ($testResult) => $order[$testResult->test_definition_id] ?? PHP_INT_MAX)
                    ->values()
                    ->map(fn ($testResult) => [
                        'test' => $campaign->tests->firstWhere('id', $testResult->test_definition_id),
                        'result' => $testResult,
                        'benchmark' => ReportFormat::benchmark($benchmarks->get($testResult->benchmark_set_id), $testResult->cohort_fallback),
                        'flag' => ReportFormat::testFlag($testResult),
                    ]),
            ]);

        $withResults = $results->pluck('session_participant_id')->all();

        return [
            'campaign' => $campaign,
            'session' => $session,
            'number' => $this->numbers($campaign)[$session->id] ?? null,
            'rows' => $rows,
            // Active participants with nothing recorded (not scored, never 0%).
            'noData' => $session->activeParticipants()->with('athlete')->get()
                ->reject(fn (SessionParticipant $participant) => in_array($participant->id, $withResults, true))
                ->map(fn (SessionParticipant $participant) => $participant->athlete->full_name)
                ->sort()->values(),
            'distributionChart' => ReportPdf::svgDataUri($this->pdfCharts()->sessionDistribution($results, ChartTheme::LIGHT)),
            'gradeColours' => $this->charts->gradeColours(),
        ];
    }

    /**
     * Graphs only, for a finalised session: the overall-grade distribution, then each test that
     * has results, one graph per gender graded (each gender has its own benchmark bands), as on
     * the session page's Graph buttons.
     *
     * @return array<string, mixed>
     */
    public function sessionGraphs(TestingSession $session): array
    {
        if (! $session->isFinalised()) {
            throw new LogicException('Only finalised sessions can be reported.');
        }

        $session->loadMissing(['campaign.team', 'campaign.tests']);
        $campaign = $session->campaign;
        $results = $session->results()->with(['testResults', 'athlete'])->get();

        // Largest gender first, as the page's switcher orders them.
        $byGender = $results->groupBy(fn (AthleteSessionResult $result) => $result->gender)
            ->sortBy([fn (Collection $a, Collection $b) => $b->count() <=> $a->count()]);

        $sets = BenchmarkSet::query()->with(['bands', 'cohort'])
            ->whereIn('id', $results->flatMap(fn (AthleteSessionResult $result) => $result->testResults->pluck('benchmark_set_id'))->filter()->unique())
            ->get()->keyBy('id');

        $tests = $campaign->tests->map(function ($test) use ($byGender, $sets) {
            $graphs = $byGender->map(function (Collection $group, string $gender) use ($test, $sets) {
                $testResults = $group->map(fn (AthleteSessionResult $result) => $result->testResults->firstWhere('test_definition_id', $test->id))->filter();

                if ($testResults->isEmpty()) {
                    return null;
                }

                $set = $sets->get($testResults->pluck('benchmark_set_id')->filter()->first());
                $athletes = $group->map(fn (AthleteSessionResult $result) => [
                    'name' => $result->athlete->full_name,
                    'sides' => $result->testResults->firstWhere('test_definition_id', $test->id)->sides ?? [],
                ])->values()->all();

                return [
                    'gender' => $gender,
                    'count' => $testResults->count(),
                    'chart' => ReportPdf::svgDataUri($this->pdfCharts()->testColumns($test, $athletes, $set?->bandsArray() ?? [], ChartTheme::LIGHT)),
                    'note' => match (true) {
                        $set === null => __('No benchmark for :gender athletes on this test: not graded, no grade bands.', ['gender' => mb_strtolower($gender)]),
                        $testResults->contains('cohort_fallback', true) => __('Graded against the :cohort benchmark.', ['cohort' => $set->cohort->label()]),
                        default => null,
                    },
                ];
            })->filter()->values();

            return ['test' => $test, 'graphs' => $graphs];
        })->filter(fn (array $section) => $section['graphs']->isNotEmpty())->values();

        return [
            'campaign' => $campaign,
            'session' => $session,
            'number' => $this->numbers($campaign)[$session->id] ?? null,
            'athletes' => $results->count(),
            'distributionChart' => ReportPdf::svgDataUri($this->pdfCharts()->sessionDistribution($results, ChartTheme::LIGHT)),
            'tests' => $tests,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function athlete(Campaign $campaign, Athlete $athlete): array
    {
        $campaign->loadMissing(['team', 'tests']);
        $timeline = $this->progression->forAthlete($campaign, $athlete->id);
        $numbers = $this->numbers($campaign);
        $benchmarks = $this->benchmarksFor(collect($timeline)->pluck('result'));

        $byTest = $campaign->tests
            ->map(fn ($test) => [
                'test' => $test,
                'rows' => collect($timeline)
                    ->filter(fn (array $entry) => isset($entry['tests'][$test->id]))
                    ->map(function (array $entry) use ($test, $benchmarks) {
                        $row = $entry['tests'][$test->id];
                        $stored = $entry['result']->testResults->firstWhere('test_definition_id', $test->id);

                        return [
                            'entry' => $entry,
                            'row' => $row,
                            'benchmark' => ReportFormat::benchmark($benchmarks->get($stored?->benchmark_set_id), (bool) $stored?->cohort_fallback),
                            'flag' => $stored === null ? null : ReportFormat::testFlag($stored),
                        ];
                    })
                    ->values(),
            ])
            ->filter(fn (array $section) => $section['rows']->isNotEmpty())
            ->values();

        return [
            'campaign' => $campaign,
            'athlete' => $athlete,
            'timeline' => $timeline,
            'numbers' => $numbers,
            'byTest' => $byTest,
            'trendChart' => ReportPdf::svgDataUri($this->pdfCharts()->athleteTrend($timeline, $numbers, ChartTheme::LIGHT)),
            'testsChart' => ReportPdf::svgDataUri($this->pdfCharts()->athleteTests($campaign->tests, $timeline, $numbers, ChartTheme::LIGHT)),
            'gradeColours' => $this->charts->gradeColours(),
        ];
    }

    /**
     * The charts as the PDF draws them (light theme, PDF fonts).
     */
    private function pdfCharts(): TestingCharts
    {
        return $this->charts->using(ReportPdf::chartRenderer());
    }

    /**
     * Session id → its number among the campaign's finalised sessions (1, 2, …).
     *
     * @return array<int, int>
     */
    public function numbers(Campaign $campaign): array
    {
        return $this->progression->finalisedSessions($campaign)->keys()
            ->values()
            ->mapWithKeys(fn (int $id, int $index) => [$id => $index + 1])
            ->all();
    }

    /**
     * The stamped benchmark sets (with cohorts) of these results' test results.
     *
     * @param  Collection<int, AthleteSessionResult>  $results  with testResults loaded
     * @return Collection<int, BenchmarkSet>
     */
    private function benchmarksFor(Collection $results): Collection
    {
        $ids = $results->flatMap(fn (AthleteSessionResult $result) => $result->testResults->pluck('benchmark_set_id'))->filter()->unique()->values();

        return $ids->isEmpty() ? collect() : BenchmarkSet::query()->with('cohort')->whereIn('id', $ids)->get()->keyBy('id');
    }
}
