<?php

namespace App\Grading\Engine;

/**
 * Points are held as whole HALF-points (a bilateral average is at worst x.5), so sums and the
 * overall grade stay exact. Shown as an int when whole (11), else a float (5.5).
 */
final class Points
{
    public static function fromHalves(int $halves): int|float
    {
        return $halves % 2 === 0 ? intdiv($halves, 2) : $halves / 2;
    }
}
