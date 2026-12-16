<?php

namespace App\Grading\Hps;

use InvalidArgumentException;

/**
 * Reads the printed benchmark tables out of the HPS schema document (markdown). Used to check
 * the transcribed Open data and to diff the GENERATED 15-18 sets against the printed §9.5
 * tables — never as seed data.
 *
 * Understands the two table shapes the schema uses: "| Grade | Score | Male | Female |" (or a
 * single "Male & Female" / "15-18" column) under a bold test name, and the sprint table
 * "| Test | Grade | Score | Male | Female |" with the distance in the first column.
 */
final class SchemaBenchmarkTables
{
    /** @var array<string, string> printed test name → test key */
    public const NAME_TO_KEY = [
        'Sit & Reach' => 'sit_and_reach',
        'Vertical Reach Jump' => 'vertical_reach_jump',
        'Sit-up 1 Min Rep Max' => 'situp_1min',
        'Push-up 1 Min Rep Max' => 'pushup_1min',
        'T-Test Agility' => 't_test_agility',
        'Pro-Agility' => 'pro_agility',
        '5-0-5 Agility' => 'five_0_five_agility',
        'Bench Barbell Hang-Pull' => 'bench_barbell_hang_pull',
        'Single Leg Jump' => 'single_leg_jump',
        'Standing Broad Jump' => 'standing_broad_jump',
        'Med Ball Overhead Throw' => 'med_ball_overhead_throw',
        'Med Ball Side Throws' => 'med_ball_side_throws',
        'Hand Grip Dynamometer' => 'hand_grip_dynamometer',
        'Yoyo Intermittent Recovery' => 'yoyo_intermittent_recovery',
        '500m Ergo Rower' => 'ergo_rower_500m',
        '5m' => 'sprint_5m',
        '10m' => 'sprint_10m',
        '20m' => 'sprint_20m',
    ];

    /** Column headings that apply to both genders. */
    private const BOTH = ['Male & Female', '15-18'];

    /**
     * The tables between two headings, e.g. ('### 9.2', '### 9.4') for Open, ('### 9.5', '## 10')
     * for 15-18.
     *
     * @return array<string, array<string, array<string, string>>> test key → gender → grade → display
     */
    public static function parse(string $markdown, string $fromHeading, string $toHeading): array
    {
        $lines = preg_split('/\R/u', $markdown) ?: [];
        $inside = false;
        $test = null;
        $header = null;
        $tables = [];

        foreach ($lines as $line) {
            if (str_starts_with($line, $fromHeading)) {
                $inside = true;

                continue;
            }

            if ($inside && str_starts_with($line, $toHeading)) {
                break;
            }

            if (! $inside) {
                continue;
            }

            if (preg_match('/^\*\*(.+?)\*\*/u', $line, $match) === 1) {
                $test = self::NAME_TO_KEY[trim($match[1])] ?? null;
                $header = null;

                continue;
            }

            if (! str_starts_with($line, '|')) {
                $header = $line === '' ? $header : null;

                continue;
            }

            // Strip only the outer pipes: the sprint table's first cell may be empty ("| | Poor |").
            $cells = array_map('trim', explode('|', (string) preg_replace(['/^\s*\|/', '/\|\s*$/'], '', $line)));

            if (preg_match('/^:?-{3,}/', $cells[0]) === 1) {
                continue; // separator row
            }

            if (in_array($cells[0], ['Grade', 'Test'], true)) {
                $header = $cells;

                continue;
            }

            if ($header === null) {
                continue; // a table we do not read (e.g. the derivation record)
            }

            if ($header[0] === 'Test' && $cells[0] !== '') {
                $test = self::NAME_TO_KEY[trim($cells[0], '* ')] ?? null;
            }

            if ($test === null) {
                continue;
            }

            $gradeIndex = array_search('Grade', $header, true);
            $grade = $cells[(int) $gradeIndex];

            foreach ($header as $index => $column) {
                $genders = match (true) {
                    in_array($column, self::BOTH, true) => ['Male', 'Female'],
                    in_array($column, ['Male', 'Female'], true) => [$column],
                    default => [],
                };

                foreach ($genders as $gender) {
                    $tables[$test][$gender][$grade] = $cells[$index] ?? throw new InvalidArgumentException("Missing {$column} cell for {$test} {$grade}.");
                }
            }
        }

        return $tables;
    }
}
