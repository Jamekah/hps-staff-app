<?php

namespace App\Enums;

/**
 * What a grading scale's band labels are drawn from.
 */
enum GradingScaleType: string
{
    /** Every band label is a Master Grade Vocabulary tier (shared colours and ordering). */
    case MasterOrdinal = 'master_ordinal';

    /** The scale has its own, scale-local labels (e.g. sprint_3: Poor / Acceptable / Pass). */
    case Qualitative = 'qualitative';

    public function label(): string
    {
        return match ($this) {
            self::MasterOrdinal => __('Master vocabulary'),
            self::Qualitative => __('Qualitative (own labels)'),
        };
    }
}
