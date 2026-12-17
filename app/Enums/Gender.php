<?php

namespace App\Enums;

/**
 * Stored as a plain string column, so new cases can be added without a migration.
 */
enum Gender: string
{
    case Male = 'male';
    case Female = 'female';
}
