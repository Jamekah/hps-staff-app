<?php

namespace App\Grading\Hps;

/**
 * The HPS default benchmark data (Phase 2, E4), from docs/hps-performance-engine-schema.md.
 *
 *  - OPEN: the §9.2 (standard_7) and §9.3 (sprint_3) Open tables, transcribed exactly as
 *    printed (display ranges, rows in measurement order) with the schema's corrections already
 *    applied. DisplayRanges converts them to cut points. A test checks this transcription
 *    against the committed schema document.
 *  - COEFFICIENTS: the §9.5 derivation record, per test. The 15-18 tables are GENERATED from
 *    these — the printed §9.5 tables are never used as data (hps:benchmark-diff compares them).
 *  - PRECISION_BY_UNIT: one step of each unit's recording precision — where an open band
 *    starts ("> 18.0" on a 0.1 level scale starts at 18.1).
 *  - ROUNDING_BY_UNIT: the derivation's rounding grid. Yo-Yo levels are recorded and derived to
 *    0.1 (Unit E4.1; the schema's §9.5 said 0.5).
 */
final class HpsBenchmarks
{
    /** Where the values come from (kept on every seeded set's note). */
    public const SOURCE = 'docs/hps-performance-engine-schema.md';

    /**
     * Recording precision per unit: "> x" starts at x + one step. Yo-Yo IR levels are recorded
     * to 0.1 (Unit E4.1): Male Excellent > 18.0 starts at 18.1, Female > 16.5 at 16.6.
     *
     * @var array<string, string>
     */
    public const PRECISION_BY_UNIT = [
        'reps' => '1',
        'cm' => '1',
        'kg' => '1',
        'sec' => '0.01',
        'm' => '0.01',
        'min' => '0.01',
        'level' => '0.1',
    ];

    /**
     * Derivation rounding per unit: reps & cm → 1; sec, m & min → 0.01; kg → 1 (confirmed: hand
     * grip rounds to the nearest kg); Yo-Yo level → 0.1 (Unit E4.1, was 0.5 in §9.5).
     *
     * @var array<string, string>
     */
    public const ROUNDING_BY_UNIT = [
        'reps' => '1',
        'cm' => '1',
        'kg' => '1',
        'sec' => '0.01',
        'm' => '0.01',
        'min' => '0.01',
        'level' => '0.1',
    ];

    /**
     * 15-18 = Open × coefficient (schema §9.5). Direction comes from each test, so the Ergo
     * Rower (lower is better) is ×1.15 — MORE time allowed — despite the reduce-15% category.
     *
     * @var array<string, array{category: string, coefficient: string}>
     */
    public const COEFFICIENTS = [
        'sit_and_reach' => ['category' => 'Flexibility', 'coefficient' => '1.00'],
        'vertical_reach_jump' => ['category' => 'Power', 'coefficient' => '0.80'],
        'single_leg_jump' => ['category' => 'Power', 'coefficient' => '0.80'],
        'standing_broad_jump' => ['category' => 'Power', 'coefficient' => '0.80'],
        'med_ball_overhead_throw' => ['category' => 'Power', 'coefficient' => '0.80'],
        'med_ball_side_throws' => ['category' => 'Power', 'coefficient' => '0.80'],
        'situp_1min' => ['category' => 'Strength', 'coefficient' => '0.80'],
        'pushup_1min' => ['category' => 'Strength', 'coefficient' => '0.80'],
        'bench_barbell_hang_pull' => ['category' => 'Strength', 'coefficient' => '0.80'],
        'hand_grip_dynamometer' => ['category' => 'Strength', 'coefficient' => '0.80'],
        't_test_agility' => ['category' => 'Agility', 'coefficient' => '1.115'],
        'pro_agility' => ['category' => 'Agility', 'coefficient' => '1.115'],
        'five_0_five_agility' => ['category' => 'Agility', 'coefficient' => '1.115'],
        'sprint_5m' => ['category' => 'Speed', 'coefficient' => '1.085'],
        'sprint_10m' => ['category' => 'Speed', 'coefficient' => '1.085'],
        'sprint_20m' => ['category' => 'Speed', 'coefficient' => '1.085'],
        'yoyo_intermittent_recovery' => ['category' => 'Endurance (level)', 'coefficient' => '0.85'],
        'ergo_rower_500m' => ['category' => 'Endurance (time)', 'coefficient' => '1.15'],
    ];

