<?php

namespace App\Testing\Catalogue;

use App\Enums\GradingScaleType;
use App\Grading\GradingScaleValidator;
use App\Models\BenchmarkSet;
use App\Models\GradingScale;
use App\Models\GradingScaleBand;
use App\Models\TestDefinition;
use App\Testing\TestingAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only write path for grading scales — the owner's alone (manage-benchmarks). Ported from
 * the Hub's SuperAdmin\GradingCatalogue without the grade-vocabulary editor: HPS shows the grade
 * names and colours read-only, because a grade colour may only ever mean its grade.
 *
 * Every method checks the owner first (anyone else: 403), validates, and writes a Testing log
 * entry recording who changed what, old → new. System scales (standard_7 / sprint_3 / overall_6)
 * can be deactivated but never hard-deleted.
 */
class GradingCatalogue
{
    use AuthorisesOwner;

    public function __construct(private GradingScaleValidator $validator) {}

    // ---- Grading scales -------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $input  key, name, type, score_max, active, bands
     */
    public function createScale(array $input): GradingScale
    {
        $actor = $this->authoriseOwner();
        $data = $this->validator->validate($input);

        return DB::transaction(function () use ($actor, $data): GradingScale {
            $scale = new GradingScale;
            $scale->forceFill([
                'key' => $data['key'],
                'name' => $data['name'],
                'type' => $data['type'],
                'score_max' => $data['score_max'],
                'active' => $data['active'],
                'is_system' => false,
            ])->save();

            $this->replaceBands($scale, $data['bands']);

            TestingAudit::record($actor, TestingAudit::GRADING_SCALE_CREATED, $scale, [
                'key' => $scale->key,
                'new' => $this->scaleSnapshot($scale),
            ]);

            return $scale;
        });
    }

    /**
     * Change a scale's name, type, maximum score, active flag and bands. The key never changes,
     * and a system scale's type is fixed.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateScale(GradingScale $scale, array $input): GradingScale
    {
        $actor = $this->authoriseOwner();

        if ($scale->is_system && ($input['type'] ?? $scale->type->value) !== $scale->type->value) {
            throw ValidationException::withMessages(['type' => __('A built-in scale\'s type cannot be changed.')]);
        }

        $data = $this->validator->validate(['key' => $scale->key] + $input, $scale);
        $this->guardScaleInUse($scale, $data['active'], $data['score_max']);
        $this->guardScaleBenchmarks($scale, $data);
        $before = $this->scaleSnapshot($scale);

        return DB::transaction(function () use ($actor, $scale, $data, $before): GradingScale {
            $scale->forceFill([
                'name' => $data['name'],
                'type' => $data['type'],
                'score_max' => $data['score_max'],
                'active' => $data['active'],
            ])->save();

            if ($data['bands'] !== $this->positionedBands($scale)) {
                $this->replaceBands($scale, $data['bands']);
            }

            $changes = $this->changes($before, $this->scaleSnapshot($scale));

            if ($changes !== []) {
                TestingAudit::record($actor, TestingAudit::GRADING_SCALE_UPDATED, $scale, ['key' => $scale->key, 'changes' => $changes]);
            }

            return $scale;
        });
    }

    /**
     * Activate or deactivate a scale (re-validated when activating).
     */
    public function setScaleActive(GradingScale $scale, bool $active): GradingScale
    {
        return $this->updateScale($scale, [
            'name' => $scale->name,
            'type' => $scale->type->value,
            'score_max' => $scale->score_max,
            'active' => $active,
            'bands' => $scale->bandsArray(),
        ]);
    }

    /**
     * Hard-delete a scale the super admin created. System scales are refused (deactivate them).
     */
    public function deleteScale(GradingScale $scale): void
    {
        $actor = $this->authoriseOwner();

        if ($scale->is_system) {
            throw ValidationException::withMessages(['scale' => __('“:key” is a built-in scale: it can be switched off, but not deleted.', ['key' => $scale->key])]);
        }

        if (($usedBy = $this->testsUsingScale($scale)) !== []) {
            throw ValidationException::withMessages(['scale' => __('“:key” grades the test(s) :tests, so it cannot be deleted.', ['key' => $scale->key, 'tests' => implode(', ', $usedBy)])]);
        }

        if (BenchmarkSet::query()->where('scale_id', $scale->id)->exists()) {
            throw ValidationException::withMessages(['scale' => __('“:key” has benchmark history, so it cannot be deleted. Switch it off instead.', ['key' => $scale->key])]);
        }

        $snapshot = $this->scaleSnapshot($scale);

        DB::transaction(function () use ($actor, $scale, $snapshot): void {
            $scale->delete();

            TestingAudit::record($actor, TestingAudit::GRADING_SCALE_DELETED, $scale, ['key' => $scale->key, 'old' => $snapshot]);
        });
    }

