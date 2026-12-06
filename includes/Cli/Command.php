<?php

/**
 * wp qr-redirect stats|qr|purge (links: wp qr-redirect link …).
 */

declare(strict_types=1);

namespace QrRedirect\Cli;

use QrRedirect\Qr\Generator;
use QrRedirect\Qr\Options;
use QrRedirect\Qr\Png;
use QrRedirect\Qr\Svg;
use QrRedirect\Tracking\Hits;
use QrRedirect\Tracking\Stats;
use WP_CLI;

/**
 * Short links: statistics, QR codes, clean-up.
 */
final class Command
{
    /**
     * Openings of a link (or "all") over a period.
     *
     * ## OPTIONS
     *
     * <slug>
     * : The link's slug, or "all".
     *
     * [--from=<date>]
     * : YYYY-MM-DD, the site's day. Default: 29 days before --to.
     *
     * [--to=<date>]
     * : YYYY-MM-DD. Default: today.
     *
     * [--format=<format>]
     * : table: one row per day; csv: every opening (no visitor hash); json: the whole report.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp qr-redirect stats qr --from=2026-12-01
     *     wp qr-redirect stats qr --format=csv > qr.csv
     *
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function stats(array $args, array $assoc): void
    {
        $id = $args[0] === 'all' ? null : (int) LinkCommand::find($args[0])['id'];
        $from = (string) ($assoc['from'] ?? '');
        $to = (string) ($assoc['to'] ?? '');
        $format = $assoc['format'] ?? 'table';
        if ($format === 'csv') {
            $done = Stats::export(STDOUT, $id, $from, $to);
            if (is_wp_error($done)) {
                WP_CLI::error($done->get_error_message());
            }
            return;
        }
        $report = Stats::report($id, $from, $to);
        if (is_wp_error($report)) {
            WP_CLI::error($report->get_error_message());
        }
        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return;
        }
        WP_CLI\Utils\format_items('table', $report['series'], ['day', 'hits', 'visitors']);
        WP_CLI::log(sprintf(
            '%s → %s: %d openings, %d daily visitors; %d automatic and %d repeats left out.',
            $report['from'],
            $report['to'],
            $report['totals']['hits'],
            $report['totals']['visitors'],
            $report['totals']['automatic'],
            $report['totals']['repeats']
        ));
    }

    /**
     * Writes a link's QR code to a file (or to the standard output).
     *
     * ## OPTIONS
     *
     * <slug>
     * : The link's slug.
     *
     * [--format=<format>]
     * ---
     * default: svg
     * options:
     *   - svg
     *   - png
     * ---
     *
     * [--ecc=<level>]
     * : l, m, q or h. Default: the link's own (q).
     *
     * [--style=<style>]
     * : square or dots.
     *
     * [--finder=<style>]
     * : square or rounded.
     *
     * [--fg=<colour>]
     * : Module colour, e.g. #000000.
     *
     * [--bg=<colour>]
     * : Background colour.
     *
     * [--invert]
     * : Light modules on a dark background.
     *
     * [--transparent]
     * : No background.
     *
     * [--margin=<modules>]
     * : Quiet zone in modules (default 4).
     *
     * [--src=<value>]
     * : Adds ?src=<value>, to tell this QR apart in the statistics.
     *
     * [--lowercase]
     * : Encode the address in lower case (byte mode) instead of upper case.
     *
     * [--size=<px>]
     * : PNG side in pixels. Default 1024.
     *
     * [--out=<file>]
     * : The file to write. Without it, the standard output.
     *
     * ## EXAMPLES
     *
     *     wp qr-redirect qr qr --format=svg --ecc=q --style=dots --out=qr.svg
     *
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function qr(array $args, array $assoc): void
    {
        $link = LinkCommand::find($args[0]);
        $options = (array) $link['qr_options'];
        $map = ['ecc' => 'ecc', 'style' => 'module_style', 'finder' => 'finder_style', 'fg' => 'fg', 'bg' => 'bg', 'margin' => 'margin', 'src' => 'src'];
        foreach ($map as $param => $key) {
            if (isset($assoc[$param])) {
                $options[$key] = $assoc[$param];
            }
        }
        foreach (['invert', 'transparent'] as $flag) {
            if (isset($assoc[$flag])) {
                $options[$flag] = true;
            }
        }
        if (isset($assoc['lowercase'])) {
            $options['uppercase'] = false;
        }
        $options = Options::sanitize($options);
        $matrix = Generator::matrix((string) $link['slug'], $options);
        if (($assoc['format'] ?? 'svg') === 'png') {
            $body = Png::render($matrix, $options, (int) ($assoc['size'] ?? 1024));
            if (is_wp_error($body)) {
                WP_CLI::error($body->get_error_message());
            }
        } else {
            $body = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . Svg::render($matrix, $options) . "\n";
        }
        if (empty($assoc['out'])) {
            WP_CLI::out($body);
            return;
        }
        if (file_put_contents($assoc['out'], $body) === false) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP-CLI writes where it is asked.
            WP_CLI::error("Could not write {$assoc['out']}.");
        }
        WP_CLI::success(sprintf('%s: %s, %d×%d modules (version %d).', $assoc['out'], Generator::text((string) $link['slug'], $options), $matrix->size, $matrix->size, $matrix->version));
    }

    /**
     * Deletes old openings now, as the daily job does.
     *
     * ## OPTIONS
     *
     * [--older-than=<months>]
     * : Default: the retention in the settings.
     *
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function purge(array $args, array $assoc): void
    {
        $months = isset($assoc['older-than']) ? max(0, (int) $assoc['older-than']) : null;
        $total = 0;
        do {
            $n = Hits::purge_expired($months);
            $total += $n;
        } while ($n >= Hits::PURGE_BATCH * 20);
        wp_clear_scheduled_hook('qr_redirect_purge_more');
        WP_CLI::success("Deleted $total openings.");
    }
}
