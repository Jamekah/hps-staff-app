<?php

namespace App\Grading\Hps;

use App\Grading\BenchmarkSetValidator;
use InvalidArgumentException;

/**
 * Converts a printed benchmark table (display ranges such as "< 1", "1–7", "≤ 9.0", "> 41")
 * into the set's shared cut points ascending the measurement axis — the CANONICAL CONVERSION
 * (Phase 2, E4):
 *
 *  - an interior cut is the lower bound shown for the next band up the axis (the schema's
 *    ".01 / next integer" offsets already encode these exactly);
 *  - the top cut — the one finite bound of the open highest band — is the adjacent closed
 *    band's shown upper bound + one step of the test's precision.
 *
 * In strict mode (the transcribed seed data) the open extreme bands must agree with those cuts
 * ("< x" means x is the cut; "≤ x" means x + step; "> x" means x + step; "≥ x" means x), so a
 * transcription slip fails loudly instead of seeding a wrong band.
 */
final class DisplayRanges
{
    /**
     * @param  array<string, string>  $displayByLabel  grade label → display range
     * @param  list<string>  $labelsUpTheAxis  the scale's labels, lowest results first
     * @return list<string> canonical cut points, one fewer than the bands
     */
    public static function cuts(array $displayByLabel, array $labelsUpTheAxis, string $step, bool $strict = true): array
    {
        $given = array_keys($displayByLabel);
        sort($given);
        $expected = $labelsUpTheAxis;
        sort($expected);

        if ($given !== $expected) {
            throw new InvalidArgumentException(sprintf('Grades %s do not match the scale (%s).', implode(', ', array_keys($displayByLabel)), implode(', ', $labelsUpTheAxis)));
        }

        $stepT = (int) BenchmarkSetValidator::toThousandths($step);
        $bands = array_map(fn (string $label) => self::parse($displayByLabel[$label], $label), $labelsUpTheAxis);
        $last = count($bands) - 1;
        $cuts = [];

        for ($i = 1; $i < $last; $i++) {
            if ($bands[$i]['op'] !== 'range') {
                throw new InvalidArgumentException(sprintf('“%s” (%s) must be a closed range such as 1–7.', $labelsUpTheAxis[$i], $displayByLabel[$labelsUpTheAxis[$i]]));
            }

            $cuts[] = $bands[$i]['a'];
        }

        $cuts[] = (int) $bands[$last - 1]['b'] + $stepT;

        if ($strict) {
            self::assertOpenEnd($bands[0], $labelsUpTheAxis[0], $cuts[0], $stepT, ['<' => 0, '≤' => $stepT]);
            self::assertOpenEnd($bands[$last], $labelsUpTheAxis[$last], $cuts[$last - 1], $stepT, ['≥' => 0, '>' => $stepT]);
        }

        return array_map(fn (int $cut) => BenchmarkSetValidator::fromThousandths($cut), $cuts);
    }

    /**
     * @return array{op: string, a: int, b: int|null}
     */
    public static function parse(string $display, string $label = ''): array
    {
        $display = trim($display);
        $number = '(-?\d+(?:\.\d+)?)';

        if (preg_match('/^(<|≤|>|≥)\s*'.$number.'$/u', $display, $match) === 1) {
            return ['op' => $match[1], 'a' => (int) BenchmarkSetValidator::toThousandths($match[2]), 'b' => null];
        }

        if (preg_match('/^'.$number.'\s*[–-]\s*'.$number.'$/u', $display, $match) === 1) {
            return ['op' => 'range', 'a' => (int) BenchmarkSetValidator::toThousandths($match[1]), 'b' => (int) BenchmarkSetValidator::toThousandths($match[2])];
        }

        throw new InvalidArgumentException(sprintf('Cannot read the range “%s”%s.', $display, $label === '' ? '' : " for “{$label}”"));
    }

    /**
     * @param  array{op: string, a: int, b: int|null}  $band
     * @param  array<string, int>  $offsets  allowed operator → how far the shown bound sits below the cut
     */
    private static function assertOpenEnd(array $band, string $label, int $cut, int $stepT, array $offsets): void
    {
        if (! array_key_exists($band['op'], $offsets)) {
            throw new InvalidArgumentException(sprintf('“%s” must be open-ended (%s x).', $label, implode(' or ', array_keys($offsets))));
        }

        if ($cut !== $band['a'] + $offsets[$band['op']]) {
            throw new InvalidArgumentException(sprintf('“%s” (%s %s) does not meet its neighbour at %s.', $label, $band['op'],
                BenchmarkSetValidator::fromThousandths($band['a']), BenchmarkSetValidator::fromThousandths($cut)));
        }
    }
}
