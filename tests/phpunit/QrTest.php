<?php

declare(strict_types=1);

namespace QrRedirect\Tests;

use QrRedirect\Qr\Generator;
use QrRedirect\Qr\Matrix;
use QrRedirect\Qr\Options;
use QrRedirect\Qr\Png;
use QrRedirect\Qr\Svg;
use Zxing\QrReader;

/**
 * Every QR code made here is read back by a decoder (khanamiryan/qrcode-detector-decoder, a
 * PHP port of ZXing, independent of the library that encodes) and must give exactly the
 * address expected — every error correction, module and corner style, inverted or not.
 */
final class QrTest extends TestCase
{
    /** @return \Generator<string,array{0:string,1:string,2:string,3:bool,4:bool}> */
    public static function combinations(): \Generator
    {
        foreach (['L', 'M', 'Q', 'H'] as $ecc) {
            foreach ([['square', 'square'], ['dots', 'rounded'], ['square', 'rounded'], ['dots', 'square']] as [$modules, $finder]) {
                foreach ([false, true] as $invert) {
                    foreach ([true, false] as $upper) {
                        yield "$ecc $modules/$finder" . ($invert ? ' inverted' : '') . ($upper ? ' upper' : ' lower') => [$ecc, $modules, $finder, $invert, $upper];
                    }
                }
            }
        }
    }

    /**
     * What a scanner reads. Inverted codes are read the way scanning apps with "try
     * inverted" read them (ZXing's TRY_HARDER + inverted pass): the image, then its negative.
     */
    private function decode(string $png, bool $invert): string
    {
        $image = imagecreatefromstring($png);
        $this->assertNotFalse($image);
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        if ($invert) {
            imagefilter($flat, IMG_FILTER_NEGATE);
        }
        // Through GD: this container's Imagick cannot read PNG.
        $text = (new QrReader($flat, QrReader::SOURCE_TYPE_RESOURCE, false))->text();
        return is_string($text) ? $text : '';
    }

    /** @dataProvider combinations */
    public function test_every_code_reads_back_as_the_link(string $ecc, string $modules, string $finder, bool $invert, bool $upper): void
    {
        if (!Png::available()) {
            $this->markTestSkipped('GD is needed to read codes back.');
        }
        update_option('home', 'https://frascella.dev');
        $options = Options::sanitize(['ecc' => $ecc, 'module_style' => $modules, 'finder_style' => $finder, 'invert' => $invert, 'uppercase' => $upper, 'src' => $upper ? '' : 'card']);
        $expected = $upper ? 'HTTPS://FRASCELLA.DEV/QR' : 'https://frascella.dev/qr?src=card';
        $this->assertSame($expected, Generator::text('qr', $options));

        $matrix = Generator::matrix('qr', $options);
        $png = Png::render($matrix, $options, 600);
        $this->assertIsString($png);
        $this->assertSame($expected, $this->decode($png, $invert));

        // The SVG draws exactly the same grid.
        $this->assertSvgDrawsTheMatrix(Svg::render($matrix, $options), $matrix, $options);

        // And, where Imagick can rasterise SVG, it reads back too.
        if (class_exists(\Imagick::class) && \Imagick::queryFormats('SVG') !== [] && \Imagick::queryFormats('PNG') !== []) {
            $im = new \Imagick();
            $im->setResolution(300, 300);
            $im->readImageBlob(Svg::render($matrix, $options, 600));
            $im->setImageFormat('png');
            $this->assertSame($expected, $this->decode($im->getImageBlob(), $invert), 'SVG');
        }
    }

    public function test_upper_case_with_src_mixes_two_segments(): void
    {
        update_option('home', 'https://frascella.dev');
        $options = Options::sanitize(['uppercase' => true, 'src' => 'card']);
        $this->assertSame(['HTTPS://FRASCELLA.DEV/QR', '?src=card'], Generator::segments('qr', $options));
        $png = Png::render(Generator::matrix('qr', $options), $options);
        $this->assertSame('HTTPS://FRASCELLA.DEV/QR?src=card', $this->decode((string) $png, false));
    }

    public function test_upper_case_makes_a_smaller_grid_for_the_business_card(): void
    {
        update_option('home', 'https://frascella.dev');
        $upper = Generator::describe('qr', Options::sanitize(['ecc' => 'H', 'uppercase' => true]));
        $this->assertLessThanOrEqual($upper['other_modules'], $upper['modules']);
        $this->assertSame('alphanumeric', $upper['mode']);
        $this->assertSame(30, $upper['recovery']);
    }

