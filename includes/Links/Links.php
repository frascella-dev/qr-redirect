<?php

/**
 * The short links: reading, validating, saving, and the cache the redirect reads.
 *
 * The redirect never queries the links table on a normal site: every link it needs (slug,
 * destination, code, UTM, state) sits in one autoloaded option, the slug index, which
 * WordPress loads with its other options (or keeps in the object cache, when there is one).
 * The index is rebuilt after every save, so a new destination applies on the next request.
 * Past INDEX_MAX links it keeps slugs only, and the redirect reads the one row it needs.
 */

declare(strict_types=1);

namespace QrRedirect\Links;

use QrRedirect\Install\Installer;
use QrRedirect\Settings;
use QrRedirect\Url;
use WP_Error;

final class Links
{
    public const INDEX_OPTION = 'qr_redirect_slug_index';
    public const INDEX_MAX = 1000;
    public const STATUS_CODES = [302, 307, 301];
    public const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    /** Fields the redirect needs, kept in the index. */
    private const REDIRECT_FIELDS = ['id', 'slug', 'target_url', 'status_code', 'is_active', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'pass_query', 'note'];

    /** @var array<string,mixed>|null */
    private static ?array $index = null;

    public static function table(): string
    {
        return Installer::table('links');
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        return $row ? self::shape($row) : null;
    }

    /**
     * The link at this slug, from the index (no query) unless $fresh.
     *
     * @return array<string,mixed>|null
     */
    public static function find_by_slug(string $slug, bool $fresh = false): ?array
    {
        $slug = Slug::normalize($slug);
        if ($fresh) {
            global $wpdb;
            $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE slug = %s', $slug), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            return $row ? self::shape($row) : null;
        }
        $index = self::index();
        if (!array_key_exists($slug, $index['links'])) {
            return null;
        }
        $entry = $index['links'][$slug];
        if (is_array($entry)) {
            return $entry;
        }
        // A big site: the index holds the slugs only.
        return self::find((int) $entry);
    }

    /**
     * The slug index: {links: {slug: link|id}, full: bool}. Built when missing.
     *
     * @return array{links:array<string,mixed>,full:bool}
     */
    public static function index(): array
    {
        if (self::$index !== null) {
            return self::$index;
        }
        $stored = get_option(self::INDEX_OPTION);
        if (!is_array($stored) || !isset($stored['links'], $stored['v']) || $stored['v'] !== Installer::SCHEMA_VERSION) {
            $stored = self::rebuild_index();
        }
        self::$index = ['links' => (array) $stored['links'], 'full' => (bool) $stored['full']];
        return self::$index;
    }

