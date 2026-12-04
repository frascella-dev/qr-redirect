<?php

/**
 * Statistics: per link or for all links, over a period of the site's days.
 *
 * An opening counts once (repeats within 30 seconds are left out) and, with the setting on
 * (the default), only when a person made it: programs are counted apart, as "automatic
 * openings left out". Unique visitors are per day: the daily salt makes them so.
 */

declare(strict_types=1);

namespace QrRedirect\Tracking;

use DateTimeImmutable;
use QrRedirect\Links\Links;
use QrRedirect\Settings;
use WP_Error;

final class Stats
{
    public const BREAKDOWNS = ['device', 'os', 'browser', 'referrer_host', 'country', 'lang', 'src'];

    /**
     * The period as UTC bounds, from the site's dates "Y-m-d" (both included).
     *
     * @return array{from:string,to:string,start:string,end:string,days:int}|WP_Error
     */
    public static function period(string $from = '', string $to = ''): array|WP_Error
    {
        $tz = wp_timezone();
        $today = new DateTimeImmutable('today', $tz);
        $to_date = $to !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $to, $tz) : $today;
        $from_date = $from !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $from, $tz) : ($to_date ? $to_date->modify('-29 days') : false);
        if (!$from_date || !$to_date || $from_date > $to_date) {
            return new WP_Error('qr_redirect_period', __('The period is not valid: use from and to as YYYY-MM-DD, from not after to.', 'qr-redirect'), ['status' => 400]);
        }
        $days = (int) $from_date->diff($to_date)->days + 1;
        if ($days > 3700) {
            return new WP_Error('qr_redirect_period', __('The period can be ten years at most.', 'qr-redirect'), ['status' => 400]);
        }
        $utc = new \DateTimeZone('UTC');
        return [
            'from' => $from_date->format('Y-m-d'),
            'to' => $to_date->format('Y-m-d'),
            'start' => $from_date->setTimezone($utc)->format('Y-m-d H:i:s'),
            'end' => $to_date->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
            'days' => $days,
        ];
    }

    /** "AND is_repeat = 0 AND is_bot = 0" as the settings ask. */
    private static function counted(): string
    {
        return ' AND is_repeat = 0' . (Settings::get('exclude_bots') ? ' AND is_bot = 0' : '');
    }

    /**
     * WHERE for a period and, optionally, one link.
     *
     * @param array{start:string,end:string} $period
     */
    private static function where(array $period, ?int $link_id): string
    {
        global $wpdb;
        $sql = (string) $wpdb->prepare('hit_at >= %s AND hit_at < %s', $period['start'], $period['end']);
        if ($link_id !== null) {
            $sql .= (string) $wpdb->prepare(' AND link_id = %d', $link_id);
        }
        return $sql;
    }

    /**
     * Everything the statistics screen shows.
     *
     * @return array<string,mixed>|WP_Error
     */
    public static function report(?int $link_id, string $from = '', string $to = '', string $group = 'day'): array|WP_Error
    {
        global $wpdb;
        $period = self::period($from, $to);
        if (is_wp_error($period)) {
            return $period;
        }
        $table = Hits::table();
        $where = self::where($period, $link_id);
        $counted = self::counted();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- $where is prepared above; table and column names are ours.
        $totals = (array) $wpdb->get_row("SELECT COUNT(*) AS hits FROM {$table} WHERE {$where}{$counted}", ARRAY_A);
        $automatic = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where} AND is_bot = 1");
        $repeats = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where} AND is_repeat = 1" . (Settings::get('exclude_bots') ? ' AND is_bot = 0' : ''));

        $series = self::series($period, $link_id, $group);
        $breakdowns = [];
        foreach (self::BREAKDOWNS as $column) {
            $rows = (array) $wpdb->get_results("SELECT {$column} AS value, COUNT(*) AS hits FROM {$table} WHERE {$where}{$counted} GROUP BY {$column} ORDER BY hits DESC LIMIT 10", ARRAY_A);
            $breakdowns[$column] = array_map(static fn (array $r): array => ['value' => $r['value'] === null || $r['value'] === '' ? null : (string) $r['value'], 'hits' => (int) $r['hits']], $rows);
        }

        $top = [];
        if ($link_id === null) {
            $links = Links::table();
            $rows = (array) $wpdb->get_results("SELECT h.link_id, l.slug, COUNT(*) AS hits FROM {$table} h LEFT JOIN {$links} l ON l.id = h.link_id WHERE {$where}{$counted} GROUP BY h.link_id, l.slug ORDER BY hits DESC LIMIT 10", ARRAY_A);
            $top = array_map(static fn (array $r): array => ['id' => (int) $r['link_id'], 'slug' => (string) $r['slug'], 'hits' => (int) $r['hits']], $rows);
        }
        // phpcs:enable

        // The same number of days just before, for the comparison under the totals.
        $before = self::period(
            (new DateTimeImmutable($period['from']))->modify('-' . $period['days'] . ' days')->format('Y-m-d'),
            (new DateTimeImmutable($period['from']))->modify('-1 day')->format('Y-m-d')
        );
        $previous = null;
        if (is_array($before)) {
            $points = self::series($before, $link_id)['points'];
            $previous = [
                'from' => $before['from'],
                'to' => $before['to'],
                'hits' => array_sum(array_column($points, 'hits')),
                'visitors' => array_sum(array_column($points, 'visitors')),
            ];
        }

        return [
            'from' => $period['from'],
            'to' => $period['to'],
            'days' => $period['days'],
            'previous' => $previous,
            'group' => $series['group'],
            'totals' => [
                'hits' => (int) ($totals['hits'] ?? 0),
                // Unique visitors of each day, added up: one person on two days is two.
                'visitors' => array_sum(array_column($series['points'], 'visitors')),
                'automatic' => $automatic,
                'repeats' => $repeats,
            ],
            'series' => $series['points'],
            'breakdowns' => $breakdowns,
            'top_links' => $top,
            'exclude_bots' => (bool) Settings::get('exclude_bots'),
        ];
    }

    /**
     * Openings and unique visitors per day (or week, or month), with the empty days in.
     *
     * @param array{from:string,to:string,start:string,end:string,days:int} $period
     * @return array{group:string,points:list<array{day:string,hits:int,visitors:int}>}
     */
    public static function series(array $period, ?int $link_id, string $group = 'day'): array
    {
        global $wpdb;
        $group = in_array($group, ['day', 'week', 'month'], true) ? $group : 'day';
        $offset = (int) wp_timezone()->getOffset(new DateTimeImmutable('now'));
        $table = Hits::table();
        $where = self::where($period, $link_id);
        $counted = self::counted();
        // Visitors are counted per day in every case, then added up per week or month.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared pieces.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT DATE(DATE_ADD(hit_at, INTERVAL %d SECOND)) AS day, COUNT(*) AS hits, COUNT(DISTINCT visitor_hash) AS visitors FROM {$table} WHERE {$where}{$counted} GROUP BY day", $offset), ARRAY_A);
        $by_day = [];
        foreach ($rows as $row) {
            $by_day[(string) $row['day']] = [(int) $row['hits'], (int) $row['visitors']];
        }

        $points = [];
        $day = new DateTimeImmutable($period['from']);
        $last = new DateTimeImmutable($period['to']);
        while ($day <= $last) {
            $key = $day->format('Y-m-d');
            $bucket = match ($group) {
                'week' => $day->modify('monday this week')->format('Y-m-d'),
                'month' => $day->format('Y-m-01'),
                default => $key,
            };
            if (!isset($points[$bucket])) {
                $points[$bucket] = ['day' => $bucket, 'hits' => 0, 'visitors' => 0];
            }
            $points[$bucket]['hits'] += $by_day[$key][0] ?? 0;
            $points[$bucket]['visitors'] += $by_day[$key][1] ?? 0;
            $day = $day->modify('+1 day');
        }
        return ['group' => $group, 'points' => array_values($points)];
    }

    /**
     * Counted openings of the last 30 days, for the list.
     *
     * @param list<int> $ids
     * @return array<int,int>
     */
    public static function recent_counts(array $ids): array
    {
        global $wpdb;
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $since = gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- integers only.
        $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT link_id, COUNT(*) AS n FROM ' . Hits::table() . " WHERE link_id IN ($in) AND hit_at >= %s" . self::counted() . ' GROUP BY link_id', $since), ARRAY_A);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['link_id']] = (int) $row['n'];
        }
        return $out;
    }

    /** The CSV columns: every field of an opening but the visitor hash. */
    public const CSV_COLUMNS = ['hit_at', 'link', 'is_bot', 'bot_name', 'is_repeat', 'device', 'os', 'browser', 'referrer_host', 'country', 'lang', 'src'];

    /**
     * Writes the period's openings as CSV to a stream, the site's time in hit_at. No visitor_hash.
     *
     * @param resource $out
     */
    public static function export($out, ?int $link_id, string $from = '', string $to = ''): true|WP_Error
    {
        global $wpdb;
        $period = self::period($from, $to);
        if (is_wp_error($period)) {
            return $period;
        }
        $where = self::where($period, $link_id);
        $table = Hits::table();
        $links = Links::table();
        fputcsv($out, self::CSV_COLUMNS, ',', '"', '');
        $last_id = 0;
        do {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared pieces.
            $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT h.id, h.hit_at, l.slug, h.is_bot, h.bot_name, h.is_repeat, h.device, h.os, h.browser, h.referrer_host, h.country, h.lang, h.src FROM {$table} h LEFT JOIN {$links} l ON l.id = h.link_id WHERE h.id > %d AND {$where} ORDER BY h.id ASC LIMIT 2000", $last_id), ARRAY_A);
            foreach ($rows as $row) {
                $last_id = (int) $row['id'];
                unset($row['id']);
                $row['hit_at'] = get_date_from_gmt((string) $row['hit_at'], 'Y-m-d H:i:s');
                // A cell starting with = + - @ would be a formula in a spreadsheet.
                fputcsv($out, array_map(static fn ($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $row), ',', '"', '');
            }
        } while (count($rows) === 2000);
        return true;
    }
}
