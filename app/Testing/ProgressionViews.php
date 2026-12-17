<?php

namespace App\Testing;

use App\Charts\TestingCharts;
use App\Enums\SessionStatus;
use App\Models\Athlete;
use App\Models\AthleteSessionResult;
use App\Models\BenchmarkSet;
use App\Models\Campaign;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Reports\TestingReports;
use Illuminate\Support\Collection;

/**
 * View data for the Testing analysis pages (ported from the Hub): a campaign's progression,
 * one athlete's progression and a finalised session's graphs — everything the pages render,
 * fully loaded, with charts drawn as server-side SVG (light theme; HPS has no dark mode).
 *
 * Only finalised sessions feed any of it. Callers authorize. Read-only.
 */
class ProgressionViews
{
    public function __construct(
        private readonly Progression $progression,
        private readonly TestingCharts $charts,
        private readonly TestingReports $reports,
    ) {
        //
    }

    /**
     * @return array<string, mixed>
     */
    public function campaign(Campaign $campaign): array
    {
        $campaign->loadMissing('team');
        $timelines = $this->progression->forCampaign($campaign);
        $sessions = $this->progression->finalisedSessions($campaign)->values();
        $latest = $sessions->last();
        $latestResults = $latest === null ? collect() : AthleteSessionResult::query()->where('testing_session_id', $latest->id)->get(['id', 'overall_grade']);

        return [
            'campaign' => $campaign,
            'sessions' => $sessions,
            'numbers' => $this->reports->numbers($campaign),
            'openSessions' => $campaign->sessions()->where('status', SessionStatus::Open)->count(),
            // athlete id → session id → entry
            'cells' => collect($timelines)->map(fn (array $timeline) => collect($timeline)->keyBy('session_id')),
            'athletes' => Athlete::withTrashed()->whereIn('id', array_keys($timelines))->orderBy('full_name')->get(),
            'latestSession' => $latestResults->isEmpty() ? null : $latest,
            'distributionChart' => $latestResults->isEmpty() ? null : $this->charts->sessionDistribution($latestResults),
        ];
    }

    /**
     * One athlete's progression in the campaign (empty timeline when they have no result).
     *
     * @return array<string, mixed>
     */
    public function athlete(Campaign $campaign, Athlete $athlete): array
    {
        $campaign->loadMissing(['team', 'tests']);
        $timeline = $this->progression->forAthlete($campaign, $athlete->id);
        $numbers = $this->reports->numbers($campaign);

        return [
            'campaign' => $campaign,
            'athlete' => $athlete,
            'timeline' => $timeline,
            'sessionTitles' => collect($timeline)->pluck('session.title', 'session_id'),
            'numbers' => $numbers,
            'trendChart' => $this->charts->athleteTrend($timeline, $numbers),
            'testsChart' => $this->charts->athleteTests($campaign->tests, $timeline, $numbers),
            'comparedSeries' => array_map(fn (array $entry) => 'S'.($numbers[$entry['session_id']] ?? '?'), array_slice($timeline, -TestingCharts::COMPARE_SESSIONS)),
        ];
    }

    /**
     * A session's graded results keyed by participant id and — for a finalised session with
     * results — its grade distribution chart and the athletes behind each bar.
     *
     * @return array{results: Collection<int, AthleteSessionResult>, chartsAvailable: bool, distributionChart: string|null, gradeGroups: Collection<string, array<string, mixed>>}
     */
    public function session(TestingSession $session): array
    {
        $results = $session->results()->with(['testResults', 'athlete'])->get()->keyBy('session_participant_id');
        $available = $session->isFinalised() && $results->isNotEmpty();

        return [
            'results' => $results,
            'chartsAvailable' => $available,
            'distributionChart' => $available ? $this->charts->sessionDistribution($results->values(), interactive: true) : null,
            'gradeGroups' => $available ? $this->gradeGroups($results) : collect(),
        ];
    }

    /**
     * One test across a finalised session for one gender (each gender is graded against its own
     * benchmark, so each has its own bands), plus the genders to switch between, largest first.
     *
     * @param  Collection<int, AthleteSessionResult>  $results  with testResults and athlete loaded
     * @return array<string, mixed>|null
     */
    public function testChart(TestDefinition $test, Collection $results, ?string $gender): ?array
    {
        if ($results->isEmpty()) {
            return null;
        }

        $byGender = $results->values()
            ->groupBy(fn (AthleteSessionResult $result) => $result->gender)
            ->sortBy([fn (Collection $a, Collection $b) => $b->count() <=> $a->count()]);
        $gender = $byGender->has($gender ?? '') ? $gender : $byGender->keys()->first();
        $group = $byGender->get($gender);

        $testResults = $group->map(fn (AthleteSessionResult $result) => $result->testResults->firstWhere('test_definition_id', $test->id))->filter();
        $setId = $testResults->pluck('benchmark_set_id')->filter()->first();
        $set = $setId === null ? null : BenchmarkSet::query()->with(['bands', 'cohort'])->find($setId);
        $athletes = $group->map(fn (AthleteSessionResult $result) => [
            'name' => $result->athlete->full_name,
            'sides' => $result->testResults->firstWhere('test_definition_id', $test->id)->sides ?? [],
        ])->values()->all();

        return [
            'test' => $test,
            'gender' => $gender,
            'genders' => $byGender->map(fn (Collection $group, string $key) => ['key' => $key, 'count' => $group->count()])->values()->all(),
            'svg' => $this->charts->testColumns($test, $athletes, $set?->bandsArray() ?? []),
            'note' => match (true) {
                $set === null => __('No benchmark for :gender athletes on this test, so these results are not graded and the graph has no grade bands.', ['gender' => mb_strtolower((string) $gender)]),
                $testResults->contains('cohort_fallback', true) => __('Graded against the :cohort benchmark.', ['cohort' => $set->cohort->label()]),
                default => null,
            },
        ];
    }

    /**
     * The athletes in each overall grade, best Total % first, keyed like the chart's bars.
     *
     * @param  Collection<int, AthleteSessionResult>  $results
     * @return Collection<string, array{grade: string, results: Collection<int, AthleteSessionResult>}>
     */
    private function gradeGroups(Collection $results): Collection
    {
        return $results->values()
            ->groupBy(fn (AthleteSessionResult $result) => TestingCharts::gradeKey($result->overall_grade))
            ->map(fn (Collection $group) => [
                'grade' => $group->first()->overall_grade ?? __('Ungraded'),
                'results' => $group->sortBy([
                    fn (AthleteSessionResult $a, AthleteSessionResult $b) => (float) $b->total_percent <=> (float) $a->total_percent,
                    fn (AthleteSessionResult $a, AthleteSessionResult $b) => $a->athlete->full_name <=> $b->athlete->full_name,
                ])->values(),
            ]);
    }
}
