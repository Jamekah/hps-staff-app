<?php

namespace App\Charts;

use App\Enums\TestDirection;
use App\Grading\Engine\OverallGrade;
use App\Models\AthleteSessionResult;
use App\Models\GradeVocabularyTier;
use App\Models\TestDefinition;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Prepares testing data for the SVG charts (ported from the Hub): the athlete Total % trend,
 * the per-test comparison, a session's grade distribution and one test across a session.
 * Reads only what it is given (progression timelines, stored results) plus the grade
 * vocabulary for grade colours; all drawing is SvgCharts'. Used by the pages and the PDF.
 */
class TestingCharts
{
    /** Sessions shown side by side in the per-test comparison (the most recent ones). */
    public const COMPARE_SESSIONS = 4;

    /** Colour for "ungraded" marks — ink-500. */
    public const UNGRADED_COLOUR = '#9B9797';

    /**
     * The sprint_3 scale's own labels have no vocabulary tier: shown with the colour of the
     * tier at the same standing (Acceptable ≈ Average, Pass ≈ Very Good).
     */
    private const QUALITATIVE_ORDINALS = ['Acceptable' => 4, 'Pass' => 6];

    /** @var array<string, string>|null */
    private ?array $colours = null;

    public function __construct(private readonly SvgCharts $svg)
    {
        //
    }

    /**
     * The same charts drawn by another renderer (e.g. SvgCharts::forPdf()).
     */
    public function using(SvgCharts $svg): self
    {
        $charts = new self($svg);
        $charts->colours = $this->colours;

        return $charts;
    }

    /**
     * Grade label → hex colour, from the master grade vocabulary.
     *
     * @return array<string, string>
     */
    public function gradeColours(): array
    {
        if ($this->colours !== null) {
            return $this->colours;
        }

        $tiers = GradeVocabularyTier::query()->ordered()->get(['ordinal', 'label', 'colour']);
        $colours = $tiers->pluck('colour', 'label')->all();
        $byOrdinal = $tiers->pluck('colour', 'ordinal');

        foreach (self::QUALITATIVE_ORDINALS as $label => $ordinal) {
            $colours[$label] ??= $byOrdinal->get($ordinal, self::UNGRADED_COLOUR);
        }

        return $this->colours = $colours;
    }

    public function gradeColour(?string $grade): string
    {
        return $grade === null ? self::UNGRADED_COLOUR : ($this->gradeColours()[$grade] ?? self::UNGRADED_COLOUR);
    }

    /**
     * An athlete's Total % across their sessions in a campaign, points coloured by overall grade.
     *
     * @param  list<array<string, mixed>>  $timeline  App\Testing\Progression::forAthlete()
     * @param  array<int, int>  $numbers  session id → its number in the campaign (1, 2, …)
     */
    public function athleteTrend(array $timeline, array $numbers, string $theme = ChartTheme::LIGHT): string
    {
        $points = array_map(fn (array $entry) => [
            'label' => 'S'.($numbers[$entry['session_id']] ?? '?'),
            'sublabel' => $entry['session']->session_date->format('j M'),
            'value' => $entry['percent'],
            'colour' => $this->gradeColour($entry['overall_grade']),
            'tooltip' => 'S'.($numbers[$entry['session_id']] ?? '?').' · '.$entry['session']->title.' · '
                .($entry['percent'] === null ? 'ungraded' : self::percent($entry['percent']).'% · '.$entry['overall_grade']),
        ], $timeline);

        $grades = collect($timeline)->pluck('overall_grade')->filter()->unique();
        $legend = [];
        foreach (array_reverse(OverallGrade::LABELS) as $grade) {
            if ($grades->contains($grade)) {
                $legend[] = ['label' => $grade, 'colour' => $this->gradeColour($grade)];
            }
        }

        return $this->svg->trend($points, $theme, 'Total % by session', $legend);
    }

    /**
     * Per-test score (as a share of the test's maximum) for the athlete's most recent sessions.
     *
     * @param  Collection<int, TestDefinition>  $battery  in battery order
     * @param  list<array<string, mixed>>  $timeline
     * @param  array<int, int>  $numbers  session id → its number in the campaign
     */
    public function athleteTests(Collection $battery, array $timeline, array $numbers, string $theme = ChartTheme::LIGHT): string
    {
        $entries = array_slice($timeline, -self::COMPARE_SESSIONS);
        $tests = $battery->filter(fn (TestDefinition $test) => collect($entries)->contains(fn (array $entry) => isset($entry['tests'][$test->id])))->values();

        $series = array_map(function (array $entry) use ($tests, $numbers) {
            $name = 'S'.($numbers[$entry['session_id']] ?? '?');
            [$values, $labels, $tooltips] = [[], [], []];

            foreach ($tests as $test) {
                $row = $entry['tests'][$test->id] ?? null;
                $points = $row === null ? null : self::points($row['contribution']);

                $values[] = $row !== null && $row['performed'] && $row['score_max'] > 0 ? round((float) $row['contribution'] / $row['score_max'] * 100, 1) : null;
                $labels[] = match (true) {
                    $row === null => 'not done',
                    $row['performed'] => $points.'/'.$row['score_max'],
                    $row['flag'] === 'no_benchmark' => 'ungraded',
                    default => 'not done',
                };
                $tooltips[] = $name.' · '.$test->name.' · '.end($labels);
            }

            return ['label' => $name, 'values' => $values, 'labels' => $labels, 'tooltips' => $tooltips];
        }, $entries);

        $names = [];
        foreach ($tests as $test) {
            $names[] = $test->name;
        }

        return $this->svg->groupedBars($names, $series, $theme, 'Score by test, recent sessions');
    }

