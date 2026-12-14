<?php

/**
 * How a link's QR code looks: error correction, upper-case address, ?src=, module and
 * corner style, colours, margin, print size. Saved with the link; every field has a default.
 */

declare(strict_types=1);

namespace QrRedirect\Qr;

final class Options
{
    /** Share of the code that can be damaged and still be read, by level. */
    public const RECOVERY = ['L' => 7, 'M' => 15, 'Q' => 25, 'H' => 30];

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'ecc' => 'Q',
            // HTTPS://EXAMPLE.COM/QR fits the alphanumeric mode: a smaller grid.
            'uppercase' => true,
            'src' => '',
            'module_style' => 'square',
            'finder_style' => 'square',
            'fg' => '#000000',
            'bg' => '#ffffff',
            'invert' => false,
            'transparent' => false,
            'margin' => 4,
            'size_mm' => 25,
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function sanitize(array $input): array
    {
        $d = self::defaults();
        $bool = static fn (string $k): bool => array_key_exists($k, $input) ? (bool) filter_var($input[$k], FILTER_VALIDATE_BOOLEAN) : (bool) $d[$k];
        $ecc = strtoupper((string) ($input['ecc'] ?? $d['ecc']));
        $colour = static function (string $k) use ($input, $d): string {
            $value = sanitize_hex_color((string) ($input[$k] ?? ''));
            return $value ? strtolower(strlen($value) === 4 ? '#' . str_repeat($value[1], 2) . str_repeat($value[2], 2) . str_repeat($value[3], 2) : $value) : (string) $d[$k];
        };
        return [
            'ecc' => array_key_exists($ecc, self::RECOVERY) ? $ecc : $d['ecc'],
            'uppercase' => $bool('uppercase'),
            'src' => substr((string) preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($input['src'] ?? ''))), 0, 40),
            'module_style' => in_array($input['module_style'] ?? null, ['square', 'dots'], true) ? $input['module_style'] : $d['module_style'],
            'finder_style' => in_array($input['finder_style'] ?? null, ['square', 'rounded'], true) ? $input['finder_style'] : $d['finder_style'],
            'fg' => $colour('fg'),
            'bg' => $colour('bg'),
            'invert' => $bool('invert'),
            'transparent' => $bool('transparent'),
            'margin' => isset($input['margin']) && is_numeric($input['margin']) ? max(0, min(16, (int) $input['margin'])) : $d['margin'],
            'size_mm' => isset($input['size_mm']) && is_numeric($input['size_mm']) ? max(5.0, min(2000.0, round((float) $input['size_mm'], 1))) : $d['size_mm'],
        ];
    }

    /**
     * The colours actually painted: [dark modules, background]. Inverted swaps them.
     *
     * @param array<string,mixed> $o
     * @return array{0:string,1:string}
     */
    public static function paint(array $o): array
    {
        return $o['invert'] ? [(string) $o['bg'], (string) $o['fg']] : [(string) $o['fg'], (string) $o['bg']];
    }

    /** WCAG contrast ratio between two #rrggbb colours (1 to 21). */
    public static function contrast(string $a, string $b): float
    {
        $lum = static function (string $hex): float {
            $c = array_map(static fn (string $p): float => hexdec($p) / 255, str_split(ltrim($hex, '#'), 2));
            $c = array_map(static fn (float $v): float => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$l1, $l2] = [$lum($a), $lum($b)];
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }
}