    /** @return array{links:array<string,mixed>,full:bool,v:string} */
    public static function rebuild_index(): array
    {
        global $wpdb;
        $count = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table()); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $full = $count <= self::INDEX_MAX;
        $links = [];
        if ($full) {
            $rows = (array) $wpdb->get_results('SELECT ' . implode(',', self::REDIRECT_FIELDS) . ' FROM ' . self::table(), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            foreach ($rows as $row) {
                $links[(string) $row['slug']] = self::shape($row);
            }
        } else {
            $rows = (array) $wpdb->get_results('SELECT id, slug FROM ' . self::table(), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            foreach ($rows as $row) {
                $links[(string) $row['slug']] = (int) $row['id'];
            }
        }
        $index = ['links' => $links, 'full' => $full, 'v' => Installer::SCHEMA_VERSION];
        update_option(self::INDEX_OPTION, $index, true);
        self::$index = null;
        return $index;
    }

    public static function flush(): void
    {
        self::$index = null;
        self::rebuild_index();
    }

    /**
     * Links for the list: search (slug or destination), state, page.
     *
     * @param array<string,mixed> $args
     * @return array{items:list<array<string,mixed>>,total:int,counts:array{all:int,active:int,inactive:int}}
     */
    public static function query(array $args = []): array
    {
        global $wpdb;
        $table = self::table();
        $where = ['1=1'];
        $params = [];
        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(slug LIKE %s OR target_url LIKE %s OR note LIKE %s)';
            array_push($params, $like, $like, $like);
        }
        $base_where = implode(' AND ', $where);
        $base_params = $params;
        $status = (string) ($args['status'] ?? '');
        if ($status === 'active' || $status === 'inactive') {
            $where[] = 'is_active = %d';
            $params[] = $status === 'active' ? 1 : 0;
        }
        $orderby = match ((string) ($args['orderby'] ?? '')) {
            'slug' => 'slug',
            'hits' => 'hits_total',
            'last_hit' => 'last_hit_at',
            default => 'created_at',
        };
        $order = strtoupper((string) ($args['order'] ?? '')) === 'ASC' ? 'ASC' : 'DESC';
        $per_page = max(1, min(200, (int) ($args['per_page'] ?? 50)));
        $page = max(1, (int) ($args['page'] ?? 1));
        $sql_where = implode(' AND ', $where);

        $prepare = static fn (string $sql, array $p): string => $p === [] ? $sql : (string) $wpdb->prepare($sql, ...$p); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- built from placeholders above.
        $total = (int) $wpdb->get_var($prepare("SELECT COUNT(*) FROM {$table} WHERE {$sql_where}", $params));
        $rows = (array) $wpdb->get_results($prepare("SELECT * FROM {$table} WHERE {$sql_where} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d", [...$params, $per_page, ($page - 1) * $per_page]), ARRAY_A);
        $counts = $wpdb->get_row($prepare("SELECT COUNT(*) AS all_links, SUM(is_active) AS active FROM {$table} WHERE {$base_where}", $base_params), ARRAY_A);
        // phpcs:enable

        $items = array_map([self::class, 'shape'], $rows);
        $recent = \QrRedirect\Tracking\Stats::recent_counts(array_map(static fn (array $l): int => (int) $l['id'], $items));
        foreach ($items as &$item) {
            $item['hits_30d'] = $recent[(int) $item['id']] ?? 0;
        }
        unset($item);
        $all = (int) ($counts['all_links'] ?? 0);
        $active = (int) ($counts['active'] ?? 0);
        return ['items' => $items, 'total' => $total, 'counts' => ['all' => $all, 'active' => $active, 'inactive' => $all - $active]];
    }

