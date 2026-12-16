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
            self::Open => __('Open'),
            self::Finalised => __('Finalised'),
        };
    }
}
