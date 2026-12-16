<?php

namespace App\Models;

use App\Enums\ResultRule;
use App\Enums\TestDirection;
use App\Enums\TrialKind;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A test in the global catalogue (Phase 2, E2): how it is measured (unit, trials, result rule,
 * direction, bilateral), which grading scale grades it, and the super-admin-authored guidance
 * pack officers see when building a battery (E6).
 *
 * GLOBAL platform configuration — no organisation, no tenant scope. Readable by every signed-in
 * user; written only by the super admin, through the audited test catalogue service, and always
 * checked by App\Grading\TestDefinitionValidator. Disabling (active = false) removes a test from
 * NEW battery selection only; the definition is kept. System tests are never hard-deleted.
 *
 * @property int $id
 * @property string $key Unique, stable, snake_case; never changes.
 * @property string $name
 * @property string $unit e.g. cm, sec, reps, m, kg, level, min
 * @property TrialKind $trial_kind
 * @property int|null $trial_count Repeated tests only.
 * @property list<string>|null $trial_fields Composite tests only, e.g. ["reach", "jump"].
 * @property ResultRule $result_rule
 * @property TestDirection $direction
 * @property bool $bilateral Graded separately for the left and right side.
 * @property int $grading_scale_id
 * @property string|null $category
 * @property bool $active
 * @property bool $is_system
 * @property string|null $notes
 * @property string|null $description Guidance: what the test measures.
 * @property string|null $instructions Guidance: how to administer it.
 * @property string|null $sample_image_path Guidance: path on the media disk (not a URL).
 * @property string|null $video_tutorial_url Guidance.
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read GradingScale $gradingScale
 */
class TestDefinition extends Model
{
    /**
     * Nothing is mass assignable: rows are written server-side by the catalogue service.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::deleting(function (TestDefinition $test): void {
            if ($test->is_system) {
                throw new LogicException('System test definitions can be deactivated but never deleted.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trial_kind' => TrialKind::class,
            'trial_count' => 'integer',
            'trial_fields' => 'array',
            'result_rule' => ResultRule::class,
            'direction' => TestDirection::class,
            'bilateral' => 'boolean',
            'active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<GradingScale, $this>
     */
    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class);
    }

    /**
     * Tests that may be added to a NEW campaign battery (E6): active, graded by an active scale.
     * Disabled tests stay in the catalogue for existing campaigns and results.
     *
     * @param  Builder<TestDefinition>  $query
     */
    #[Scope]
    protected function availableForBatteries(Builder $query): void
    {
        $query->where('active', true)
            ->whereHas('gradingScale', fn (Builder $scale) => $scale->where('active', true))
            ->orderBy('name');
    }

    /**
     * How many values one attempt at the test records (per side, for bilateral tests).
     */
    public function trialSummary(): string
    {
        return match ($this->trial_kind) {
            TrialKind::Single => __('1 trial'),
            TrialKind::Repeated => trans_choice(':count trial|:count trials', (int) $this->trial_count),
            TrialKind::Composite => implode(' + ', $this->trial_fields ?? []),
        };
    }
}
