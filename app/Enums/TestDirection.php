<?php

namespace App\Enums;

/**
 * Which way is better for a test's result. "Progression" and band matching are defined by this,
 * never by whether the raw number rose (a faster sprint is a lower time).
 */
enum TestDirection: string
{
    case HigherIsBetter = 'higherIsBetter';

    case LowerIsBetter = 'lowerIsBetter';

    public function label(): string
    {
        return match ($this) {
            self::HigherIsBetter => __('Higher is better'),
            self::LowerIsBetter => __('Lower is better'),
        };
    }
}
