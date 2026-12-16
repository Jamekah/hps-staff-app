<?php

namespace Tests\Unit;

use App\Charts\ChartTheme;
use App\Charts\SvgCharts;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The SVG chart service (ported from the Hub's E9 unit tests). A plain unit test — no Laravel
 * application and no database are booted, which is itself the proof that it is DB-free.
 */
class SvgChartsTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private function samples(?SvgCharts $charts = null): array
    {
        $charts ??= new SvgCharts;

        return [
            'trend' => $charts->trend([
                ['label' => 'S1', 'sublabel' => '10 Nov', 'value' => '64.286', 'colour' => '#58d68d', 'tooltip' => 'S1 · 64.3% · Good'],
                ['label' => 'S2', 'sublabel' => '10 Dec', 'value' => null],
                ['label' => 'S3', 'sublabel' => '10 Jan', 'value' => '92.857', 'colour' => '#1a7a4a'],
            ], ChartTheme::LIGHT, 'Total % by session', [['label' => 'Excellent', 'colour' => '#1a7a4a'], ['label' => 'Good', 'colour' => '#58d68d']]),
            'grouped' => $charts->groupedBars(['Sit & Reach', '10m Sprint'], [
                ['label' => 'S1', 'values' => [71.4, null], 'labels' => ['5/7', 'not done']],
                ['label' => 'S2', 'values' => [100, 66.7], 'labels' => ['7/7', '2/3']],
            ], ChartTheme::LIGHT, 'Score by test'),
            'bars' => $charts->bars([
                ['label' => 'Excellent', 'value' => 2, 'colour' => '#1a7a4a'],
                ['label' => 'Good', 'value' => 0, 'colour' => '#58d68d'],
                ['label' => 'Ungraded', 'value' => 1],
            ], ChartTheme::LIGHT, 'Athletes by overall grade'),
        ];
    }

    public function test_same_input_gives_byte_identical_svg_in_the_light_theme(): void
    {
        $this->assertSame($this->samples(), $this->samples());

        foreach ($this->samples() as $svg) {
            $this->assertStringContainsString('data-theme="light"', $svg);
        }
    }

    public function test_charts_are_pdf_safe(): void
    {
        $allowed = ['svg', 'g', 'rect', 'line', 'polyline', 'path', 'circle', 'text', 'title'];

        foreach ($this->samples() as $type => $svg) {
            foreach (['<style', 'class=', 'style=', 'foreignObject', 'var(', 'url(', '@import', '<image'] as $banned) {
                $this->assertStringNotContainsString($banned, $svg, "{$type} contains {$banned}");
            }
            $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="360" height="', $svg);
            $this->assertMatchesRegularExpression('/viewBox="0 0 360 \d+"/', $svg);

            preg_match_all('/<([a-zA-Z][a-zA-Z0-9]*)/', $svg, $tags);
            $this->assertSame([], array_values(array_diff(array_unique($tags[1]), $allowed)), "{$type} uses a disallowed element");

            preg_match_all('/\s(x|y|x1|y1|x2|y2|cx|cy|r|width|height|points|font-size|stroke-width)="([^"]*)"/', $svg, $geometry);
            $this->assertStringNotContainsString('%', implode(' ', $geometry[2]));

            $this->assertNotFalse(simplexml_load_string($svg));
        }
    }

    public function test_charts_use_neutral_ink_apart_from_the_grade_colours_they_are_given(): void
    {
        $ink = ['#FFFFFF', '#201E1D', '#605D5D', '#EAE7E7', '#9B9797', '#D7D3D3', '#BAB6B6', '#444141'];
        $given = ['#58D68D', '#1A7A4A'];

        foreach ($this->samples() as $type => $svg) {
            preg_match_all('/(?:fill|stroke)="(#[0-9A-Fa-f]{6})"/', $svg, $colours);
            $this->assertSame([], array_values(array_diff(array_unique(array_map('strtoupper', $colours[1])), [...$ink, ...$given])), "{$type} uses a colour outside ink");
        }
    }

    public function test_charts_stay_legible_at_375px(): void
    {
        foreach ($this->samples() as $svg) {
            preg_match_all('/font-size="(\d+(?:\.\d+)?)"/', $svg, $sizes);
            $this->assertGreaterThanOrEqual(9.0, min(array_map('floatval', $sizes[1])));
        }
    }

    public function test_charts_carry_their_data_as_text(): void
    {
        $charts = $this->samples();

        foreach (['>64.3</text>', '>92.9</text>', '>n/g</text>', '>Excellent</text>', '<title>S1 · 64.3% · Good</title>', '<polyline'] as $needle) {
            $this->assertStringContainsString($needle, $charts['trend']);
        }
        foreach (['>Sit &amp; Reach</text>', '>7/7</text>', '>not done</text>', 'data-series="1"'] as $needle) {
            $this->assertStringContainsString($needle, $charts['grouped']);
        }
        $this->assertStringContainsString('>Ungraded</text>', $charts['bars']);
        $this->assertStringContainsString('>2</text>', $charts['bars']);
    }

    public function test_text_is_escaped_and_an_unknown_theme_is_refused(): void
    {
        $svg = (new SvgCharts)->bars([['label' => '<script>alert(1)</script>', 'value' => 1]], ChartTheme::LIGHT, '"quoted" & <b>');

        $this->assertStringNotContainsString('<script>', $svg);
        $this->assertStringContainsString('&lt;script&gt;', $svg);
        $this->assertStringContainsString('aria-label="&quot;quoted&quot; &amp; &lt;b&gt;"', $svg);

        $this->expectException(InvalidArgumentException::class);
        (new SvgCharts)->bars([], 'dark');
    }

    public function test_the_pdf_renderer_names_font_files_instead_of_using_font_weight(): void
    {
        $svg = $this->samples(SvgCharts::forPdf('/fonts/DejaVuSans', '/fonts/DejaVuSans-Bold'))['trend'];

        $this->assertStringContainsString('font-family="/fonts/DejaVuSans"', $svg);
        $this->assertStringContainsString('font-family="/fonts/DejaVuSans-Bold"', $svg);
        $this->assertStringNotContainsString('font-weight', $svg);
        $this->assertStringNotContainsString('font-family="sans-serif"', $svg);
    }
}