    public function test_print_checks(): void
    {
        $meta = Generator::describe('qr', Options::sanitize(['size_mm' => 10, 'margin' => 4]));
        $this->assertTrue($meta['too_small']);
        $this->assertLessThan(0.4, $meta['module_mm']);
        $this->assertFalse(Generator::describe('qr', Options::sanitize(['size_mm' => 30]))['too_small']);
        $this->assertEqualsWithDelta(21.0, Options::contrast('#000000', '#ffffff'), 0.01);
        $this->assertLessThan(2, Options::contrast('#777777', '#999999'));
    }

    public function test_svg_is_clean_vector(): void
    {
        $options = Options::sanitize(['margin' => 4]);
        $matrix = Generator::matrix('qr', $options);
        $svg = Svg::render($matrix, $options);
        $span = $matrix->size + 8;
        $this->assertStringContainsString(sprintf('viewBox="0 0 %1$d %1$d"', $span), $svg);
        $this->assertSame(1, substr_count($svg, '<path d='), 'All data modules in one path.');
        $this->assertStringNotContainsString('<circle', $svg);
        $this->assertStringNotContainsString('<image', $svg);

        $none = Svg::render($matrix, Options::sanitize(['margin' => 0, 'transparent' => true]));
        $this->assertStringContainsString(sprintf('viewBox="0 0 %1$d %1$d"', $matrix->size), $none, 'No border unless asked.');
        $this->assertStringNotContainsString('<rect width=', $none, 'No background when transparent.');

        $dots = Svg::render($matrix, Options::sanitize(['module_style' => 'dots', 'finder_style' => 'rounded']));
        $this->assertGreaterThan(50, substr_count($dots, '<circle'));
        $this->assertStringContainsString(' 0 0 1 ', $dots, 'Rounded corners are arcs.');
        $this->assertSame(1, simplexml_load_string($dots) !== false ? 1 : 0, 'Well-formed XML.');
    }

    /**
     * Rasterises the SVG path by hand (non-zero winding at each module's centre) and compares
     * it with the matrix: the outline tracing must neither lose nor add a module.
     *
     * @param array<string,mixed> $options
     */
    private function assertSvgDrawsTheMatrix(string $svg, Matrix $matrix, array $options): void
    {
        if (($options['module_style'] ?? 'square') === 'dots') {
            $count = 0;
            for ($y = 0; $y < $matrix->size; $y++) {
                for ($x = 0; $x < $matrix->size; $x++) {
                    if ($matrix->dark($x, $y) && !$matrix->in_finder($x, $y)) {
                        $count++;
                        $this->assertStringContainsString(sprintf('cx="%s" cy="%s"', $x + 0.5, $y + 0.5), $svg);
                    }
                }
            }
            $this->assertSame($count, substr_count($svg, '<circle'));
            return;
        }
        $this->assertSame(1, preg_match('/<path d="([^"]+)"/', $svg, $m));
        $loops = [];
        foreach (array_filter(explode('z', $m[1])) as $loop) {
            preg_match_all('/([MHV])(-?\d+)(?: (-?\d+))?/', $loop, $parts, PREG_SET_ORDER);
            $points = [];
            [$cx, $cy] = [0, 0];
            foreach ($parts as $p) {
                if ($p[1] === 'M') {
                    [$cx, $cy] = [(int) $p[2], (int) $p[3]];
                } elseif ($p[1] === 'H') {
                    $cx = (int) $p[2];
                } else {
                    $cy = (int) $p[2];
                }
                $points[] = [$cx, $cy];
            }
            $loops[] = $points;
        }
        for ($y = 0; $y < $matrix->size; $y++) {
            for ($x = 0; $x < $matrix->size; $x++) {
                if ($matrix->in_finder($x, $y)) {
                    continue;
                }
                $winding = 0;
                [$px, $py] = [$x + 0.5, $y + 0.5];
                foreach ($loops as $points) {
                    $n = count($points);
                    for ($i = 0; $i < $n; $i++) {
                        [$x1, $y1] = $points[$i];
                        [$x2, $y2] = $points[($i + 1) % $n];
                        if ($x1 !== $x2 || $x1 <= $px) {
                            continue; // Only vertical edges to the right of the point cross a ray going right.
                        }
                        if (($y1 <= $py) !== ($y2 <= $py)) {
                            $winding += $y2 > $y1 ? 1 : -1;
                        }
                    }
                }
                $this->assertSame($matrix->dark($x, $y), $winding !== 0, "Module $x,$y");
            }
        }
    }
}
