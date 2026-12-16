<?php

namespace App\Charts;

use InvalidArgumentException;

/**
 * Colours for the charts (ported from the Hub). HPS draws charts in the light theme only — the
 * app has no dark mode — and in neutral ink: Testing has no module colour. Grade colours come
 * from the grade vocabulary and are only ever used on grades and benchmark bands, each with its
 * grade name beside it. Values are plain hex because the SVG carries them as presentation
 * attributes (no CSS variables inside a chart); they match `ink` in tailwind.config.js.
 *
 * Series colours run newest-first: the most recent session is darkest ink, older ones lighter.
 */
final class ChartTheme
{
    public const LIGHT = 'light';

    /**
     * @param  list<string>  $series
     */
    private function __construct(
        public readonly string $name,
        public readonly string $background,
        public readonly string $text,
        public readonly string $muted,
        public readonly string $grid,
        public readonly string $axis,
        public readonly string $primary,
        public readonly array $series,
    ) {
        //
    }

    public static function make(string $theme): self
    {
        return match ($theme) {
            self::LIGHT => new self(
                name: self::LIGHT,
                background: '#FFFFFF',
                text: '#201E1D',    // ink
                muted: '#605D5D',   // ink-700
                grid: '#EAE7E7',    // ink-200
                axis: '#9B9797',    // ink-500
                primary: '#201E1D', // ink
                series: ['#201E1D', '#9B9797', '#D7D3D3', '#605D5D', '#BAB6B6', '#444141'],
            ),
            default => throw new InvalidArgumentException("Unknown chart theme [{$theme}]."),
        };
    }

    /**
     * The colour of series $index of $count (newest = the last index = the first colour).
     */
    public function seriesColour(int $index, int $count): string
    {
        return $this->series[($count - 1 - $index) % count($this->series)];
    }
}
