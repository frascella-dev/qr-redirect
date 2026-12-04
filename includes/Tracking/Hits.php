<?php

/**
 * Records an opening (after the redirect has left), and deletes the old ones.
 *
 * - HEAD requests are answered but not recorded.
 * - Programs (link previews, crawlers, prefetches) are recorded with is_bot = 1.
 * - The same visitor on the same link within 30 seconds is recorded as a repeat
 *   (is_repeat = 1): phone cameras sometimes open a QR twice. Statistics count it once.
 * - Past 60 openings in a minute from the same visitor on the same link, nothing is written.
 */

declare(strict_types=1);

namespace QrRedirect\Tracking;

use QrRedirect\Install\Installer;
use QrRedirect\Links\Links;
use QrRedirect\Redirect\Request;
use QrRedirect\Settings;

final class Hits
{
    public const REPEAT_SECONDS = 30;
    public const RATE_LIMIT = 60;
    public const PURGE_BATCH = 5000;

    public static function table(): string
    {
        return Installer::table('hits');
    }

    /**
     * @param array<string,mixed> $link
     * @return array<string,mixed>|null The row written, or null when nothing was.
     */
    public static function record(array $link, Request $request, ?int $now = null): ?array
    {
        global $wpdb;
        if ($request->method === 'HEAD') {
            return null;
        }
        $now ??= time();
        $ua = $request->user_agent();
        [$is_bot, $bot_name] = Agent::bot($ua, $request->headers);
        if ($request->is_prefetch()) {
            [$is_bot, $bot_name] = [true, 'prefetch'];
        }
        $hash = Privacy::visitor_hash(Privacy::anonymize(Privacy::client_ip($request)), $ua);
        $link_id = (int) $link['id'];

        // The last minute of this visitor on this link: the limit, and whether this is a repeat.
        $recent = $wpdb->get_row($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT COUNT(*) AS n, MAX(hit_at) AS last FROM ' . self::table() . ' WHERE visitor_hash = %s AND link_id = %d AND hit_at >= %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $hash,
            $link_id,
            gmdate('Y-m-d H:i:s', $now - 60)
        ), ARRAY_A);
        if ((int) ($recent['n'] ?? 0) >= self::RATE_LIMIT) {
            return null;
        }
        $last = !empty($recent['last']) ? strtotime($recent['last'] . ' UTC') : false;
        $is_repeat = $last !== false && $now - $last <= self::REPEAT_SECONDS;

        $hit = [
            'link_id' => $link_id,
            'hit_at' => gmdate('Y-m-d H:i:s', $now),
            'visitor_hash' => $hash,
            'is_bot' => $is_bot ? 1 : 0,
            'bot_name' => $bot_name,
            'is_repeat' => $is_repeat ? 1 : 0,
            'device' => $is_bot ? 'other' : Agent::device($ua),
            'os' => $is_bot ? 'other' : Agent::os($ua),
            'browser' => $is_bot ? 'other' : Agent::browser($ua),
            'referrer_host' => self::referrer_host($request->header('referer')),
            'country' => self::country($request),
            'lang' => self::language($request->header('accept-language')),
            'src' => $request->src(),
        ];
        $wpdb->insert(self::table(), $hit); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $hit['id'] = (int) $wpdb->insert_id;

        if (!$is_bot && !$is_repeat) {
            $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                'UPDATE ' . Links::table() . ' SET hits_total = hits_total + 1, last_hit_at = %s WHERE id = %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $hit['hit_at'],
                $link_id
            ));
        }

        $hit['is_bot'] = $is_bot;
        $hit['is_repeat'] = $is_repeat;
        /**
         * After an opening is written, with anonymous data only (no IP, a daily hash).
         *
         * @param array<string,mixed> $hit
         * @param array<string,mixed> $link
         */
        do_action('qr_redirect_hit_logged', $hit, $link);

        if (!$is_bot && !$is_repeat) {
            Webhook::send($hit, $link);
        }
        return $hit;
    }

    /** The referring site's host only (never the address), without www. */
    public static function referrer_host(string $referer): ?string
    {
        if ($referer === '') {
            return null;
        }
        $host = strtolower((string) wp_parse_url($referer, PHP_URL_HOST));
        $host = (string) preg_replace('/^www\./', '', $host);
        if ($host === '' || !preg_match('/^[a-z0-9.-]+$/', $host)) {
            return null;
        }
        // The site itself is not a referrer worth counting.
        $own = strtolower((string) preg_replace('/^www\./', '', (string) wp_parse_url((string) get_option('home'), PHP_URL_HOST)));
        return $host === $own ? null : substr($host, 0, 190);
    }

    /** The country, only when a proxy tells it (CF-IPCountry or the header in the settings). */
    public static function country(Request $request): ?string
    {
        $header = (string) Settings::get('country_header');
        if ($header === '') {
            return null;
        }
        $value = strtoupper($request->header($header));
        // XX: unknown; T1: Tor (Cloudflare).
        return preg_match('/^[A-Z]{2}$/', $value) && !in_array($value, ['XX', 'T1'], true) ? $value : null;
    }

    /** "it-IT,it;q=0.9,en;q=0.8" → "it". */
    public static function language(string $accept): ?string
    {
        if (!preg_match('/^\s*([a-z]{2,3})(?:[-_][a-z0-9]{1,8})*/i', $accept, $m)) {
            return null;
        }
        return strtolower($m[1]);
    }

    /**
     * Deletes openings older than the retention, 5,000 rows at a time. If there are more
     * after a few rounds, another run is scheduled in a minute rather than holding the job.
     *
     * @return int Rows deleted.
     */
    public static function purge_expired(?int $months = null): int
    {
        global $wpdb;
        $months ??= (int) Settings::get('retention_months');
        $cutoff = gmdate('Y-m-d H:i:s', (int) strtotime("-{$months} months"));
        $deleted = 0;
        for ($round = 0; $round < 20; $round++) {
            $n = (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE hit_at < %s LIMIT %d', $cutoff, self::PURGE_BATCH)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            $deleted += $n;
            if ($n < self::PURGE_BATCH) {
                return $deleted;
            }
        }
        if (!wp_next_scheduled('qr_redirect_purge_more')) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, 'qr_redirect_purge_more');
        }
        return $deleted;
    }
}
