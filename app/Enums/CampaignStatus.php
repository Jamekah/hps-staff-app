<?php

namespace App\Enums;

/**
 * A campaign is active (testing may happen) or closed (kept, read-only).
 */
enum CampaignStatus: string
{
    case Active = 'active';

    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Closed => __('Closed'),
        };
    }
}
