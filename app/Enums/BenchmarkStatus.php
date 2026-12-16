<?php

namespace App\Enums;

/**
 * A benchmark set version's lifecycle: one active version per test × cohort; every earlier
 * version is superseded (kept, immutable).
 */
enum BenchmarkStatus: string
{
    case Active = 'active';

    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Superseded => __('Superseded'),
        };
    }
}
