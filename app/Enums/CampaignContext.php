<?php

namespace App\Enums;

/**
 * What a testing campaign is for.
 */
enum CampaignContext: string
{
    case Season = 'season';

    case Event = 'event';

    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Season => __('Season'),
            self::Event => __('Event'),
            self::Other => __('Other'),
        };
    }
}