    /**
     * How many athletes fell in each overall grade in one session (best first), plus ungraded.
     *
     * @param  Collection<int, AthleteSessionResult>  $results
     */
    public function sessionDistribution(Collection $results, string $theme = ChartTheme::LIGHT, bool $interactive = false): string
    {
        $bars = $this->distribution($results);

        if ($interactive) {
            // Web hooks: a bar with athletes opens the list of them (see the session page).
            $bars = array_map(fn (array $bar) => $bar['value'] > 0
                ? [...$bar, 'attributes' => [
                    'data-grade' => self::gradeKey($bar['label'] === 'Ungraded' ? null : $bar['label']),
                    'tabindex' => '0',
                    'role' => 'button',
                    'aria-label' => $bar['tooltip'].'. '.__('Show the athletes'),
                ]]
                : $bar, $bars);
        }

        return $this->svg->bars($bars, $theme, 'Athletes by overall grade');
    }

    /**
     * A grade's key for page hooks: "very-good", "ungraded".
     */
    public static function gradeKey(?string $grade): string
    {
        return $grade === null ? 'ungraded' : Str::slug($grade);
    }

    /**
     * One test across a group of athletes graded in the same cohort: a column per athlete (best
     * first, by the test's direction) on the test's own scale, with the cohort's benchmark bands
     * as the coloured background. Bilateral tests get a Left and a Right column per athlete.
     *
     * @param  list<array{name: string, sides: list<array{side: string, result: string|null, grade: string|null}>}>  $athletes
     * @param  list<array{label: string, score: int, lo: string|null, hi: string|null}>  $bands  BenchmarkSet::bandsArray(); [] = no benchmark
     */
    public function testColumns(TestDefinition $test, array $athletes, array $bands, string $theme = ChartTheme::LIGHT): string
    {
        $sides = $test->bilateral ? ['L', 'R'] : ['N'];
        $series = $test->bilateral ? [__('Left'), __('Right')] : [$test->name];
        $higherIsBetter = $test->direction === TestDirection::HigherIsBetter;
        $unit = $test->unit ? ' '.$test->unit : '';
        $groups = [];

        foreach ($athletes as $athlete) {
            $bySide = collect($athlete['sides'])->keyBy('side');
            $values = $labels = $parts = [];

            foreach ($sides as $i => $side) {
                $result = $bySide->get($side)['result'] ?? null;
                $grade = $bySide->get($side)['grade'] ?? null;
                $values[] = $result === null ? null : (float) $result;
                $labels[] = $result === null ? null : self::number((string) $result);
                $parts[] = ($test->bilateral ? $series[$i].': ' : '')
                    .($result === null ? __('not recorded') : self::number((string) $result).$unit.($grade ? ' ('.$grade.')' : ''));
            }

            $recorded = array_values(array_filter($values, fn (?float $value) => $value !== null));
            $groups[] = [
                'label' => $athlete['name'],
                'values' => $values,
                'labels' => $labels,
                'tooltip' => $athlete['name'].': '.implode(' · ', $parts),
                'best' => $recorded === [] ? null : ($higherIsBetter ? max($recorded) : min($recorded)),
            ];
        }

        // Best first; athletes without a result last; ties by name.
        $rank = fn (array $group) => [$group['best'] === null, $higherIsBetter ? -($group['best'] ?? 0) : ($group['best'] ?? 0), $group['label']];
        usort($groups, fn (array $a, array $b) => $rank($a) <=> $rank($b));

        $allValues = [];
        foreach ($groups as $group) {
            foreach ($group['values'] as $value) {
                if ($value !== null) {
                    $allValues[] = $value;
                }
            }
        }

        $legendBands = collect($bands)->sortByDesc('score')->map(fn (array $band) => [
            'label' => $band['label'],
            'lo' => $band['lo'] === null ? null : (float) $band['lo'],
            'hi' => $band['hi'] === null ? null : (float) $band['hi'],
            'colour' => $this->gradeColour($band['label']),
        ])->values()->all();

        return $this->svg->bandedColumns(
            array_map(fn (array $group) => array_diff_key($group, ['best' => true]), $groups),
            $series,
            $legendBands,
            self::valueAxis($bands, $allValues),
            $theme,
            $test->name,
            (string) $test->unit,
        );
    }

