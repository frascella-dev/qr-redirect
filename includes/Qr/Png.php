<?php

/**
 * The QR code as a PNG (1024 px by default), drawn with GD from the same grid and options
 * as the SVG. Drawn at twice the size and scaled down, for smooth dots and corners.
 */

declare(strict_types=1);

namespace QrRedirect\Qr;

use WP_Error;

final class Png
{
    public static function available(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagepng');
    }

    /** @param array<string,mixed> $o Options::sanitize()d. */
    public static function render(Matrix $m, array $o, int $pixels = 1024): string|WP_Error
    {
        if (!self::available()) {
            return new WP_Error('qr_redirect_no_gd', __('PNG needs the GD extension of PHP, which this server does not have. Download the SVG instead.', 'qr-redirect'), ['status' => 501]);
        }
        $pixels = max(64, min(4096, $pixels));
        $big = $pixels * 2;
        $margin = (int) $o['margin'];
        $span = $m->size + 2 * $margin;
        $unit = $big / $span;
        [$fg_hex, $bg_hex] = Options::paint($o);
        $transparent = !empty($o['transparent']) && empty($o['invert']);

        $img = imagecreatetruecolor($big, $big);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $fg = self::colour($img, $fg_hex);
        $bg = $transparent ? (int) imagecolorallocatealpha($img, 255, 255, 255, 127) : self::colour($img, $bg_hex);
        imagefilledrectangle($img, 0, 0, $big - 1, $big - 1, $bg);

        $px = static fn (float $modules): int => (int) round(($modules + $margin) * $unit);
        $dots = ($o['module_style'] ?? 'square') === 'dots';
        for ($y = 0; $y < $m->size; $y++) {
            for ($x = 0; $x < $m->size; $x++) {
                if (!$m->dark($x, $y) || $m->in_finder($x, $y)) {
                    continue;
                }
                if ($dots) {
                    $d = (int) round(0.9 * $unit);
                    imagefilledellipse($img, $px($x + 0.5), $px($y + 0.5), $d, $d, $fg);
                } else {
                    imagefilledrectangle($img, $px($x), $px($y), $px($x + 1) - 1, $px($y + 1) - 1, $fg);
                }
            }
        }

        $rounded = ($o['finder_style'] ?? 'square') === 'rounded';
        foreach ($m->finders() as [$x, $y]) {
            self::rect($img, $px($x), $px($y), $px($x + 7) - 1, $px($y + 7) - 1, $rounded ? (int) round(2.2 * $unit) : 0, $fg);
            self::rect($img, $px($x + 1), $px($y + 1), $px($x + 6) - 1, $px($y + 6) - 1, $rounded ? (int) round(1.3 * $unit) : 0, $bg);
            self::rect($img, $px($x + 2), $px($y + 2), $px($x + 5) - 1, $px($y + 5) - 1, $rounded ? (int) round(0.9 * $unit) : 0, $fg);
        }

        $out = imagecreatetruecolor($pixels, $pixels);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $pixels, $pixels, $big, $big);
        ob_start();
        imagepng($out, null, 9);
        $png = (string) ob_get_clean();
        return $png;
    }

    /** A filled rectangle, with round corners of radius $r when $r > 0. */
    private static function rect(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, int $colour): void
    {
        if ($r <= 0) {
            imagefilledrectangle($img, $x1, $y1, $x2, $y2, $colour);
            return;
        }
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $colour);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $colour);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, 2 * $r, 2 * $r, $colour);
        }
    }

    private static function colour(\GdImage $img, string $hex): int
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        return (int) imagecolorallocate($img, (int) $r, (int) $g, (int) $b);
    }
}
