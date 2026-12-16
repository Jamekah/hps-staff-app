<?php

namespace App\Charts;

/**
 * Server-rendered SVG charts (ported from the Hub): ONE chart layer for the pages and the PDF.
 *
 * Pure and deterministic — it takes prepared data (no database, no clock, no randomness), so
 * the same input always gives byte-identical SVG.
 *
 * PDF-SAFE by construction, because the PDF engine's SVG support is limited:
 *  - only <svg>, <g>, <rect>, <line>, <polyline>, <circle>, <text> and <title>;
 *  - styling by presentation attributes only (fill, stroke, font-size, text-anchor …) — no
 *    <style>, no class, no CSS variables, no foreignObject, no web fonts;
 *  - explicit width/height + viewBox, absolute coordinates, no percentages.
 * The web page scales/themes/animates the chart from OUTSIDE (wrapper CSS, Alpine); the
 * data-* attributes on marks are hooks for that and are ignored by the PDF engine.
 *
 * Text uses font-family "sans-serif" on the web. The PDF engine cannot resolve font NAMES in
 * an SVG (its text would silently take whatever font the page used last), so the PDF variant
 * names the engine's bundled font files instead — forPdf(), see App\Reports\ReportPdf. Those
 * are local font files, not web fonts.
 */
final class SvgCharts
{
    public const WIDTH = 360;

    /**
     * @param  string  $font  font-family for all text
     * @param  string|null  $boldFont  a separate font-family for bold text (instead of font-weight)
     */
    public function __construct(
        private readonly string $font = 'sans-serif',
        private readonly ?string $boldFont = null,
    ) {
        //
    }

    /**
     * A renderer for the PDF engine: text set in the given font files (paths without extension).
     */
    public static function forPdf(string $regularFont, string $boldFont): self
    {
        return new self($regularFont, $boldFont);
    }

    /**
     * A line/trend chart on a 0–100 % axis — e.g. an athlete's Total % across sessions.
     * Points with a null value (ungraded) are marked on the baseline and skipped by the line.
     *
     * @param  list<array{label: string, sublabel?: string|null, value: float|int|string|null, colour?: string|null, tooltip?: string|null}>  $points
     * @param  list<array{label: string, colour: string}>  $legend  e.g. the grades the points are coloured by
     */
    public function trend(array $points, string $theme = ChartTheme::LIGHT, string $label = '', array $legend = []): string
    {
        $t = ChartTheme::make($theme);
        $w = self::WIDTH;
        [$left, $right, $top, $bottom] = [38, $w - 14, 22, 172];
        $out = [];

        foreach ([0, 25, 50, 75, 100] as $tick) {
            $y = $this->y($tick, $top, $bottom);
            $out[] = $this->line($left, $y, $right, $y, $tick === 0 ? $t->axis : $t->grid);
            $out[] = $this->text($left - 6, $y + 3.5, $tick.'%', $t->muted, 10, 'end');
        }

        $count = count($points);
        $xs = [];
        foreach (array_keys($points) as $i) {
            $xs[$i] = $count === 1 ? ($left + $right) / 2 : $left + 16 + $i * (($right - $left - 32) / ($count - 1));
        }

        // The line joins graded points in order (an ungraded session is skipped, as progression does).
        $coords = [];
        foreach ($points as $i => $point) {
            if ($point['value'] !== null) {
                $coords[] = $this->n($xs[$i]).','.$this->n($this->y((float) $point['value'], $top, $bottom));
            }
        }
        if (count($coords) > 1) {
            $out[] = '<polyline points="'.implode(' ', $coords).'" fill="none" stroke="'.$t->primary.'" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
        }

        foreach ($points as $i => $point) {
            $x = $xs[$i];
            $tooltip = $point['tooltip'] ?? $point['label'];
            $out[] = $this->text($x, $bottom + 16, $point['label'], $t->muted, 10, 'middle');

            if (($point['sublabel'] ?? null) !== null) {
                $out[] = $this->text($x, $bottom + 28, (string) $point['sublabel'], $t->muted, 9, 'middle');
            }

            if ($point['value'] === null) {
                $out[] = $this->group($tooltip, '<circle cx="'.$this->n($x).'" cy="'.$this->n($bottom).'" r="4" fill="'.$t->background.'" stroke="'.$t->axis.'" stroke-width="1.5"/>'
                    .$this->text($x, $bottom - 9, 'n/g', $t->muted, 9, 'middle'));

                continue;
            }

            $value = (float) $point['value'];
            $y = $this->y($value, $top, $bottom);
            $out[] = $this->group($tooltip, '<circle cx="'.$this->n($x).'" cy="'.$this->n($y).'" r="5.5" fill="'.($point['colour'] ?? $t->primary).'" stroke="'.$t->background.'" stroke-width="2"/>'
                .$this->text($x, $y - 10, $this->n($value), $t->text, 10, 'middle', true));
        }

        $height = $bottom + 36;
        if ($legend !== []) {
            [$legendSvg, $legendHeight] = $this->legend($legend, $t, 8, $height);
            $out[] = $legendSvg;
            $height += $legendHeight + 4;
        }

        return $this->svg($t, $w, $height, $label, $out);
    }