    /**
     * The value axis for one test: the benchmark thresholds plus half a band beyond each
     * open-ended end band (so the top and bottom grades show), widened to fit every result,
     * starting at 0 when the bands reach down near it, and rounded to tidy ticks.
     *
     * @param  list<array{lo: string|null, hi: string|null}>  $bands
     * @param  list<float>  $values
     * @return array{min: float, max: float, ticks: list<array{value: float, label: string}>}
     */
    public static function valueAxis(array $bands, array $values): array
    {
        $sorted = collect($bands)->sortBy(fn (array $band) => $band['lo'] === null ? -INF : (float) $band['lo'])->values();
        $bounds = $sorted->flatMap(fn (array $band) => [$band['lo'], $band['hi']])->filter(fn ($bound) => $bound !== null)->map(fn ($bound) => (float) $bound);

        if ($bounds->isEmpty()) {
            [$low, $high] = $values === [] ? [0.0, 10.0] : [min($values), max($values)];

            if ($low > 0 && $low <= ($high - $low)) {
                $low = 0.0;
            }
        } else {
            $width = fn (?array $band): ?float => $band !== null && $band['lo'] !== null && $band['hi'] !== null ? (float) $band['hi'] - (float) $band['lo'] : null;
            $fallback = ($bounds->max() - $bounds->min()) / max(1, $sorted->count() - 2) ?: 1.0;
            $first = $sorted->first();
            $last = $sorted->last();
            $low = $first['lo'] === null ? (float) $first['hi'] - ($width($sorted->get(1)) ?? $fallback) / 2 : (float) $first['lo'];
            $high = $last['hi'] === null ? (float) $last['lo'] + ($width($sorted->get($sorted->count() - 2)) ?? $fallback) / 2 : (float) $last['hi'];

            if ($values !== []) {
                [$low, $high] = [min($low, min($values)), max($high, max($values))];
            }

            // Start at zero when the scale reaches down near it (e.g. 0–50 cm, not -3–50).
            if ($low < 0 && $bounds->min() >= 0 && ($values === [] || min($values) >= 0)) {
                $low = 0.0;
            }
        }

        if ($high - $low < 0.000001) {
            [$low, $high] = [$low - 1, $high + 1];
        }

        $raw = ($high - $low) / 8;
        $magnitude = 10 ** floor(log10($raw));
        $multiple = collect([1, 2, 2.5, 5, 10])->first(fn (float|int $m) => $m * $magnitude >= $raw - 1e-9);
        $step = $multiple * $magnitude;
        $min = floor($low / $step + 1e-9) * $step;
        $max = ceil($high / $step - 1e-9) * $step;
        $decimals = max(0, (int) -floor(log10($step) + 1e-9) + ($multiple == 2.5 ? 1 : 0));
        $ticks = [];

        for ($i = 0; $min + $i * $step <= $max + $step / 2; $i++) {
            $value = round($min + $i * $step, 6);
            $ticks[] = ['value' => $value, 'label' => number_format($value, $decimals, '.', '')];
        }

        return ['min' => round($min, 6), 'max' => round($max, 6), 'ticks' => $ticks];
    }

    /**
     * "35" from "35.000", "1.85" from "1.850".
     */
    public static function number(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    /**
     * @param  Collection<int, AthleteSessionResult>  $results
     * @return list<array{label: string, value: int, colour: string, tooltip: string}>
     */
    public function distribution(Collection $results): array
    {
        $counts = $results->countBy(fn (AthleteSessionResult $result) => $result->overall_grade ?? '');
        $bars = [];

        foreach (array_reverse(OverallGrade::LABELS) as $grade) {
            $count = (int) $counts->get($grade, 0);
            $bars[] = ['label' => $grade, 'value' => $count, 'colour' => $this->gradeColour($grade), 'tooltip' => $grade.': '.trans_choice(':count athlete|:count athletes', $count)];
        }

        if ($counts->has('')) {
            $count = (int) $counts->get('');
            $bars[] = ['label' => 'Ungraded', 'value' => $count, 'colour' => self::UNGRADED_COLOUR, 'tooltip' => 'Ungraded: '.trans_choice(':count athlete|:count athletes', $count)];
        }

        return $bars;
    }

    /**
     * "78.6" from "78.571".
     */
    public static function percent(mixed $percent): string
    {
        return number_format((float) $percent, 1, '.', '');
    }

    /**
     * "5" from "5.0", "5.5" stays.
     */
    public static function points(mixed $points): string
    {
        return rtrim(rtrim(number_format((float) $points, 1, '.', ''), '0'), '.');
    }
}
