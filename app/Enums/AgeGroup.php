<?php

namespace App\Enums;

/**
 * The age group a participant is graded in. HPS tests adults only, so Open is the only one.
 *
 * Ported from the Hub without its 15-18 case and its date-of-birth suggestion logic. The
 * engine takes the age group as plain text, so the columns stay and another group could be
 * added later without rewriting results. Never shown in the UI.
 */
enum AgeGroup: string
{
    case Open = 'Open';

    public function label(): string
    {
        return $this->value;
    }
}