    /**
     * Horizontal grouped bars on a 0–100 axis — e.g. per-test score (as % of the test's
     * maximum) for each session. One group per category; one bar per series in each group.
     * Horizontal so long test names stay legible at phone width.
     *
     * @param  list<string>  $categories
     * @param  list<array{label: string, values: list<float|int|string|null>, labels?: list<string|null>, tooltips?: list<string|null>}>  $series  oldest first
     */
    public function groupedBars(array $categories, array $series, string $theme = ChartTheme::LIGHT, string $label = ''): string
    {
        $t = ChartTheme::make($theme);
        $w = self::WIDTH;
        [$left, $span] = [8, $w - 8 - 8 - 46];
        $seriesCount = count($series);
        $out = [];

        [$legendSvg, $legendHeight] = $this->legend(
            array_map(fn (array $one, int $i) => ['label' => $one['label'], 'colour' => $t->seriesColour($i, $seriesCount)], $series, array_keys($series)),
            $t, $left, 4,
        );
        $out[] = $legendSvg;
        $y = $legendHeight + 12;

        foreach ($categories as $c => $category) {
            $out[] = $this->text($left, $y + 10, $this->fit($category, $w - 2 * $left, 11), $t->text, 11, 'start', true);
            $y += 16;
            $groupTop = $y;
            $groupBottom = $y + $seriesCount * 13 - 3;

            foreach ([0, 50, 100] as $tick) {
                $x = $left + $span * $tick / 100;
                $out[] = $this->line($x, $groupTop - 2, $x, $groupBottom + 2, $tick === 0 ? $t->axis : $t->grid);
            }

            foreach ($series as $s => $one) {
                $value = $one['values'][$c] ?? null;
                $valueLabel = $one['labels'][$c] ?? null;
                $tooltip = $one['tooltips'][$c] ?? $one['label'].' · '.$category;
                $colour = $t->seriesColour($s, $seriesCount);

                if ($value === null) {
                    $body = $this->text($left + 4, $y + 8.5, $valueLabel ?? 'not done', $t->muted, 9);
                } else {
                    $barWidth = max(1.5, $span * min(100, max(0, (float) $value)) / 100);
                    $body = '<rect x="'.$left.'" y="'.$this->n($y).'" width="'.$this->n($barWidth).'" height="10" rx="2" fill="'.$colour.'"/>'
                        .($valueLabel === null ? '' : $this->text($left + $barWidth + 4, $y + 8.5, $valueLabel, $t->muted, 9));
                }

                $out[] = $this->group($tooltip, $body, ['data-series' => (string) $s]);
                $y += 13;
            }

            $y += 10;
        }

        return $this->svg($t, $w, (int) ceil($y), $label, $out);
    }