    // ---- Helpers --------------------------------------------------------------------------

    /**
     * Tests (E2) are graded by a scale: it cannot be deactivated while ACTIVE tests use it, and
     * cannot become label-only (no points) while any test uses it.
     */
    private function guardScaleInUse(GradingScale $scale, bool $active, ?int $scoreMax): void
    {
        if (! $active && $scale->active && ($usedBy = $this->testsUsingScale($scale, activeOnly: true)) !== []) {
            throw ValidationException::withMessages(['active' => __('“:key” grades the active test(s) :tests. Move those tests to another scale or switch them off first.', ['key' => $scale->key, 'tests' => implode(', ', $usedBy)])]);
        }

        if ($scoreMax === null && $scale->score_max !== null && ($usedBy = $this->testsUsingScale($scale)) !== []) {
            throw ValidationException::withMessages(['score_max' => __('“:key” grades the test(s) :tests, so it must keep awarding points.', ['key' => $scale->key, 'tests' => implode(', ', $usedBy)])]);
        }
    }

    /**
     * Active benchmark sets (E3) copy this scale's labels and scores, and the validator checks
     * them against it: while any are active, the scale's type, maximum score and bands are
     * fixed (its name and active flag may still change) — create a new scale instead. HPS has
     * no retiring, so the system scales' bands are fixed for good. Superseded sets are
     * self-contained snapshots and never block an edit.
     *
     * @param  array{type: GradingScaleType, score_max: int|null, bands: list<array{label: string, score: int|null, position: int}>}  $data
     */
    private function guardScaleBenchmarks(GradingScale $scale, array $data): void
    {
        $changesGrading = $data['type'] !== $scale->type
            || $data['score_max'] !== $scale->score_max
            || $data['bands'] !== $this->positionedBands($scale);

        if (! $changesGrading) {
            return;
        }

        $active = BenchmarkSet::query()->active()->where('scale_id', $scale->id)->count();

        if ($active > 0) {
            throw ValidationException::withMessages(['bands' => trans_choice(
                '“:key” grades :count active benchmark set, so its type, maximum score and bands are fixed. Create a new scale instead.|“:key” grades :count active benchmark sets, so its type, maximum score and bands are fixed. Create a new scale instead.',
                $active,
                ['key' => $scale->key],
            )]);
        }
    }

    /**
     * Keys of the tests graded by this scale.
     *
     * @return list<string>
     */
    private function testsUsingScale(GradingScale $scale, bool $activeOnly = false): array
    {
        /** @var list<string> */
        return TestDefinition::query()
            ->where('grading_scale_id', $scale->id)
            ->when($activeOnly, fn ($query) => $query->where('active', true))
            ->orderBy('key')
            ->pluck('key')
            ->all();
    }

    /**
     * @param  list<array{label: string, score: int|null, position: int}>  $bands
     */
    private function replaceBands(GradingScale $scale, array $bands): void
    {
        $scale->bands()->delete();

        foreach ($bands as $band) {
            $row = new GradingScaleBand;
            $row->forceFill([
                'scale_id' => $scale->id,
                'label' => $band['label'],
                'score' => $band['score'],
                'position' => $band['position'],
            ])->save();
        }

        $scale->unsetRelation('bands');
    }

    /**
     * @return list<array{label: string, score: int|null, position: int}>
     */
    private function positionedBands(GradingScale $scale): array
    {
        return array_values($scale->bands
            ->map(fn (GradingScaleBand $band) => ['label' => $band->label, 'score' => $band->score, 'position' => $band->position])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function scaleSnapshot(GradingScale $scale): array
    {
        $scale->load('bands');

        return [
            'name' => $scale->name,
            'type' => $scale->type->value,
            'score_max' => $scale->score_max,
            'active' => $scale->active,
            'bands' => $scale->bandsArray(),
        ];
    }

    /**
     * Fields that differ: ['field' => ['from' => old, 'to' => new]].
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function changes(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes[$field] = ['from' => $before[$field] ?? null, 'to' => $value];
            }
        }

        return $changes;
    }
}
