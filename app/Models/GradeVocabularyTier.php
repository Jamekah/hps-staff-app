<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One tier of the Master Grade Vocabulary (Phase 2): the single 7-tier ordinal reference
 * (1 Very Poor … 7 Excellent) that every master_ordinal grading scale draws its labels from.
 *
 * GLOBAL platform configuration — no organisation, no tenant scope. Readable by every signed-in
 * user; written only by the super admin, through the audited grading catalogue service.
 * System tiers can be deactivated but never hard-deleted.
 *
 * @property int $id
 * @property int $ordinal 1 (worst) … 7 (best), unique.
 * @property string $label Unique.
 * @property string $colour Hex colour, e.g. "#27ae60".
 * @property bool $active
 * @property bool $is_system
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Table('grade_vocabulary')]
class GradeVocabularyTier extends Model
{
    public const MIN_ORDINAL = 1;

    public const MAX_ORDINAL = 7;

    /**
     * Nothing is mass assignable: rows are written server-side by the catalogue service.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::deleting(function (GradeVocabularyTier $tier): void {
            if ($tier->is_system) {
                throw new LogicException('System vocabulary tiers can be deactivated but never deleted.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordinal' => 'integer',
            'active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * @param  Builder<GradeVocabularyTier>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('ordinal');
    }
}