    /**
     * Horizontal bars with labels — e.g. how many athletes fell in each overall grade in one
     * session. Bars take their own colour (grade colours), so the labels are the legend.
     *
     * @param  list<array{label: string, value: int|float, colour?: string|null, tooltip?: string|null, attributes?: array<string, string>}>  $bars  attributes: extra hooks on the mark (web only)
     */
    public function bars(array $bars, string $theme = ChartTheme::LIGHT, string $label = ''): string
    {
        $t = ChartTheme::make($theme);
        $w = self::WIDTH;
        [$labelWidth, $barLeft] = [98, 108];
        $span = $w - $barLeft - 34;
        $max = max(1, ...array_map(fn (array $bar) => (float) $bar['value'], $bars ?: [['value' => 0]]));
        $out = [];
        $y = 8;

        $out[] = $this->line($barLeft, $y - 2, $barLeft, $y + count($bars) * 24 - 2, $t->axis);

        foreach ($bars as $bar) {
            $value = (float) $bar['value'];
            $barWidth = $value > 0 ? max(2, $span * $value / $max) : 0;
            $body = $this->text(8, $y + 12, $this->fit($bar['label'], $labelWidth, 10), $t->text, 10)
                .($barWidth > 0 ? '<rect x="'.$barLeft.'" y="'.$y.'" width="'.$this->n($barWidth).'" height="16" rx="2" fill="'.($bar['colour'] ?? $t->primary).'"/>' : '')
                .$this->text($barLeft + $barWidth + 5, $y + 12, $this->n($value), $t->text, 10, 'start', true);

            $out[] = $this->group($bar['tooltip'] ?? $bar['label'].': '.$this->n($value), $body, $bar['attributes'] ?? []);
            $y += 24;
        }

        return $this->svg($t, $w, $y + 6, $label, $out);
    }

