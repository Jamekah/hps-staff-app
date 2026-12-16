<?php

namespace App\Reports;

use App\Charts\SvgCharts;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Renders a Testing report Blade view to PDF with dompdf (ported from the Hub) — pure PHP, no
 * system binary, no browser. Remote fetching and PHP in templates stay OFF (dompdf defaults);
 * charts arrive as inline SVG data URIs and the logo as a data URI read from disk, so the
 * renderer never makes a request.
 *
 * Every report gets the shared frame: "High-Performance Sports", the HPS logo (if it loads), the
 * generation time in Port Moresby time and the comparability caveat in the footer.
 *
 * Delivery (storing on S3 behind a signed link, or streaming locally) is the controller's.
 */
class ReportPdf
{
    public const ORGANISATION = 'High-Performance Sports';

    /** Where rendered reports wait for their download on S3; pruned hourly. */
    public const STORAGE_DIRECTORY = 'testing-reports';

    /** A larger logo than this is skipped rather than embedded. */
    private const MAX_LOGO_BYTES = 2_000_000;

    private const LOGO_TYPES = ['image/png', 'image/jpeg', 'image/gif'];

    /**
     * The report colours. The Hub read these from its CSS (BrandPalette); HPS keeps a fixed set
     * instead — neutral ink, matching `ink` in tailwind.config.js. Testing has no module colour,
     * so nothing here is a hue: grade colours are passed separately and only used on grades.
     */
    public const PALETTE = [
        'ink' => '#201E1D',
        'ink-700' => '#605D5D',
        'ink-600' => '#7D7979',
        'ink-400' => '#BAB6B6',
        'ink-300' => '#D7D3D3',
        'ink-200' => '#EAE7E7',
        'paper' => '#F3F2F2',
    ];

    /**
     * dompdf holds the whole laid-out document in memory: a 40-athlete x 18-test session report
     * peaks at about 140 MB above the request's own, past PHP's default 128 MB. The limit is
     * raised for the request that renders a PDF, never lowered (see PROGRESS.md, step 4 timings).
     */
    public const MEMORY_LIMIT = '512M';

    /**
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data): string
    {
        self::ensureMemory();

        return Pdf::loadView($view, $this->frame($data))
            ->setPaper('a4')
            ->setOption([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isFontSubsettingEnabled' => true,
            ])
            ->output();
    }

    /**
     * Raise memory_limit to MEMORY_LIMIT when it is lower; leave it alone when it is higher or
     * unlimited (-1).
     */
    public static function ensureMemory(): void
    {
        $current = self::bytes((string) ini_get('memory_limit'));

        if ($current !== -1 && $current < self::bytes(self::MEMORY_LIMIT)) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }
    }

    /**
     * A php.ini size ("128M", "1G", "-1") in bytes; -1 means unlimited.
     */
    public static function bytes(string $size): int
    {
        $size = trim($size);
        if ($size === '' || $size === '-1') {
            return -1;
        }

        $number = (int) $size;

        return match (strtoupper(substr($size, -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }

    /**
     * The HTML dompdf renders from, with the same frame — so tests can read what the PDF says.
     *
     * @param  array<string, mixed>  $data
     */
    public function html(string $view, array $data): string
    {
        return view($view, $this->frame($data))->render();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function frame(array $data): array
    {
        return [
            ...$data,
            'organisation' => self::ORGANISATION,
            'logo' => self::logoDataUri(public_path('images/logo.png')),
            'generatedAt' => Carbon::now(config('app.timezone'))->format('j M Y, H:i'),
            'c' => self::PALETTE,
        ];
    }

    /**
     * An image file as a data URI, or null when it is missing, unreadable, too large or not a
     * PNG/JPEG/GIF image. Never throws: a report never fails because of its logo.
     */
    public static function logoDataUri(string $path): ?string
    {
        try {
            if (! is_file($path) || filesize($path) > self::MAX_LOGO_BYTES) {
                return null;
            }

            $bytes = file_get_contents($path);
            $info = $bytes === false || $bytes === '' ? false : @getimagesizefromstring($bytes);

            if ($info === false || ! in_array($info['mime'], self::LOGO_TYPES, true)) {
                return null;
            }

            return 'data:'.$info['mime'].';base64,'.base64_encode($bytes);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * An SVG chart as an <img> source (dompdf renders SVG images, not inline <svg> elements).
     */
    public static function svgDataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * The chart renderer for PDFs: SVG text set in dompdf's bundled DejaVu Sans files — the exact
     * paths dompdf itself uses, so the PDF embeds the font once.
     */
    public static function chartRenderer(): SvgCharts
    {
        $metrics = Pdf::getDomPDF()->getFontMetrics();

        return SvgCharts::forPdf(
            (string) $metrics->getFont('DejaVu Sans', 'normal'),
            (string) $metrics->getFont('DejaVu Sans', 'bold'),
        );
    }
}
