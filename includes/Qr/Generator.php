<?php

/**
 * From a link to a grid of modules, with chillerlan/php-qrcode (MIT, prefixed in lib/).
 *
 * The address is encoded in upper case when asked: HTTPS://EXAMPLE.COM/QR uses only
 * characters of the QR alphanumeric mode (5.5 bits each instead of 8), so the grid is often
 * one version smaller. Phones open it the same: scheme and host ignore case, and the
 * redirect matches slugs (and the prefix) ignoring case too. A ?src=… is added as a byte
 * segment after it, in lower case.
 */

declare(strict_types=1);

namespace QrRedirect\Qr;

use QrRedirect\Links\Links;
use QrRedirect\Vendor\chillerlan\QRCode\Common\EccLevel;
use QrRedirect\Vendor\chillerlan\QRCode\Data\AlphaNum;
use QrRedirect\Vendor\chillerlan\QRCode\Data\Byte;
use QrRedirect\Vendor\chillerlan\QRCode\QRCode;
use QrRedirect\Vendor\chillerlan\QRCode\QROptions;

final class Generator
{
    private const ECC = ['L' => EccLevel::L, 'M' => EccLevel::M, 'Q' => EccLevel::Q, 'H' => EccLevel::H];

    /**
     * What the code holds, as segments: [alphanumeric part, byte part].
     *
     * @param array<string,mixed> $o
     * @return array{0:string,1:string}
     */
    public static function segments(string $slug, array $o): array
    {
        $url = Links::short_url($slug);
        $src = (string) ($o['src'] ?? '');
        $query = $src !== '' ? '?src=' . $src : '';
        if (!empty($o['uppercase'])) {
            $upper = strtoupper($url);
            if (AlphaNum::validateString($upper)) {
                return [$upper, $query];
            }
        }
        return ['', $url . $query];
    }

    /** The text a phone reads from the code. */
    public static function text(string $slug, array $o): string
    {
        return implode('', self::segments($slug, $o));
    }

    /** @param array<string,mixed> $o */
    public static function matrix(string $slug, array $o): Matrix
    {
        [$alnum, $bytes] = self::segments($slug, $o);
        return self::encode($alnum, $bytes, (string) ($o['ecc'] ?? 'Q'));
    }

    public static function encode(string $alnum, string $bytes, string $ecc = 'Q'): Matrix
    {
        $qr = new QRCode(new QROptions([
            'eccLevel' => self::ECC[$ecc] ?? EccLevel::Q,
            'addQuietzone' => false,
        ]));
        if ($alnum !== '') {
            $qr->addSegment(new AlphaNum($alnum));
        }
        if ($bytes !== '') {
            $qr->addSegment(new Byte($bytes));
        }
        $matrix = $qr->getQRMatrix();
        return new Matrix($matrix->getMatrix(true), (int) $matrix->getVersion()?->getVersionNumber());
    }

    /**
     * What the editor shows beside the preview: the grid, the mode, the alternative.
     *
     * @param array<string,mixed> $o
     * @return array<string,mixed>
     */
    public static function describe(string $slug, array $o): array
    {
        $matrix = self::matrix($slug, $o);
        [$alnum] = self::segments($slug, $o);
        $other = self::matrix($slug, ['uppercase' => empty($o['uppercase'])] + $o);
        [$fg, $bg] = Options::paint($o);
        $span = $matrix->size + 2 * (int) $o['margin'];
        $module_mm = (float) $o['size_mm'] / $span;
        return [
            'text' => self::text($slug, $o),
            'version' => $matrix->version,
            'modules' => $matrix->size,
            'mode' => $alnum !== '' ? 'alphanumeric' : 'byte',
            'recovery' => Options::RECOVERY[$o['ecc']] ?? 25,
            'other_modules' => $other->size,
            'module_mm' => round($module_mm, 2),
            'too_small' => $module_mm < 0.4,
            'contrast' => round(Options::contrast($fg, $o['transparent'] ? '#ffffff' : $bg), 2),
        ];
    }
}