    /**
     * Open benchmarks as printed: test key → gender → grade label → display range.
     *
     * @var array<string, array<string, array<string, string>>>
     */
    public const OPEN = [
        // §9.2 — standard_7, higher is better (rows Very Poor → Excellent).
        'sit_and_reach' => [
            'Male' => ['Very Poor' => '< 1', 'Poor' => '1–7', 'Below Average' => '8–15', 'Average' => '16–20', 'Good' => '21–31', 'Very Good' => '32–41', 'Excellent' => '> 41'],
            'Female' => ['Very Poor' => '< 1', 'Poor' => '1–6', 'Below Average' => '7–15', 'Average' => '16–25', 'Good' => '26–35', 'Very Good' => '36–44', 'Excellent' => '> 44'],
        ],
        'vertical_reach_jump' => [
            'Male' => ['Very Poor' => '< 21', 'Poor' => '21–30', 'Below Average' => '31–40', 'Average' => '41–50', 'Good' => '51–60', 'Very Good' => '61–70', 'Excellent' => '> 70'],
            'Female' => ['Very Poor' => '< 11', 'Poor' => '11–20', 'Below Average' => '21–30', 'Average' => '31–40', 'Good' => '41–50', 'Very Good' => '51–60', 'Excellent' => '> 60'],
        ],
        'situp_1min' => [
            'Male' => ['Very Poor' => '< 10', 'Poor' => '10–20', 'Below Average' => '21–30', 'Average' => '31–40', 'Good' => '41–45', 'Very Good' => '46–50', 'Excellent' => '> 50'],
            'Female' => ['Very Poor' => '< 13', 'Poor' => '13–20', 'Below Average' => '21–24', 'Average' => '25–28', 'Good' => '29–32', 'Very Good' => '33–39', 'Excellent' => '> 39'],
        ],
        'pushup_1min' => [
            'Male' => ['Very Poor' => '< 10', 'Poor' => '10–14', 'Below Average' => '15–20', 'Average' => '21–34', 'Good' => '35–44', 'Very Good' => '45–54', 'Excellent' => '> 54'],
            'Female' => ['Very Poor' => '< 5', 'Poor' => '5–9', 'Below Average' => '10–14', 'Average' => '15–22', 'Good' => '23–33', 'Very Good' => '34–48', 'Excellent' => '> 48'],
        ],
        // §9.2 — standard_7, lower is better (rows Excellent → Very Poor).
        't_test_agility' => [
            'Male' => ['Excellent' => '≤ 9.0', 'Very Good' => '9.01–9.5', 'Good' => '9.51–10.0', 'Average' => '10.01–10.5', 'Below Average' => '10.51–11.0', 'Poor' => '11.01–11.5', 'Very Poor' => '> 11.5'],
            'Female' => ['Excellent' => '≤ 10.0', 'Very Good' => '10.01–10.5', 'Good' => '10.51–11.0', 'Average' => '11.01–11.5', 'Below Average' => '11.51–12.0', 'Poor' => '12.01–12.5', 'Very Poor' => '> 12.5'],
        ],
        // Correction: the 6-point band is "Very Good" (the source said "Good").
        'pro_agility' => [
            'Male' => ['Excellent' => '< 4.0', 'Very Good' => '4.0–4.49', 'Good' => '4.5–4.99', 'Average' => '5.0–5.5', 'Below Average' => '5.51–6.0', 'Poor' => '6.01–6.5', 'Very Poor' => '> 6.5'],
            'Female' => ['Excellent' => '< 4.5', 'Very Good' => '4.5–4.99', 'Good' => '5.0–5.49', 'Average' => '5.5–6.0', 'Below Average' => '6.01–6.5', 'Poor' => '6.51–7.0', 'Very Poor' => '> 7.0'],
        ],
        // Correction: female Very Poor is > 4.5.
        'five_0_five_agility' => [
            'Male' => ['Excellent' => '≤ 2.4', 'Very Good' => '2.41–2.6', 'Good' => '2.61–2.8', 'Average' => '2.81–3.0', 'Below Average' => '3.01–3.4', 'Poor' => '3.41–3.8', 'Very Poor' => '> 3.8'],
            'Female' => ['Excellent' => '≤ 2.6', 'Very Good' => '2.61–2.8', 'Good' => '2.81–3.0', 'Average' => '3.01–3.5', 'Below Average' => '3.51–4.0', 'Poor' => '4.01–4.5', 'Very Poor' => '> 4.5'],
        ],
        // Same for both genders.
        'bench_barbell_hang_pull' => [
            'Male' => ['Very Poor' => '< 10', 'Poor' => '10–15', 'Below Average' => '16–21', 'Average' => '22–27', 'Good' => '28–33', 'Very Good' => '34–44', 'Excellent' => '> 44'],
            'Female' => ['Very Poor' => '< 10', 'Poor' => '10–15', 'Below Average' => '16–21', 'Average' => '22–27', 'Good' => '28–33', 'Very Good' => '34–44', 'Excellent' => '> 44'],
        ],
        'single_leg_jump' => [
            'Male' => ['Very Poor' => '< 1.10', 'Poor' => '1.10–1.40', 'Below Average' => '1.41–1.70', 'Average' => '1.71–2.00', 'Good' => '2.01–2.30', 'Very Good' => '2.31–2.60', 'Excellent' => '> 2.60'],
            'Female' => ['Very Poor' => '< 0.90', 'Poor' => '0.90–1.20', 'Below Average' => '1.21–1.50', 'Average' => '1.51–1.80', 'Good' => '1.81–2.10', 'Very Good' => '2.11–2.40', 'Excellent' => '> 2.40'],
        ],
        'standing_broad_jump' => [
            'Male' => ['Very Poor' => '< 1.91', 'Poor' => '1.91–2.10', 'Below Average' => '2.11–2.20', 'Average' => '2.21–2.30', 'Good' => '2.31–2.40', 'Very Good' => '2.41–2.50', 'Excellent' => '> 2.50'],
            'Female' => ['Very Poor' => '< 1.41', 'Poor' => '1.41–1.60', 'Below Average' => '1.61–1.70', 'Average' => '1.71–1.80', 'Good' => '1.81–1.90', 'Very Good' => '1.91–2.00', 'Excellent' => '> 2.00'],
        ],
        'med_ball_overhead_throw' => [
            'Male' => ['Very Poor' => '< 2.5', 'Poor' => '2.5–4.0', 'Below Average' => '4.01–5.5', 'Average' => '5.51–7.0', 'Good' => '7.01–8.5', 'Very Good' => '8.51–10.0', 'Excellent' => '> 10.0'],
            'Female' => ['Very Poor' => '< 1.5', 'Poor' => '1.5–3.0', 'Below Average' => '3.01–4.5', 'Average' => '4.51–5.0', 'Good' => '5.01–7.5', 'Very Good' => '7.51–9.0', 'Excellent' => '> 9.0'],
        ],
        'med_ball_side_throws' => [
            'Male' => ['Very Poor' => '< 3.5', 'Poor' => '3.5–5.0', 'Below Average' => '5.01–6.5', 'Average' => '6.51–8.0', 'Good' => '8.01–9.5', 'Very Good' => '9.51–11.0', 'Excellent' => '> 11.0'],
            'Female' => ['Very Poor' => '< 2.5', 'Poor' => '2.5–4.0', 'Below Average' => '4.01–5.5', 'Average' => '5.51–6.0', 'Good' => '6.01–8.5', 'Very Good' => '8.51–10.0', 'Excellent' => '> 10.0'],
        ],
        'hand_grip_dynamometer' => [
            'Male' => ['Very Poor' => '< 20', 'Poor' => '20–23', 'Below Average' => '24–27', 'Average' => '28–31', 'Good' => '32–35', 'Very Good' => '36–44', 'Excellent' => '> 44'],
            'Female' => ['Very Poor' => '< 10', 'Poor' => '10–12', 'Below Average' => '13–15', 'Average' => '16–19', 'Good' => '20–23', 'Very Good' => '24–28', 'Excellent' => '> 28'],
        ],
        'yoyo_intermittent_recovery' => [
            'Male' => ['Very Poor' => '< 10.5', 'Poor' => '10.5–12.5', 'Below Average' => '12.51–13.5', 'Average' => '13.51–15.0', 'Good' => '15.01–16.5', 'Very Good' => '16.51–18.0', 'Excellent' => '> 18.0'],
            'Female' => ['Very Poor' => '< 9.0', 'Poor' => '9.0–10.5', 'Below Average' => '10.51–12.0', 'Average' => '12.01–13.5', 'Good' => '13.51–15.0', 'Very Good' => '15.01–16.5', 'Excellent' => '> 16.5'],
        ],
        // Correction: rebuilt as contiguous bands (minutes as decimals: 1.5 = 1 min 30 s).
        'ergo_rower_500m' => [
            'Male' => ['Excellent' => '< 1.2', 'Very Good' => '1.2–1.29', 'Good' => '1.3–1.39', 'Average' => '1.4–1.79', 'Below Average' => '1.8–1.99', 'Poor' => '2.0–2.19', 'Very Poor' => '> 2.19'],
            'Female' => ['Excellent' => '< 1.4', 'Very Good' => '1.4–1.49', 'Good' => '1.5–1.99', 'Average' => '2.0–2.09', 'Below Average' => '2.1–2.19', 'Poor' => '2.2–2.29', 'Very Poor' => '> 2.29'],
        ],
        // §9.3 — sprint_3, lower is better (rows Pass → Poor).
        'sprint_5m' => [
            'Male' => ['Pass' => '≤ 1.0', 'Acceptable' => '1.01–1.5', 'Poor' => '> 1.5'],
            'Female' => ['Pass' => '≤ 1.3', 'Acceptable' => '1.31–1.8', 'Poor' => '> 1.8'],
        ],
        'sprint_10m' => [
            'Male' => ['Pass' => '≤ 1.5', 'Acceptable' => '1.51–2.0', 'Poor' => '> 2.0'],
            'Female' => ['Pass' => '≤ 1.8', 'Acceptable' => '1.81–2.3', 'Poor' => '> 2.3'],
        ],
        'sprint_20m' => [
            'Male' => ['Pass' => '≤ 3.0', 'Acceptable' => '3.01–3.5', 'Poor' => '> 3.5'],
            'Female' => ['Pass' => '≤ 3.5', 'Acceptable' => '3.51–4.0', 'Poor' => '> 4.0'],
        ],
    ];
}
