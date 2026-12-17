<?php

namespace App\Enums;

/**
 * How a test's trials are captured.
 */
enum TrialKind: string
{
    /** Exactly one trial. */
    case Single = 'single';

    /** `trial_count` attempts of the same measurement (e.g. best of 3). */
    case Repeated = 'repeated';

    /** One attempt made of several named parts (`trial_fields`, e.g. reach + jump). */
    case Composite = 'composite';

    public function label(): string
    {
        return match ($this) {
            self::Single => __('Single trial'),
            self::Repeated => __('Repeated trials'),
            self::Composite => __('Composite (several parts)'),
        };
    }
}
