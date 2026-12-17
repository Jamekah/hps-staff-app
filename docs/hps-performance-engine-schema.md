# HPS Performance Testing & Analysis Engine — Technical Schema

**A configurable framework for standardised athlete fitness testing, grading, and longitudinal performance analysis.**

| | |
|---|---|
| **Document type** | Technical specification / data schema (analytical core + longitudinal) |
| **Version** | 1.0 |
| **Date** | 21 October 2026 |
| **Author** | Jason Kahona (Jamekah) — High Performance Sports PNG |
| **Origin** | Derived from the HPS "Touch Footy PNG" testing methodology and its Google Apps Script reference implementation |
| **Scope note** | This document specifies the **methodology and calculation engine** in a stack-agnostic way. It intentionally excludes the platform layer (multi-tenancy, authentication, roles, API endpoints, UI flows). Those sit on top of this core and consume it. |

---

## 0. Purpose

This schema defines a **configurable testing engine**: a deterministic pipeline that converts raw field-test measurements into normalised grades, scores, an overall performance rating, and progression analytics across repeated testing sessions.

The engine is **not** fixed to any one sport or test battery. Tests, result rules, grading scales, and normative benchmarks are all **configuration data**, not hard-coded logic. The 19-test "HPS default battery" documented in [Section 9](#9-default-hps-configuration-seed-data) is the reference seed configuration — a validated starting point, not a limit. Organisations can add tests, adjust benchmarks, and define new cohorts without touching engine logic.

---

## 1. Design principles

1. **Everything configurable is data.** The engine reads definitions; it does not embed them. Adding a test or changing a threshold is a data operation.
2. **Deterministic and reproducible.** Identical inputs and configuration always produce identical outputs. No hidden state.
3. **Separation of three layers:**
   - **Measurement** — raw trials captured in the field.
   - **Normalisation** — raw → single result → grade + score, via benchmarks.
   - **Aggregation** — scores → overall performance and progression.
4. **Cohort-aware.** Benchmarks resolve against an athlete's cohort (gender + age group), so the same raw value can grade differently for different populations.
5. **Longitudinal by default.** Every result is anchored to a dated session and a stable athlete identity, so progression is a first-class output, not an afterthought.

---

## 2. Glossary

| Term | Definition |
|---|---|
| **Test** | A single measurable assessment (e.g. Sit & Reach). Defined by its unit, trial structure, result rule, and bilaterality. |
| **Trial** | One raw measurement attempt for a test. A test may require 1, 3, or a special two-value capture. |
| **Result** | The single value derived from an athlete's trials for one test, via the test's **result rule**. |
| **Benchmark set** | The ordered **grade bands** for one test, scoped to a cohort. Maps a result to a grade + score. |
| **Grade** | The qualitative classification of a result (e.g. *Good*), drawn from a **grading scale**. |
| **Score** | The numeric points a result contributes toward aggregation (e.g. 1–7, or 1–3 for sprints). |
| **Grading scale** | An ordered set of grade bands sharing a vocabulary and a maximum score (`scoreMax`). |
| **Cohort** | The population key a benchmark is scoped to. Here: `{ gender, ageGroup }`. |
| **Bilateral test** | A test measured separately for Left and Right sides (e.g. grip strength). |
| **Session** | A dated testing event; the container for a batch of results. |
| **Total Performance %** | An athlete's acquired score as a percentage of the maximum possible for the tests they performed in a session. |
| **Progression** | The change in Total Performance % (and per-test scores) between an athlete's consecutive sessions. |

---

## 3. The methodology pipeline

```mermaid
flowchart TD
    A[Raw trials per athlete per test] --> B[Apply RESULT RULE<br/>trials → single result]
    B --> C[Resolve COHORT<br/>gender + age group]
    C --> D[Look up BENCHMARK SET<br/>for test + cohort]
    D --> E[Match result to GRADE BAND<br/>→ grade + score]
    E --> F{Bilateral?}
    F -- Yes --> G[Grade L and R separately<br/>contribution = average of L,R scores]
    F -- No --> H[Single contribution = score]
    G --> I[AGGREGATE per athlete<br/>acquired = Σ contributions<br/>maximum = Σ scoreMax of tests performed]
    H --> I
    I --> J[Total Performance % = acquired / maximum × 100]
    J --> K[Map % to OVERALL GRADE band]
    K --> L[Compare to prior session<br/>→ progression / regression]
```

**Plain-language walkthrough:**

1. An athlete performs a test and records their trials.
2. The test's **result rule** collapses those trials into one result (best, fastest, single value, or jump-minus-reach).
3. The athlete's **cohort** (gender + age group) selects which **benchmark set** applies.
4. The result is matched to a **grade band**, producing a grade and a score.
5. For bilateral tests, Left and Right are graded independently, and the test's score contribution is the **average** of the two.
6. Scores are summed (`acquired`) over all tests performed and divided by the sum of those tests' maximum scores (`maximum`) to give **Total Performance %**.
7. The percentage maps to an **overall grade**.
8. The session's totals are compared against the athlete's previous session to measure **progression**.

---

## 4. Configurable entities (the schema)

Types are expressed in TypeScript-style notation for precision and stack-neutrality. They describe *shape and meaning*, not storage.

### 4.1 Test Definition

```ts
interface TestDefinition {
  id:            string;        // stable unique key, e.g. "sit_and_reach"
  name:          string;        // display name, e.g. "Sit & Reach"
  unit:          string;        // "cm" | "sec" | "reps" | "m" | "kg" | "level" | "min" | …
  trials:        TrialConfig;   // how many raw inputs and of what kind
  resultRule:    ResultRuleId;  // how trials collapse to one result
  direction:     "higherIsBetter" | "lowerIsBetter";
  bilateral:     boolean;       // true → capture & grade Left + Right separately
  gradingScale:  string;        // id of the GradingScale this test uses
  active:        boolean;       // soft enable/disable without deletion
  category?:     string;        // optional grouping, e.g. "Power", "Agility", "Endurance"
  notes?:        string;        // optional guidance for testing officers
}

type TrialConfig =
  | { kind: "single" }                       // one measurement
  | { kind: "repeated"; count: number }      // N measurements (default battery uses 3)
  | { kind: "composite"; fields: string[] }; // named fields, e.g. ["reach", "jump"]
```

**Notes**

- `direction` makes the "lower is better" nature of times explicit, rather than implying it from the result rule. The engine uses it for sorting, charting, and band matching.
- `trials.kind = "composite"` covers the Vertical Reach Jump case (capture *reach* and *jump*, result = `jump − reach`).
- Removing a test should be a soft disable (`active: false`), never a hard delete, to preserve historical results.

### 4.2 Result Rules

A **result rule** reduces an athlete's trials to a single comparable result. The rule set is an extensible enum; the default engine ships with these:

| `ResultRuleId` | Behaviour | Typical use |
|---|---|---|
| `max` | Largest of the valid trials | Jumps, throws (higher = better) |
| `min` | Smallest of the valid trials | Sprints, agility times (lower = better) |
| `single` | The sole trial value (count-based) | Rep-max, levels, single-effort tests |
| `jumpReach` | `jump − reach` (composite) | Vertical Reach Jump |

```ts
type ResultRuleId = "max" | "min" | "single" | "jumpReach" | string; // extensible
```

**Rules for new result rules:** any added rule must be a pure function of the trial inputs (deterministic, side-effect free) and must define its behaviour when some trials are missing (see [Section 8](#8-validation--edge-cases)).

### 4.3 Grading Scales and the Master Vocabulary

Grades are configurable. To keep colours, ordering, and comparisons globally consistent, every scale draws its labels from a single **Master Grade Vocabulary** — a 7-tier ordinal reference. Individual scales are **named subsets** of it.

#### 4.3.1 Master Grade Vocabulary

| Ordinal | Label | Default colour |
|---:|---|---|
| 1 | Very Poor | `#922b21` |
| 2 | Poor | `#e74c3c` |
| 3 | Below Average | `#e67e22` |
| 4 | Average | `#f39c12` |
| 5 | Good | `#58d68d` |
| 6 | Very Good | `#27ae60` |
| 7 | Excellent | `#1a7a4a` |

> **Design decision — one shared vocabulary.** The source carried two *different* published labels for the same positional tier: the per-test normative tables used **"Above Average"** at score 5, while the HPS Testing Guide's overall grade used **"Good"**. This schema **relabels** the per-test score-5 band from "Above Average" to "Good" so the per-test and overall scales speak the same language. **Only the label changes — every range and score stays identical.** The master vocabulary is therefore **7 tiers**, and the per-test `standard_7` scale uses all of them. The overall scale uses 6 of the 7; the single label it omits is **"Very Poor"**, which an overall grade never reaches because it is an average across many tests.

The sprint **Pass/Acceptable/Poor** set is *not* part of this ordinal (it is pass-fail in character). It is defined as a separate qualitative scale (see below).

#### 4.3.2 Grading Scale schema

```ts
interface GradingScale {
  id:        string;       // e.g. "standard_7", "overall_6", "sprint_3"
  name:      string;
  scoreMax:  number;       // maximum score a band in this scale can award
  bands:     GradeBand[];  // ordered best → worst (or defined by score), each referencing a master label or a custom label
}

interface GradeBand {
  label:  string;   // display grade, ideally a Master Vocabulary label
  score:  number;   // points awarded (1..scoreMax)
  // The measurement thresholds live in the Benchmark Set (cohort-specific),
  // NOT here — a scale defines the vocabulary & scoring, benchmarks define the cut points.
}
```

> **Key separation:** a **grading scale** defines *the vocabulary and the points* (what labels exist, what each is worth). A **benchmark set** ([4.4](#44-benchmark-sets-normative-bands)) defines *the cut points* (what result earns which label) for a specific test and cohort. This split is what makes the system configurable: the same scale is reused across many tests, each with its own cohort-specific thresholds.

#### 4.3.3 Default scales

| Scale `id` | `scoreMax` | Bands (label → score) |
|---|---:|---|
| `standard_7` | 7 | Very Poor→1, Poor→2, Below Average→3, Average→4, Good→5, Very Good→6, Excellent→7 *(the full master vocabulary)* |
| `sprint_3` | 3 | Poor→1, Acceptable→2, Pass→3 |
| `overall_6` | — | Poor, Below Average, Average, Good, Very Good, Excellent *(applied to Total %, not raw results — see [Section 6](#6-aggregation--overall-performance))* |

The `standard_7` scale is the default for any new test unless another scale is specified.

### 4.4 Benchmark Sets (normative bands)

A **benchmark set** maps results to grade bands for **one test, scoped to one cohort**. It holds the researched cut points.

```ts
interface BenchmarkSet {
  testId:   string;         // FK → TestDefinition.id
  cohort:   Cohort;         // the population this applies to
  scaleId:  string;         // FK → GradingScale.id (must match the test's scale)
  bands:    BenchmarkBand[]; // ordered; see boundary convention below
}

interface BenchmarkBand {
  label:  string;   // must exist in the referenced scale
  score:  number;   // must match the scale's score for that label
  lo:     number | null;  // inclusive lower bound on the measurement axis (null = -∞)
  hi:     number | null;  // exclusive upper bound on the measurement axis (null = +∞)
}

interface Cohort {
  gender:    "Male" | "Female" | string;  // extensible
  ageGroup:  string;                        // defined groups: "Open" and "15-18" (see §9.5); extensible
}
```

#### 4.4.1 Boundary convention (canonical)

The original implementation mixed `<` and `<=` across tests, which left ambiguity at exact boundary values. This schema **normalises** all bands to a single rule:

> **A result falls in a band when `lo ≤ result < hi`.** Lower bound inclusive, upper bound exclusive. The lowest band has `lo = null` (−∞); the highest has `hi = null` (+∞).

This is applied uniformly regardless of `direction`; the direction only affects which end of the scale is "best." The cut-point *values* from the source tables are preserved exactly — only the inclusivity is made consistent. Where this changes behaviour, it changes it **only for a value landing exactly on a boundary**, which is now resolved deterministically.

#### 4.4.2 Cohort resolution and fallback

When grading, the engine resolves the benchmark set by `(testId, gender, ageGroup)`. Because the seed battery was researched at a single (open-age) level, a **fallback order** is defined so partially-configured orgs still grade:

1. Exact match `(testId, gender, ageGroup)`.
2. Fall back to `(testId, gender, "Open")`.
3. If still unresolved → the result is recorded but **ungraded** (grade = `null`, score = `0`, flagged for the officer). The engine never guesses a band.

Organisations extend coverage simply by adding benchmark sets for new age groups; no engine change is required.

**Defined age groups (HPS default):** `"Open"` and `"15-18"`. Age-group assignment is by **competition division / selection**, not purely by date of birth — an 18-year-old performing at senior level may be placed in `"Open"` (see [§7.2](#72-age-group-over-time)). Athletes **under 15 are out of scope** for the seed configuration; the UI should restrict age-group selection to the two defined groups, and any under-15 tested anyway should be placed in `"15-18"` and flagged as out-of-scope rather than treated as calibrated.

#### 4.4.3 Derived benchmark sets

When a cohort lacks its own researched normative data, its benchmark set can be **derived from a parent cohort** by applying a per-category scaling factor to each cut point. This is how the **15-18** set is produced from **Open** ([§9.5](#95-benchmark-tables--15-18-age-group-derived)). Derivation is a build-time transform that **materialises into a concrete `BenchmarkSet`** — the engine still reads plain bands and gains no new runtime logic.

```ts
interface BenchmarkDerivation {
  childCohort:   Cohort;                 // e.g. { gender: "*", ageGroup: "15-18" }
  parentCohort:  Cohort;                 // e.g. { gender: "*", ageGroup: "Open" }
  factors:       { category: string; coefficient: number }[]; // one per test category
  rounding:      { unit: string; step: number }[];            // per-unit rounding granularity
  // Direction is NOT stored here — it is read from each TestDefinition.direction.
}
```

**The derivation rule (direction-driven, not category-driven):** both higher- and lower-is-better tests use the *same* arithmetic — `newCutPoint = cutPoint × coefficient`. Only which side of 1.0 the coefficient sits on differs, and that is dictated by the test's `direction`:

- **Higher-is-better** test → a coefficient `< 1` lowers the target (makes the grade easier).
- **Lower-is-better** test (all times) → a coefficient `> 1` raises the time allowed (makes the grade easier).

This direction-driven rule is the safeguard against the 500m Ergo Rower error (see [§9.5](#95-benchmark-tables--15-18-age-group-derived)): because the rower is `lowerIsBetter`, its "make it easier" coefficient is **> 1** (add time), even though it sits in the otherwise reduce-by-15% Endurance category.

**Mechanics:**

1. Transform the **shared cut points** (the single number each pair of adjacent bands meets at), then rebuild contiguous bands around them — never transform the ranges independently, which risks gaps or overlaps.
2. **Round per unit** after scaling; if a transformed cut point collides with its neighbour, nudge it one rounding step to preserve strict ordering.
3. Store the result as an ordinary `BenchmarkSet` under the canonical `lo ≤ x < hi` convention.

For the configurable service this is a reusable capability: any organisation can derive a youth (or masters) set from *their own* adult norms with the same transform.

---

## 5. The grading engine

The engine is a deterministic sequence of pure steps.

### 5.1 Step 1 — Compute the result

```
function computeResult(test, trials):
    valid = trials where value is a finite number
    switch test.resultRule:
        case "max":       return valid.length ? max(valid) : UNSET
        case "min":       return valid.length ? min(valid) : UNSET
        case "single":    return valid.length ? valid[0]   : UNSET
        case "jumpReach": return (reach set AND jump set) ? (jump - reach) : UNSET
    UNSET → result is absent; the test contributes nothing and is skipped in aggregation.
```

### 5.2 Step 2 — Grade the result

```
function grade(test, cohort, result):
    if result is UNSET: return { grade: null, score: 0 }
    benchmarks = resolveBenchmarkSet(test.id, cohort)   // with fallback (4.4.2)
    if benchmarks is null: return { grade: null, score: 0, flag: "no_benchmark" }
    for band in benchmarks.bands:
        if (band.lo is null OR result >= band.lo) AND (band.hi is null OR result < band.hi):
            return { grade: band.label, score: band.score }
    return { grade: null, score: 0, flag: "out_of_range" }   // should not occur if bands are exhaustive
```

### 5.3 Step 3 — Bilateral handling

For a bilateral test, Steps 1–2 run **independently** for Left and Right. Both graded sides are retained for display. The test's **score contribution** to the athlete's total is:

```
contribution = average(scoreLeft, scoreRight)   // over the sides actually recorded
```

For a non-bilateral test, `contribution = score`.

> This mirrors the reference implementation: both sides are visible in results, but a bilateral test contributes a single averaged score so it is not double-weighted against single-value tests.

---

## 6. Aggregation & overall performance

### 6.1 Per-session totals

Computed over the tests an athlete **actually performed** in the session (not the whole catalogue):

```
acquired = Σ contribution(test)           for each performed test
maximum  = Σ test.gradingScale.scoreMax   for each performed test
totalPercent = (maximum > 0) ? (acquired / maximum × 100) : 0
```

> **Important semantic:** `maximum` is a **dynamic denominator**. Total Performance % is always relative to the tests taken that session. Two athletes are only directly comparable on Total % if they performed the same set of tests. (A fixed-battery comparison mode can be layered on top but is not part of the core rule.)

Note that sprint tests carry `scoreMax = 3`, so each contributes up to 3 points to both `acquired` and `maximum`; all other default tests carry `scoreMax = 7`.

### 6.2 Overall Performance Grade

`totalPercent` maps to the `overall_6` scale. Bands (normalised to the canonical convention, with the Poor floor standardised to **< 26**):

| Overall grade | Total % band |
|---|---|
| Excellent | `> 90` |
| Very Good | `74 ≤ % ≤ 90` |
| Good | `58 ≤ % < 74` |
| Average | `42 ≤ % < 58` |
| Below Average | `26 ≤ % < 42` |
| Poor | `< 26` |

> **Correction applied:** the published HPS guide shows the Poor band as `< 25`, while the reference code used `< 26`, leaving a 25–26 gap in the guide. This schema standardises on **`< 26`** so the bands are contiguous and gap-free. `Excellent` remains strictly `> 90` (a value of exactly 90 grades as *Very Good*).

---

## 7. Longitudinal model & progression

### 7.1 Identity and sessions

Progression requires stable identity across time. The schema specifies:

```ts
interface Athlete {
  id:        string;   // STABLE primary identity — never the name
  firstName: string;
  lastName:  string;
  gender:    string;
  dob?:      string;   // enables automatic age-group assignment per session date
}

interface Session {
  id:        string;
  title:     string;         // e.g. "Touch Footy PNG — Pre-Season"
  date:      string;         // ISO date; the anchor for ordering and age-group calc
  ageGroupResolver?: "fromDob" | "manual";
}

interface AthleteSessionResult {
  sessionId:    string;
  athleteId:    string;      // FK → Athlete.id
  cohort:       Cohort;      // resolved for THIS session (age can change over time)
  tests:        TestResult[];
  acquired:     number;
  maximum:      number;
  totalPercent: number;
  overallGrade: string;
}

interface TestResult {
  testId:   string;
  sides:    SideResult[];    // one entry (side "N") for non-bilateral; two (R, L) for bilateral
  result:   number | null;   // the computed result (for bilateral, per side)
  grade:    string | null;
  score:    number;          // per-side score; test contribution handled at aggregation
}
```

> **Why a stable `Athlete.id` (correction to the original approach).** The reference app matches athletes **by name** when merging and updating records. For single-session entry that is acceptable, but for longitudinal tracking it is fragile: a typo, a duplicated name, or a name change silently breaks an athlete's history. The schema therefore mandates a stable ID as the identity key, with name as a display attribute only. Name may still be used as a *convenience lookup* during data entry, but never as the persistent key.

### 7.2 Age-group over time

Because `ageGroup` is part of the cohort and an athlete ages between sessions, the cohort is **resolved per session**. Date of birth gives a default suggestion against the session `date`, but assignment is ultimately by **competition division / selection, not age alone**: an 18-year-old competing at senior level may be graded against `"Open"` rather than `"15-18"`. An athlete may therefore legitimately be graded against `"15-18"` norms in one session and `"Open"` in a later one. Each `AthleteSessionResult` stores the cohort it was graded under, so historical grades remain reproducible even after the athlete changes groups.

### 7.3 Progression metrics

For an athlete's session *N* compared to their immediately preceding session *N−1*:

```ts
interface ProgressionComparison {
  athleteId:        string;
  fromSessionId:    string | null;   // null when no prior session exists
  toSessionId:      string;
  overallDelta:     number | null;   // totalPercent(N) − totalPercent(N−1); null if no prior
  direction:        "progression" | "regression" | "unchanged" | "not_available";
  perTest: {
    testId:     string;
    scoreDelta: number | null;       // contribution(N) − contribution(N−1)
    resultDelta: number | null;      // raw result change (sign interpreted via test.direction)
    status:     "progression" | "regression" | "unchanged" | "not_available";
  }[];
}
```

**Rules:**

- `overallDelta > 0` → **progression**; `< 0` → **regression**; `== 0` → **unchanged**.
- When no prior session (or no prior record of that test) exists → **`not_available`** (matching the "Not Available" convention in the original guide).
- `perTest.resultDelta` sign is interpreted through `test.direction`: for a `lowerIsBetter` test, a *decrease* in raw result (e.g. a faster sprint time) is **progression** even though the number went down. The engine must normalise this so "progression" always means "improvement," never "the number increased."

### 7.4 "Ideal athlete" profile (from the methodology)

The original methodology defines an ideal athlete as one who: (a) scores **above average on each test**, (b) holds an overall grade between **Good and Excellent**, and (c) shows **constant progression** across sessions. The engine can expose these as derived flags per athlete, evaluated against the definitions above.

---

## 8. Validation & edge cases

| Case | Rule |
|---|---|
| **Missing trials (partial)** | Result rules operate on valid trials only. `max`/`min`/`single` use whatever valid values exist; `jumpReach` requires **both** reach and jump, else UNSET. |
| **No trials at all** | Result = UNSET → test contributes nothing; it is excluded from both `acquired` and `maximum`. |
| **Non-numeric / blank input** | Discarded before rule evaluation. Never coerced to 0 (a 0 is a real measurement; blank is absence). |
| **Athlete with zero data across all tests** | Flagged at save; by policy such an athlete is excluded from the saved set (configurable). |
| **Boundary value** | Resolved by the canonical convention `lo ≤ result < hi` ([4.4.1](#441-boundary-convention-canonical)). |
| **No benchmark for cohort** | Fallback order applied ([4.4.2](#442-cohort-resolution-and-fallback)); if unresolved, result recorded **ungraded**, never guessed. |
| **Bilateral with one side only** | The recorded side is graded; contribution = that side's score (average over sides present). |
| **Scale/benchmark mismatch** | A benchmark band's `label`/`score` must exist in the referenced scale; validated at configuration time, not grading time. |
| **Comparing across different test sets** | Total % is only directly comparable when the performed test set matches; the engine should surface this caveat rather than imply false comparability. |

---

## 9. Default HPS configuration (seed data)

This is the validated reference configuration — the 19-test battery with researched benchmarks. The primary benchmarks ([§9.2](#92-benchmark-tables--standard_7-tests-open-age-group)–[§9.3](#93-benchmark-tables--sprint_3-tests-open-age-group)) are scoped to age group **`Open`** (the level at which they were researched); a **derived `15-18` set** is given in [§9.5](#95-benchmark-tables--15-18-age-group-derived). Organisations add further age groups as additional benchmark sets. Source corrections are applied and flagged throughout.

### 9.1 Test battery

| # | Test | Unit | Trials | Result rule | Direction | Bilateral | Scale |
|---:|---|---|---|---|---|:---:|---|
| 1 | Sit & Reach | cm | 3 | max | higher | — | standard_7 |
| 2 | Vertical Reach Jump | cm | reach+jump | jumpReach | higher | — | standard_7 |
| 3 | Sit-up 1 Min Rep Max | reps | 1 | single | higher | — | standard_7 |
| 4 | Push-up 1 Min Rep Max | reps | 1 | single | higher | — | standard_7 |
| 5 | T-Test Agility | sec | 3 | min | lower | — | standard_7 |
| 6 | Pro-Agility | sec | 3 | min | lower | — | standard_7 |
| 7 | 5-0-5 Agility | sec | 3 | min | lower | — | standard_7 |
| 8 | Bench Barbell Hang-Pull | reps | 1 | single | higher | — | standard_7 |
| 9 | Single Leg Jump | m | 3 | max | higher | ✓ | standard_7 |
| 10 | Standing Broad Jump | m | 3 | max | higher | — | standard_7 |
| 11 | Med Ball Overhead Throw | m | 3 | max | higher | — | standard_7 |
| 12 | Med Ball Side Throws | m | 3 | max | higher | ✓ | standard_7 |
| 13 | 5m Sprint | sec | 3 | min | lower | — | sprint_3 |
| 14 | 10m Sprint | sec | 3 | min | lower | — | sprint_3 |
| 15 | 20m Sprint | sec | 3 | min | lower | — | sprint_3 |
| 16 | Hand Grip Dynamometer | kg | 3 | max | higher | ✓ | standard_7 |
| 17 | Yoyo Intermittent Recovery | level | 1 | single | higher | — | standard_7 |
| 18 | 500m Ergo Rower | min | 1 | single | lower | — | standard_7 |

> The battery has 18 distinct test definitions; the three sprints (13–15) share the `sprint_3` scale. ("19 tests" counts the three sprint distances individually, as in the original worksheet.)

### 9.2 Benchmark tables — `standard_7` tests (Open age group)

Ranges are shown as the measurement interval for each grade under the canonical `lo ≤ x < hi` convention. **Higher-is-better** tests read Very Poor → Excellent as values rise; **lower-is-better** tests (times) read Excellent → Very Poor as values rise.

**Sit & Reach** (cm, higher better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 1 | < 1 |
| Poor | 2 | 1–7 | 1–6 |
| Below Average | 3 | 8–15 | 7–15 |
| Average | 4 | 16–20 | 16–25 |
| Good | 5 | 21–31 | 26–35 |
| Very Good | 6 | 32–41 | 36–44 |
| Excellent | 7 | > 41 | > 44 |

**Vertical Reach Jump** (cm = jump − reach, higher better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 21 | < 11 |
| Poor | 2 | 21–30 | 11–20 |
| Below Average | 3 | 31–40 | 21–30 |
| Average | 4 | 41–50 | 31–40 |
| Good | 5 | 51–60 | 41–50 |
| Very Good | 6 | 61–70 | 51–60 |
| Excellent | 7 | > 70 | > 60 |

**Sit-up 1 Min Rep Max** (reps, higher better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 10 | < 13 |
| Poor | 2 | 10–20 | 13–20 |
| Below Average | 3 | 21–30 | 21–24 |
| Average | 4 | 31–40 | 25–28 |
| Good | 5 | 41–45 | 29–32 |
| Very Good | 6 | 46–50 | 33–39 |
| Excellent | 7 | > 50 | > 39 |

**Push-up 1 Min Rep Max** (reps, higher better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 10 | < 5 |
| Poor | 2 | 10–14 | 5–9 |
| Below Average | 3 | 15–20 | 10–14 |
| Average | 4 | 21–34 | 15–22 |
| Good | 5 | 35–44 | 23–33 |
| Very Good | 6 | 45–54 | 34–48 |
| Excellent | 7 | > 54 | > 48 |

**T-Test Agility** (sec, lower better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | ≤ 9.0 | ≤ 10.0 |
| Very Good | 6 | 9.01–9.5 | 10.01–10.5 |
| Good | 5 | 9.51–10.0 | 10.51–11.0 |
| Average | 4 | 10.01–10.5 | 11.01–11.5 |
| Below Average | 3 | 10.51–11.0 | 11.51–12.0 |
| Poor | 2 | 11.01–11.5 | 12.01–12.5 |
| Very Poor | 1 | > 11.5 | > 12.5 |

**Pro-Agility** (sec, lower better) — *correction applied*

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | < 4.0 | < 4.5 |
| Very Good | 6 | 4.0–4.49 | 4.5–4.99 |
| Good | 5 | 4.5–4.99 | 5.0–5.49 |
| Average | 4 | 5.0–5.5 | 5.5–6.0 |
| Below Average | 3 | 5.51–6.0 | 6.01–6.5 |
| Poor | 2 | 6.01–6.5 | 6.51–7.0 |
| Very Poor | 1 | > 6.5 | > 7.0 |

> **Correction:** the source labelled the 6-point band "Good," which does not exist in `standard_7`. Standardised to **"Very Good."**

**5-0-5 Agility** (sec, lower better) — *correction applied*

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | ≤ 2.4 | ≤ 2.6 |
| Very Good | 6 | 2.41–2.6 | 2.61–2.8 |
| Good | 5 | 2.61–2.8 | 2.81–3.0 |
| Average | 4 | 2.81–3.0 | 3.01–3.5 |
| Below Average | 3 | 3.01–3.4 | 3.51–4.0 |
| Poor | 2 | 3.41–3.8 | 4.01–4.5 |
| Very Poor | 1 | > 3.8 | > 4.5 |

> **Correction:** the female "Poor" threshold had a malformed operator in the source; resolved to **≤ 4.5** (Very Poor = > 4.5).

**Bench Barbell Hang-Pull** (reps, higher better — same for both genders)

| Grade | Score | Male & Female |
|---|---:|---|
| Very Poor | 1 | < 10 |
| Poor | 2 | 10–15 |
| Below Average | 3 | 16–21 |
| Average | 4 | 22–27 |
| Good | 5 | 28–33 |
| Very Good | 6 | 34–44 |
| Excellent | 7 | > 44 |

**Single Leg Jump** (m, higher better, bilateral)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 1.10 | < 0.90 |
| Poor | 2 | 1.10–1.40 | 0.90–1.20 |
| Below Average | 3 | 1.41–1.70 | 1.21–1.50 |
| Average | 4 | 1.71–2.00 | 1.51–1.80 |
| Good | 5 | 2.01–2.30 | 1.81–2.10 |
| Very Good | 6 | 2.31–2.60 | 2.11–2.40 |
| Excellent | 7 | > 2.60 | > 2.40 |

**Standing Broad Jump** (m, higher better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 1.91 | < 1.41 |
| Poor | 2 | 1.91–2.10 | 1.41–1.60 |
| Below Average | 3 | 2.11–2.20 | 1.61–1.70 |
| Average | 4 | 2.21–2.30 | 1.71–1.80 |
| Good | 5 | 2.31–2.40 | 1.81–1.90 |
| Very Good | 6 | 2.41–2.50 | 1.91–2.00 |
| Excellent | 7 | > 2.50 | > 2.00 |

**Med Ball Overhead Throw** (m, higher better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 2.5 | < 1.5 |
| Poor | 2 | 2.5–4.0 | 1.5–3.0 |
| Below Average | 3 | 4.01–5.5 | 3.01–4.5 |
| Average | 4 | 5.51–7.0 | 4.51–5.0 |
| Good | 5 | 7.01–8.5 | 5.01–7.5 |
| Very Good | 6 | 8.51–10.0 | 7.51–9.0 |
| Excellent | 7 | > 10.0 | > 9.0 |

**Med Ball Side Throws** (m, higher better, bilateral)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 3.5 | < 2.5 |
| Poor | 2 | 3.5–5.0 | 2.5–4.0 |
| Below Average | 3 | 5.01–6.5 | 4.01–5.5 |
| Average | 4 | 6.51–8.0 | 5.51–6.0 |
| Good | 5 | 8.01–9.5 | 6.01–8.5 |
| Very Good | 6 | 9.51–11.0 | 8.51–10.0 |
| Excellent | 7 | > 11.0 | > 10.0 |

**Hand Grip Dynamometer** (kg, higher better, bilateral)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 20 | < 10 |
| Poor | 2 | 20–23 | 10–12 |
| Below Average | 3 | 24–27 | 13–15 |
| Average | 4 | 28–31 | 16–19 |
| Good | 5 | 32–35 | 20–23 |
| Very Good | 6 | 36–44 | 24–28 |
| Excellent | 7 | > 44 | > 28 |

**Yoyo Intermittent Recovery** (level, higher better)

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 10.5 | < 9.0 |
| Poor | 2 | 10.5–12.5 | 9.0–10.5 |
| Below Average | 3 | 12.51–13.5 | 10.51–12.0 |
| Average | 4 | 13.51–15.0 | 12.01–13.5 |
| Good | 5 | 15.01–16.5 | 13.51–15.0 |
| Very Good | 6 | 16.51–18.0 | 15.01–16.5 |
| Excellent | 7 | > 18.0 | > 16.5 |

**500m Ergo Rower** (minutes, lower better) — *correction applied*

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | < 1.2 | < 1.4 |
| Very Good | 6 | 1.2–1.29 | 1.4–1.49 |
| Good | 5 | 1.3–1.39 | 1.5–1.99 |
| Average | 4 | 1.4–1.79 | 2.0–2.09 |
| Below Average | 3 | 1.8–1.99 | 2.1–2.19 |
| Poor | 2 | 2.0–2.19 | 2.2–2.29 |
| Very Poor | 1 | > 2.19 | > 2.29 |

> **Correction:** the source contained duplicate/overlapping thresholds for this test; resolved into the contiguous bands above. Values are in **minutes expressed as decimals** (e.g. `1.5` = 1 min 30 sec) — a data-entry convention worth validating in the UI, since `1.5` here is *not* 1 minute 50 seconds.

### 9.3 Benchmark tables — `sprint_3` tests (Open age group)

5m / 10m / 20m sprints (sec, lower better, `scoreMax = 3`):

| Test | Grade | Score | Male | Female |
|---|---|---:|---|---|
| **5m** | Pass | 3 | ≤ 1.0 | ≤ 1.3 |
| | Acceptable | 2 | 1.01–1.5 | 1.31–1.8 |
| | Poor | 1 | > 1.5 | > 1.8 |
| **10m** | Pass | 3 | ≤ 1.5 | ≤ 1.8 |
| | Acceptable | 2 | 1.51–2.0 | 1.81–2.3 |
| | Poor | 1 | > 2.0 | > 2.3 |
| **20m** | Pass | 3 | ≤ 3.0 | ≤ 3.5 |
| | Acceptable | 2 | 3.01–3.5 | 3.51–4.0 |
| | Poor | 1 | > 3.5 | > 4.0 |

### 9.4 Summary of corrections applied

| # | Test | Issue in source | Resolution |
|---:|---|---|---|
| 1 | Pro-Agility | 6-point band labelled "Good" (not in scale) | Relabelled **Very Good** |
| 2 | 5-0-5 Agility (Female) | Malformed operator on "Poor" threshold | Resolved to **≤ 4.5** |
| 3 | 500m Ergo Rower | Duplicate/overlapping thresholds | Rebuilt as contiguous bands |
| 4 | Overall grade (Poor floor) | Guide `< 25` vs code `< 26` (gap) | Standardised to **`< 26`** |
| 5 | Band boundaries (all tests) | Mixed `<` / `<=` inclusivity | Normalised to **`lo ≤ x < hi`** |

---

### 9.5 Benchmark tables — 15-18 age group (derived)

These youth benchmarks are **derived from the Open set** by the method in [§4.4.3](#443-derived-benchmark-sets): same battery, same structure, same scales — only the cut points shift. One coefficient is applied per test category, and the *direction* of each shift is dictated by the test's `direction`, not its category.

**Derivation record (HPS 15-18):**

| Category | Tests | Source intent | Coefficient | Effect (via `direction`) |
|---|---|---|---:|---|
| Speed | 5m / 10m / 20m Sprint | +5–12% time (midpoint) | ×1.085 | lower-better → more time allowed |
| Agility | T-Test, Pro-Agility, 5-0-5 | +8–15% time (midpoint) | ×1.115 | lower-better → more time allowed |
| Endurance (level) | Yoyo Intermittent Recovery | −15% stages | ×0.85 | higher-better → fewer levels needed |
| Endurance (time) | 500m Ergo Rower | +15% time *(direction-corrected)* | ×1.15 | lower-better → more time allowed |
| Strength | Push-up, Sit-up, Bench Barbell Hang-Pull, Hand Grip | −20% | ×0.80 | higher-better → lower target |
| Power | Vertical Reach Jump, Single Leg Jump, Standing Broad Jump, Med Ball Overhead, Med Ball Side | −20% | ×0.80 | higher-better → lower target |
| Flexibility | Sit & Reach | No change | ×1.00 | identical to Open |

> **Ergo Rower direction correction.** The source grouped the 500m Ergo Rower under Endurance with "reduce by 15%." Because the rower is measured in **time (lower is better)**, reducing its thresholds would demand a *faster* row from a youth athlete — the opposite of the intent. It is therefore derived with **+15% time** (×1.15), consistent with the other time-based tests. This is the one place a per-category figure is overridden by `direction`.

**Rounding applied per unit:** reps & cm → nearest 1; sec, m & min → nearest 0.01; Yoyo level → nearest 0.5. Cut points are scaled, then rounded; any collision is nudged one step to keep bands strictly ordered.

#### `standard_7` tests (15-18)

**Sit & Reach** (cm, Flexibility) — ×1.00, *identical to Open*

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 1 | < 1 |
| Poor | 2 | 1–7 | 1–6 |
| Below Average | 3 | 8–15 | 7–15 |
| Average | 4 | 16–20 | 16–25 |
| Good | 5 | 21–31 | 26–35 |
| Very Good | 6 | 32–41 | 36–44 |
| Excellent | 7 | > 41 | > 44 |

**Vertical Reach Jump** (cm) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 17 | < 9 |
| Poor | 2 | 17–24 | 9–16 |
| Below Average | 3 | 25–32 | 17–24 |
| Average | 4 | 33–40 | 25–32 |
| Good | 5 | 41–48 | 33–40 |
| Very Good | 6 | 49–56 | 41–48 |
| Excellent | 7 | > 56 | > 48 |

**Sit-up 1 Min Rep Max** (reps) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 8 | < 10 |
| Poor | 2 | 8–16 | 10–16 |
| Below Average | 3 | 17–24 | 17–19 |
| Average | 4 | 25–32 | 20–22 |
| Good | 5 | 33–36 | 23–26 |
| Very Good | 6 | 37–40 | 27–31 |
| Excellent | 7 | > 40 | > 31 |

**Push-up 1 Min Rep Max** (reps) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 8 | < 4 |
| Poor | 2 | 8–11 | 4–7 |
| Below Average | 3 | 12–16 | 8–11 |
| Average | 4 | 17–27 | 12–18 |
| Good | 5 | 28–35 | 19–26 |
| Very Good | 6 | 36–43 | 27–38 |
| Excellent | 7 | > 43 | > 38 |

**Bench Barbell Hang-Pull** (reps, same Male & Female) — ×0.80

| Grade | Score | 15-18 |
|---|---:|---|
| Very Poor | 1 | < 8 |
| Poor | 2 | 8–12 |
| Below Average | 3 | 13–17 |
| Average | 4 | 18–22 |
| Good | 5 | 23–26 |
| Very Good | 6 | 27–35 |
| Excellent | 7 | > 35 |

**Single Leg Jump** (m, bilateral) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 0.88 | < 0.72 |
| Poor | 2 | 0.88–1.12 | 0.72–0.96 |
| Below Average | 3 | 1.13–1.36 | 0.97–1.20 |
| Average | 4 | 1.37–1.60 | 1.21–1.44 |
| Good | 5 | 1.61–1.84 | 1.45–1.68 |
| Very Good | 6 | 1.85–2.08 | 1.69–1.92 |
| Excellent | 7 | > 2.08 | > 1.92 |

**Standing Broad Jump** (m) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 1.53 | < 1.13 |
| Poor | 2 | 1.53–1.68 | 1.13–1.28 |
| Below Average | 3 | 1.69–1.76 | 1.29–1.36 |
| Average | 4 | 1.77–1.84 | 1.37–1.44 |
| Good | 5 | 1.85–1.92 | 1.45–1.52 |
| Very Good | 6 | 1.93–2.00 | 1.53–1.60 |
| Excellent | 7 | > 2.00 | > 1.60 |

**Med Ball Overhead Throw** (m) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 2.00 | < 1.20 |
| Poor | 2 | 2.00–3.20 | 1.20–2.40 |
| Below Average | 3 | 3.21–4.40 | 2.41–3.60 |
| Average | 4 | 4.41–5.60 | 3.61–4.00 |
| Good | 5 | 5.61–6.80 | 4.01–6.00 |
| Very Good | 6 | 6.81–8.00 | 6.01–7.20 |
| Excellent | 7 | > 8.00 | > 7.20 |

**Med Ball Side Throws** (m, bilateral) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 2.80 | < 2.00 |
| Poor | 2 | 2.80–4.00 | 2.00–3.20 |
| Below Average | 3 | 4.01–5.20 | 3.21–4.40 |
| Average | 4 | 5.21–6.40 | 4.41–4.80 |
| Good | 5 | 6.41–7.60 | 4.81–6.80 |
| Very Good | 6 | 7.61–8.80 | 6.81–8.00 |
| Excellent | 7 | > 8.80 | > 8.00 |

**Hand Grip Dynamometer** (kg, bilateral) — ×0.80

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 16 | < 8 |
| Poor | 2 | 16–18 | 8–10 |
| Below Average | 3 | 19–22 | 11–12 |
| Average | 4 | 23–25 | 13–15 |
| Good | 5 | 26–28 | 16–18 |
| Very Good | 6 | 29–35 | 19–22 |
| Excellent | 7 | > 35 | > 22 |

**Yoyo Intermittent Recovery** (level) — ×0.85

| Grade | Score | Male | Female |
|---|---:|---|---|
| Very Poor | 1 | < 9.0 | < 7.5 |
| Poor | 2 | 9.0–10.5 | 7.5–9.0 |
| Below Average | 3 | 11.0–11.5 | 9.5–10.0 |
| Average | 4 | 12.0–13.0 | 10.5–11.5 |
| Good | 5 | 13.5–14.0 | 12.0–13.0 |
| Very Good | 6 | 14.5–15.5 | 13.5–14.0 |
| Excellent | 7 | > 15.5 | > 14.0 |

**T-Test Agility** (sec) — ×1.115

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | ≤ 10.04 | ≤ 11.15 |
| Very Good | 6 | 10.05–10.59 | 11.16–11.71 |
| Good | 5 | 10.60–11.15 | 11.72–12.27 |
| Average | 4 | 11.16–11.71 | 12.28–12.82 |
| Below Average | 3 | 11.72–12.27 | 12.83–13.38 |
| Poor | 2 | 12.28–12.82 | 13.39–13.94 |
| Very Poor | 1 | > 12.82 | > 13.94 |

**Pro-Agility** (sec) — ×1.115

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | ≤ 4.45 | ≤ 5.01 |
| Very Good | 6 | 4.46–5.01 | 5.02–5.56 |
| Good | 5 | 5.02–5.56 | 5.57–6.12 |
| Average | 4 | 5.57–6.13 | 6.13–6.69 |
| Below Average | 3 | 6.14–6.69 | 6.70–7.25 |
| Poor | 2 | 6.70–7.25 | 7.26–7.81 |
| Very Poor | 1 | > 7.25 | > 7.81 |

**5-0-5 Agility** (sec) — ×1.115

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | ≤ 2.68 | ≤ 2.90 |
| Very Good | 6 | 2.69–2.90 | 2.91–3.12 |
| Good | 5 | 2.91–3.12 | 3.13–3.35 |
| Average | 4 | 3.13–3.35 | 3.36–3.90 |
| Below Average | 3 | 3.36–3.79 | 3.91–4.46 |
| Poor | 2 | 3.80–4.24 | 4.47–5.02 |
| Very Poor | 1 | > 4.24 | > 5.02 |

**500m Ergo Rower** (min) — ×1.15 *(direction-corrected: add time)*

| Grade | Score | Male | Female |
|---|---:|---|---|
| Excellent | 7 | ≤ 1.37 | ≤ 1.60 |
| Very Good | 6 | 1.38–1.48 | 1.61–1.71 |
| Good | 5 | 1.49–1.60 | 1.72–2.29 |
| Average | 4 | 1.61–2.06 | 2.30–2.40 |
| Below Average | 3 | 2.07–2.29 | 2.41–2.52 |
| Poor | 2 | 2.30–2.52 | 2.53–2.63 |
| Very Poor | 1 | > 2.52 | > 2.63 |

#### `sprint_3` tests (15-18) — ×1.085

| Test | Grade | Score | Male | Female |
|---|---|---:|---|---|
| **5m** | Pass | 3 | ≤ 1.09 | ≤ 1.41 |
| | Acceptable | 2 | 1.10–1.63 | 1.42–1.95 |
| | Poor | 1 | > 1.63 | > 1.95 |
| **10m** | Pass | 3 | ≤ 1.63 | ≤ 1.95 |
| | Acceptable | 2 | 1.64–2.17 | 1.96–2.50 |
| | Poor | 1 | > 2.17 | > 2.50 |
| **20m** | Pass | 3 | ≤ 3.26 | ≤ 3.80 |
| | Acceptable | 2 | 3.27–3.80 | 3.81–4.34 |
| | Poor | 1 | > 3.80 | > 4.34 |

> **Known limitation — band width.** A single flat coefficient treats a 15-year-old and an 18-year-old identically, which tends to **over-assist older youth** (near-adult) and may remain slightly harsh on the youngest. This is an accepted v1 trade-off for deriving from adult norms; the architecture already supports splitting `"15-18"` into finer groups (e.g. `"U16"`, `"U18"`) later by adding benchmark sets — no engine change. These coefficients are a **defensible starting estimate, not measured youth norms**, and should be revisited as HPS accumulates its own 15-18 testing records.

---

## 10. Worked example

Reproducing the methodology's own sample (Holly, a male athlete) through the engine, performing two tests:

| Test | Raw result | Band matched | Grade | Score | scoreMax |
|---|---|---|---|---:|---:|
| Sit & Reach | 35 cm | Very Good (32–41) | Very Good | 6 | 7 |
| Vertical Reach Jump | 55 cm | Good (51–60) | Good | 5 | 7 |

- `acquired = 6 + 5 = 11`
- `maximum = 7 + 7 = 14`
- `totalPercent = 11 / 14 × 100 = 78.6%`
- Overall grade: `74 ≤ 78.6 ≤ 90` → **Very Good**

The score (11/14), percentage (78.6%), and overall grade (Very Good) match the published HPS sample exactly. *(The published sample labels the Vertical Reach Jump tier "Above Average"; under the unified vocabulary it now reads "Good" — the score of 5/7 and all totals are unchanged.)*

**Longitudinal illustration:** if Holly's next session yields `totalPercent = 82.9%`, then `overallDelta = 82.9 − 78.6 = +4.3` → **progression**. With no prior session, the comparison would read **not_available**.

---

## Appendix A — Extension checklist

To add a new test to a running configuration:

1. Create a `TestDefinition` (id, unit, trials, result rule, direction, bilateral, scale).
2. Choose or create its `GradingScale` (reuse `standard_7` / `sprint_3` where possible; new scales reference the Master Vocabulary).
3. Add a `BenchmarkSet` per cohort (`gender × ageGroup`) with bands under the canonical boundary convention.
4. Validate: every band label/score exists in the scale; bands are contiguous and exhaustive; `scoreMax` matches.
5. The test is now live — no engine change required.

To add a new **age group**: add `BenchmarkSet` records for the existing tests under the new `ageGroup`. Until added, the cohort fallback ([4.4.2](#442-cohort-resolution-and-fallback)) grades those athletes against `Open`.
