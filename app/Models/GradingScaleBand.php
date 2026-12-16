<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One band of a grading scale: a label and (for scales that award points) its score.
 * Ordered within the scale by `position`, worst (1) to best. Global configuration.
 *
 * @property int $id
 * @property int $scale_id
 * @property string $label
 * @property int|null $score
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class GradingScaleBand extends Model
{
    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GradingScale, $this>
     */
    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'scale_id');
    }
}
