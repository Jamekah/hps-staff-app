<?php

namespace App\Enums;

/**
 * How a test's trials become its single result (computed by the grading engine, E5).
 */
enum ResultRule: string
{
    /** The highest trial. */
    case Max = 'max';

    /** The lowest trial. */
    case Min = 'min';

    /** The one trial as recorded. */
    case Single = 'single';

    /** Composite: jump minus reach (both parts required). */
    case JumpReach = 'jumpReach';

    /** The composite parts a jumpReach test must have, in order. */
    public const JUMP_REACH_FIELDS = ['reach', 'jump'];

    public function label(): string
    {
        return match ($this) {
            self::Max => __('Best = highest trial'),
            self::Min => __('Best = lowest trial'),
            self::Single => __('The single trial'),
            self::JumpReach => __('Jump minus reach'),
        };
    }
}
