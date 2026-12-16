<?php

namespace App\Support;

/**
 * Common sports in Papua New Guinea, offered in the team sport dropdown.
 * Any other sport can be typed in via "Other"; teams.sport is a free string.
 */
class Sports
{
    public const OTHER = 'other';

    /**
     * @var list<string>
     */
    public const COMMON = [
        'Rugby League',
        'Rugby Union',
        'AFL',
        'Soccer',
        'Basketball',
        'Netball',
        'Volleyball',
        'Cricket',
        'Athletics',
        'Weightlifting',
        'Boxing',
        'Swimming',
        'Touch Football',
        'Hockey',
        'Badminton',
        'Lawn Bowls',
        'Powerlifting',
        'Softball',
        'Table Tennis',
        'Tennis',
    ];

    /**
     * The value to store: a listed sport, or the custom text when "Other" is chosen.
     * Custom text that matches a listed sport (any case) is stored as the listed name.
     */
    public static function resolve(string $selected, ?string $custom): string
    {
        $sport = $selected === self::OTHER ? trim((string) $custom) : $selected;

        foreach (self::COMMON as $common) {
            if (strcasecmp($common, $sport) === 0) {
                return $common;
            }
        }

        return $sport;
    }

    /**
     * Split a stored sport back into the dropdown value and the custom text.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $sport): array
    {
        return in_array($sport, self::COMMON, true) ? [$sport, ''] : [self::OTHER, $sport];
    }
}