    /**
     * Vertical columns for one test across a group of athletes, on the test's own value axis.
     * The benchmark bands are coloured stripes behind the columns (each column's grade reads off
     * the background), athlete names run slanted along the bottom and the legend sits below.
     * One column per series in each group (e.g. Left / Right for a bilateral test).
     *
     * Web only for now: the slanted names use a rotate() transform, which the PDF engine has
     * not been checked with.
     *
     * @param  list<array{label: string, values: list<float|null>, labels: list<string|null>, tooltip: string}>  $groups  one per athlete, in display order
     * @param  list<string>  $series  one name per value in each group
     * @param  list<array{label: string, lo: float|null, hi: float|null, colour: string}>  $bands  null = open-ended; legend order
     * @param  array{min: float, max: float, ticks: list<array{value: float, label: string}>}  $axis
     */
    public function bandedColumns(array $groups, array $series, array $bands, array $axis, string $theme = ChartTheme::LIGHT, string $label = '', string $unit = ''): string
    {
        $t = ChartTheme::make($theme);
        $seriesCount = max(1, count($series));
        [$left, $top, $plotHeight] = [50, 12, 240];
        $bottom = $top + $plotHeight;
        // At least 30 px per athlete (40 with two sides); a few athletes spread out, up to 90 px each.
        $minColumn = $seriesCount > 1 ? 40 : 30;
        $w = max(560, (int) ceil($left + count($groups) * $minColumn + 14));
        $right = $w - 14;
        $column = min(90, ($right - $left) / max(1, count($groups)));
        [$min, $max] = [(float) $axis['min'], (float) $axis['max']];
        $span = max(0.000001, $max - $min);
        $y = fn (float $value): float => $bottom - (min($max, max($min, $value)) - $min) / $span * $plotHeight;
        $bandOpacity = '0.5';
        $onBar = '#FFFFFF';
        $out = [];

        foreach ($bands as $band) {
            [$y1, $y2] = [$y($band['hi'] ?? $max), $y($band['lo'] ?? $min)];

            if ($y2 - $y1 > 0.1) {
                $out[] = '<rect x="'.$left.'" y="'.$this->n($y1).'" width="'.$this->n($right - $left).'" height="'.$this->n($y2 - $y1).'" fill="'.$band['colour'].'" fill-opacity="'.$bandOpacity.'"/>';
            }
        }

        foreach ($axis['ticks'] as $tick) {
            $tickY = $y((float) $tick['value']);
            $out[] = $this->line($left, $tickY, $right, $tickY, $tick['value'] == $min ? $t->axis : $t->grid);
            $out[] = $this->text($left - 6, $tickY + 3.5, $tick['label'], $t->muted, 10, 'end');
        }
        $out[] = $this->line($left, $top, $left, $bottom, $t->axis);

        if ($unit !== '') {
            $out[] = $this->text(12, ($top + $bottom) / 2, $unit, $t->muted, 10, 'middle', false, -90);
        }

        $barWidth = min(36, $column * 0.72 / $seriesCount);
        $offset = ($right - $left - $column * count($groups)) / 2; // centre the columns when they don't fill the width
        $valueSize = $seriesCount > 1 ? 9 : 10;
        $longestName = 0.0;

        foreach ($groups as $g => $group) {
            $x0 = $left + $offset + $g * $column + ($column - $barWidth * $seriesCount) / 2;
            $body = '';

            foreach ($group['values'] as $s => $value) {
                $x = $x0 + $s * $barWidth;
                $centre = $x + $barWidth / 2;

                if ($value === null) {
                    $body .= $this->text($centre, $bottom - 4, '–', $t->muted, 10, 'middle');

                    continue;
                }

                $barTop = $y((float) $value);
                $height = max(1.5, $bottom - $barTop);
                $valueLabel = $group['labels'][$s] ?? $this->n((float) $value);
                $body .= '<rect x="'.$this->n($x + 0.5).'" y="'.$this->n($bottom - $height).'" width="'.$this->n($barWidth - 1).'" height="'.$this->n($height).'" rx="1.5" fill="'.$t->series[$s % count($t->series)].'"/>';
                $inside = $height >= 18 && $this->textWidth($valueLabel, $valueSize) <= $barWidth + 6;
                $body .= $inside
                    ? $this->text($centre, $bottom - $height + 13, $valueLabel, $onBar, $valueSize, 'middle', true)
                    : $this->text($centre, $bottom - $height - 4, $valueLabel, $t->text, $valueSize, 'middle', true);
            }

            $out[] = $this->group($group['tooltip'], $body);

            $name = $this->fit($group['label'], 110, 10);
            $longestName = max($longestName, $this->textWidth($name, 10));
            $nameX = $left + $offset + $g * $column + $column / 2 + 3;
            $out[] = $this->text($nameX, $bottom + 12, $name, $t->text, 10, 'end', false, -45);
        }

        $height = $bottom + (int) ceil($longestName * 0.71) + 24;

        $legend = array_merge(
            array_map(fn (array $band) => ['label' => $band['label'], 'colour' => $band['colour'], 'opacity' => $bandOpacity], $bands),
            array_map(fn (string $name, int $s) => ['label' => $name, 'colour' => $t->series[$s % count($t->series)]], $series, array_keys($series)),
        );
        [$legendSvg, $legendHeight] = $this->legend($legend, $t, $left, $height, $w);
        $out[] = $legendSvg;

        return $this->svg($t, $w, $height + $legendHeight + 10, $label, $out);
    }

