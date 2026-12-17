<?php

namespace App\Enums;

/**
 * A testing session is open, or finalised (E7 locks result editing on finalised sessions).
 */
enum SessionStatus: string
{
    case Open = 'open';

    case Finalised = 'finalised';

    public function label(): string
    {
        return match ($this) {
            // Not "Open": that word is the Hub's adult age group, which HPS never shows.
            self::Open => __('In progress'),
            self::Finalised => __('Finalised'),
        };
    }
}