    /**
     * Creates a link. $data uses the table's field names; missing ones take the defaults.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>|WP_Error
     */
    public static function create(array $data, int $user_id = 0): array|WP_Error
    {
        global $wpdb;
        $clean = self::validate($data, null);
        if (is_wp_error($clean)) {
            return $clean;
        }
        $now = gmdate('Y-m-d H:i:s');
        $clean['created_by'] = $user_id ?: get_current_user_id();
        $clean['created_at'] = $now;
        $clean['updated_at'] = $now;
        $ok = $wpdb->insert(self::table(), self::to_row($clean)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if (!$ok) {
            return new WP_Error('qr_redirect_db', __('The link could not be saved.', 'qr-redirect'), ['status' => 500]);
        }
        $id = (int) $wpdb->insert_id;
        self::flush();
        $link = (array) self::find($id);
        /** After a link is created or changed. */
        do_action('qr_redirect_link_saved', $link, true);
        return $link;
    }

    /**
     * Changes the fields given; the others stay as they are.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>|WP_Error
     */
    public static function update(int $id, array $data): array|WP_Error
    {
        global $wpdb;
        $existing = self::find($id);
        if (!$existing) {
            return new WP_Error('qr_redirect_not_found', __('This link does not exist.', 'qr-redirect'), ['status' => 404]);
        }
        $clean = self::validate($data, $existing);
        if (is_wp_error($clean)) {
            return $clean;
        }
        $clean['updated_at'] = gmdate('Y-m-d H:i:s');
        $wpdb->update(self::table(), self::to_row($clean), ['id' => $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        self::flush();
        $link = (array) self::find($id);
        do_action('qr_redirect_link_saved', $link, false);
        return $link;
    }

    /** Deletes a link and its openings. */
    public static function delete(int $id): bool
    {
        global $wpdb;
        if (!self::find($id)) {
            return false;
        }
        $wpdb->delete(self::table(), ['id' => $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->delete(Installer::table('hits'), ['link_id' => $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        self::flush();
        /** After a link and its openings are deleted. */
        do_action('qr_redirect_link_deleted', $id);
        return true;
    }

    /** @return array<string,mixed>|WP_Error */
    public static function set_active(int $id, bool $active): array|WP_Error
    {
        return self::update($id, ['is_active' => $active]);
    }

    /**
     * Normalises and checks what will be written. With $existing, only the fields present
     * in $data are checked and returned; without, every field gets its default.
     *
     * @param array<string,mixed>      $data
     * @param array<string,mixed>|null $existing
     * @return array<string,mixed>|WP_Error
     */
    public static function validate(array $data, ?array $existing): array|WP_Error
    {
        $is_new = $existing === null;
        $out = [];

        if ($is_new || array_key_exists('slug', $data)) {
            $slug = Slug::normalize((string) ($data['slug'] ?? ''));
            if ($is_new || $slug !== $existing['slug']) {
                $error = Slug::check($slug, $is_new ? 0 : (int) $existing['id']);
                if ($error) {
                    return $error;
                }
            }
            $out['slug'] = $slug;
        }

        if ($is_new || array_key_exists('target_url', $data)) {
            $target = Url::clean_target((string) ($data['target_url'] ?? ''));
            if ($target === '') {
                return new WP_Error('qr_redirect_target_invalid', __('The destination has to be a full address starting with https:// or http://.', 'qr-redirect'), ['status' => 400]);
            }
            $out['target_url'] = $target;
        }

        if ($is_new || array_key_exists('status_code', $data)) {
            $code = (int) ($data['status_code'] ?? Settings::get('default_status'));
            if (!in_array($code, self::STATUS_CODES, true)) {
                return new WP_Error('qr_redirect_status_invalid', __('The redirect code can be 302, 307 or 301.', 'qr-redirect'), ['status' => 400]);
            }
            $out['status_code'] = $code;
        }

        foreach (['is_active' => true, 'pass_query' => false] as $key => $default) {
            if ($is_new || array_key_exists($key, $data)) {
                $value = $data[$key] ?? $default;
                $out[$key] = is_bool($value) ? $value : (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }
        }

        foreach (self::UTM as $key) {
            if ($is_new || array_key_exists($key, $data)) {
                $value = trim(sanitize_text_field((string) ($data[$key] ?? '')));
                $out[$key] = $value === '' ? null : mb_substr($value, 0, 100);
            }
        }

        if ($is_new || array_key_exists('note', $data)) {
            $note = trim(sanitize_textarea_field((string) ($data['note'] ?? '')));
            $out['note'] = $note === '' ? null : $note;
        }

        if ($is_new || array_key_exists('qr_options', $data)) {
            $options = $data['qr_options'] ?? [];
            $out['qr_options'] = \QrRedirect\Qr\Options::sanitize(is_array($options) ? $options : []);
        }

        return $out;
    }

    /**
     * A row as the rest of the plugin sees it: typed, booleans as booleans.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function shape(array $row): array
    {
        $out = $row;
        foreach (['id', 'status_code', 'hits_total', 'created_by'] as $key) {
            if (array_key_exists($key, $out)) {
                $out[$key] = (int) $out[$key];
            }
        }
        foreach (['is_active', 'pass_query'] as $key) {
            if (array_key_exists($key, $out)) {
                $out[$key] = (bool) (int) $out[$key];
            }
        }
        if (array_key_exists('qr_options', $out)) {
            $decoded = is_string($out['qr_options']) ? json_decode($out['qr_options'], true) : null;
            $out['qr_options'] = \QrRedirect\Qr\Options::sanitize(is_array($decoded) ? $decoded : []);
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $clean
     * @return array<string,mixed>
     */
    private static function to_row(array $clean): array
    {
        $row = $clean;
        foreach (['is_active', 'pass_query'] as $key) {
            if (array_key_exists($key, $row)) {
                $row[$key] = $row[$key] ? 1 : 0;
            }
        }
        if (array_key_exists('qr_options', $row)) {
            $row['qr_options'] = wp_json_encode($row['qr_options']);
        }
        return $row;
    }

    /**
     * The address of a link on this site: https://example.com/qr or …/go/qr. From the raw
     * option, not home_url(): a language plugin may add its own prefix to that one.
     */
    public static function short_url(string $slug): string
    {
        $prefix = Settings::prefix();
        return untrailingslashit((string) get_option('home')) . '/' . ($prefix !== '' ? $prefix . '/' : '') . $slug;
    }
}