    /**
     * Legend swatches flowing left to right, wrapping at the chart width.
     *
     * @param  list<array{label: string, colour: string, opacity?: string}>  $items
     * @param  int|null  $width  the chart width to wrap at (default: self::WIDTH)
     * @return array{0: string, 1: int} the markup and its height
     */
    private function legend(array $items, ChartTheme $t, float $x0, float $y0, ?int $width = null): array
    {
        if ($items === []) {
            return ['', 0];
        }

        $out = [];
        [$x, $y] = [$x0, $y0];
        $width ??= self::WIDTH;

        foreach ($items as $item) {
            $itemWidth = 14 + $this->textWidth($item['label'], 10) + 12;

            if ($x > $x0 && $x + $itemWidth > $width - 8) {
                [$x, $y] = [$x0, $y + 16];
            }

            $out[] = '<rect x="'.$this->n($x).'" y="'.$this->n($y + 1).'" width="10" height="10" rx="2" fill="'.$item['colour'].'"'.(isset($item['opacity']) ? ' fill-opacity="'.$item['opacity'].'"' : '').'/>'
                .$this->text($x + 14, $y + 10, $item['label'], $t->muted, 10);
            $x += $itemWidth;
        }

        return [implode('', $out), (int) ($y - $y0 + 14)];
    }

    /**
     * @param  list<string>  $body
     */
    private function svg(ChartTheme $t, int $width, int $height, string $label, array $body): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'" role="img" aria-label="'.$this->e($label).'" data-theme="'.$t->name.'">'
            .'<title>'.$this->e($label).'</title>'
            .'<rect x="0" y="0" width="'.$width.'" height="'.$height.'" fill="'.$t->background.'"/>'
            .implode('', $body)
            .'</svg>';
    }

    /**
     * A mark with a native tooltip (<title>) and a data-value hook for the page.
     *
     * @param  array<string, string>  $attributes
     */
    private function group(string $tooltip, string $body, array $attributes = []): string
    {
        $extra = '';
        foreach ($attributes as $name => $value) {
            $extra .= ' '.$name.'="'.$this->e($value).'"';
        }

        return '<g data-mark="1" data-value="'.$this->e($tooltip).'"'.$extra.'><title>'.$this->e($tooltip).'</title>'.$body.'</g>';
    }

    private function line(float $x1, float $y1, float $x2, float $y2, string $colour): string
    {
        return '<line x1="'.$this->n($x1).'" y1="'.$this->n($y1).'" x2="'.$this->n($x2).'" y2="'.$this->n($y2).'" stroke="'.$colour.'" stroke-width="1"/>';
    }

    private function text(float $x, float $y, string $text, string $colour, int $size, string $anchor = 'start', bool $bold = false, int $rotate = 0): string
    {
        $family = $bold && $this->boldFont !== null ? $this->boldFont : $this->font;

        return '<text x="'.$this->n($x).'" y="'.$this->n($y).'" fill="'.$colour.'" font-family="'.$this->e($family).'" font-size="'.$size.'"'
            .($rotate === 0 ? '' : ' transform="rotate('.$rotate.' '.$this->n($x).' '.$this->n($y).')"')
            .($anchor === 'start' ? '' : ' text-anchor="'.$anchor.'"')
            .($bold && $this->boldFont === null ? ' font-weight="bold"' : '')
            .'>'.$this->e($text).'</text>';
    }

    private function y(float $value, float $top, float $bottom): float
    {
        return $bottom - (min(100, max(0, $value)) / 100) * ($bottom - $top);
    }

    /**
     * Shorten text to fit a width (an estimate — character widths are not measured).
     */
    private function fit(string $text, float $width, int $size): string
    {
        if ($this->textWidth($text, $size) <= $width) {
            return $text;
        }

        $chars = max(1, (int) floor($width / ($size * 0.56)) - 3);

        return rtrim(mb_substr($text, 0, $chars)).'...';
    }

    private function textWidth(string $text, int $size): float
    {
        return mb_strlen($text) * $size * 0.56;
    }

    /**
     * A coordinate or value with at most one decimal place, never "-0".
     */
    private function n(float $value): string
    {
        $formatted = rtrim(rtrim(sprintf('%.1f', round($value, 1)), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
