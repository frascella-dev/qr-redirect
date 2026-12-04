<?php

/**
 * The QR code as clean vector SVG, for print:
 * - squares: all data modules traced into one path (the outlines of each dark region, holes
 *   included), so there are no seams between neighbouring modules;
 * - dots: one circle per module;
 * - the three corner finders as whole shapes (a ring and a centre), square or rounded;
 * - a viewBox in modules, the margin (quiet zone) as asked, a background only when wanted.
 */

declare(strict_types=1);

namespace QrRedirect\Qr;

final class Svg
{
    /** @param array<string,mixed> $o Options::sanitize()d. */
    public static function render(Matrix $m, array $o, ?int $pixels = null): string
    {
        [$fg, $bg] = Options::paint($o);
        $margin = (int) $o['margin'];
        $span = $m->size + 2 * $margin;
        $size = $pixels !== null ? sprintf(' width="%1$d" height="%1$d"', $pixels) : '';
        $parts = [];
        // Inverted codes need their dark background: transparency is ignored then.
        if (empty($o['transparent']) || !empty($o['invert'])) {
            $parts[] = sprintf('<rect width="%1$d" height="%1$d" fill="%2$s"/>', $span, $bg);
        }
        $parts[] = sprintf('<g transform="translate(%1$d %1$d)" fill="%2$s">', $margin, $fg);
        if (($o['module_style'] ?? 'square') === 'dots') {
            $dots = '';
            for ($y = 0; $y < $m->size; $y++) {
                for ($x = 0; $x < $m->size; $x++) {
                    if ($m->dark($x, $y) && !$m->in_finder($x, $y)) {
                        $dots .= sprintf('<circle cx="%s" cy="%s" r="0.45"/>', $x + 0.5, $y + 0.5);
                    }
                }
            }
            $parts[] = $dots;
        } else {
            $parts[] = '<path d="' . self::outline($m) . '"/>';
        }
        foreach ($m->finders() as [$x, $y]) {
            $parts[] = self::finder($x, $y, ($o['finder_style'] ?? 'square') === 'rounded');
        }
        $parts[] = '</g>';
        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d"%2$s shape-rendering="geometricPrecision">%3$s</svg>',
            $span,
            $size,
            implode('', $parts)
        );
    }

    /** One finder: a 7×7 ring one module thick, and a 3×3 centre. */
    private static function finder(int $x, int $y, bool $rounded): string
    {
        if (!$rounded) {
            return sprintf(
                '<path fill-rule="evenodd" d="M%1$d %2$dh7v7h-7zM%3$d %4$dv5h5v-5z"/><rect x="%5$d" y="%6$d" width="3" height="3"/>',
                $x,
                $y,
                $x + 1,
                $y + 1,
                $x + 2,
                $y + 2
            );
        }
        return '<path fill-rule="evenodd" d="' . self::rounded_rect($x, $y, 7, 2.2) . self::rounded_rect($x + 1, $y + 1, 5, 1.3) . '"/>'
            . sprintf('<rect x="%d" y="%d" width="3" height="3" rx="0.9"/>', $x + 2, $y + 2);
    }

    private static function rounded_rect(float $x, float $y, float $s, float $r): string
    {
        $f = static fn (float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        return sprintf(
            'M%1$s %2$sh%3$sa%4$s %4$s 0 0 1 %4$s %4$sv%3$sa%4$s %4$s 0 0 1 -%4$s %4$sh-%3$sa%4$s %4$s 0 0 1 -%4$s -%4$sv-%3$sa%4$s %4$s 0 0 1 %4$s -%4$sz',
            $f($x + $r),
            $f($y),
            $f($s - 2 * $r),
            $f($r)
        );
    }

    /**
     * The outlines of the dark data modules (finders left out) as one path.
     *
     * Every edge between a dark module and a light one is an arrow with the dark side on its
     * right; following the arrows gives closed loops, clockwise around regions and
     * anticlockwise around holes, which the non-zero fill rule paints correctly. Where two
     * dark modules touch only at a corner, the walk turns right, keeping them apart.
     */
    public static function outline(Matrix $m): string
    {
        $dark = static fn (int $x, int $y): bool => $m->dark($x, $y) && !$m->in_finder($x, $y);
        /** @var array<string,list<array{0:int,1:int,2:int,3:int}>> $out edges leaving each point */
        $out = [];
        $add = static function (int $x1, int $y1, int $x2, int $y2) use (&$out): void {
            $out["$x1,$y1"][] = [$x1, $y1, $x2, $y2];
        };
        for ($y = 0; $y < $m->size; $y++) {
            for ($x = 0; $x < $m->size; $x++) {
                if (!$dark($x, $y)) {
                    continue;
                }
                if (!$dark($x, $y - 1)) {
                    $add($x, $y, $x + 1, $y);
                }
                if (!$dark($x + 1, $y)) {
                    $add($x + 1, $y, $x + 1, $y + 1);
                }
                if (!$dark($x, $y + 1)) {
                    $add($x + 1, $y + 1, $x, $y + 1);
                }
                if (!$dark($x - 1, $y)) {
                    $add($x, $y + 1, $x, $y);
                }
            }
        }

        $d = '';
        foreach (array_keys($out) as $start_key) {
            while (!empty($out[$start_key])) {
                $edge = array_shift($out[$start_key]);
                $points = [[$edge[0], $edge[1]]];
                $dir = [$edge[2] - $edge[0], $edge[3] - $edge[1]];
                [$x, $y] = [$edge[2], $edge[3]];
                $points[] = [$x, $y];
                while (true) {
                    $key = "$x,$y";
                    if (empty($out[$key])) {
                        break;
                    }
                    // Prefer a right turn, then straight on, then left.
                    $choice = 0;
                    if (count($out[$key]) > 1) {
                        $right = [-$dir[1], $dir[0]];
                        foreach ($out[$key] as $i => $e) {
                            if ([$e[2] - $e[0], $e[3] - $e[1]] === $right) {
                                $choice = $i;
                                break;
                            }
                        }
                    }
                    $next = $out[$key][$choice];
                    array_splice($out[$key], $choice, 1);
                    $dir = [$next[2] - $next[0], $next[3] - $next[1]];
                    [$x, $y] = [$next[2], $next[3]];
                    $points[] = [$x, $y];
                }
                $d .= self::loop($points);
            }
        }
        return $d;
    }

    /**
     * A closed loop of unit steps (last point = first) as M/H/V commands, one per straight
     * stretch.
     *
     * @param list<array{0:int,1:int}> $points
     */
    private static function loop(array $points): string
    {
        $n = count($points) - 1;
        $corners = [];
        for ($i = 0; $i < $n; $i++) {
            $prev = $points[($i - 1 + $n) % $n];
            $cur = $points[$i];
            $next = $points[($i + 1) % $n];
            $straight = ($prev[0] === $cur[0] && $cur[0] === $next[0]) || ($prev[1] === $cur[1] && $cur[1] === $next[1]);
            if (!$straight) {
                $corners[] = $cur;
            }
        }
        if ($corners === []) {
            return '';
        }
        $d = 'M' . $corners[0][0] . ' ' . $corners[0][1];
        $count = count($corners);
        for ($i = 1; $i < $count; $i++) {
            $d .= $corners[$i][1] === $corners[$i - 1][1] ? 'H' . $corners[$i][0] : 'V' . $corners[$i][1];
        }
        return $d . 'z';
    }
}
