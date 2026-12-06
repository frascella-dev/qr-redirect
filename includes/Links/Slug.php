<?php

/**
 * What a slug may be, and what it must not cover.
 *
 * Without a prefix a link lives at /<slug>, beside the site's own pages: a slug that is
 * already a page, a post, a public post type, a term, a WordPress path or a language code
 * would hide it (the link answers first). With a prefix the link lives at /<prefix>/<slug>
 * and only the prefix has to be free.
 */

declare(strict_types=1);

namespace QrRedirect\Links;

use QrRedirect\Settings;
use WP_Error;

final class Slug
{
    public const PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    /** Paths WordPress, servers and browsers use. */
    public const RESERVED = [
        'wp-admin', 'wp-login.php', 'wp-json', 'wp-content', 'wp-includes', 'wp-cron.php',
        'wp-signup.php', 'wp-activate.php', 'wp-sitemap.xml', 'feed', 'comments', 'sitemap',
        'sitemap.xml', 'sitemap_index.xml', 'robots.txt', 'xmlrpc.php', 'favicon.ico', 'index.php',
        'embed', 'trackback', 'page', 'search', 'author', 'login', 'admin', 'dashboard',
    ];

    /** "/QR/" → "qr". */
    public static function normalize(string $slug): string
    {
        return strtolower(trim(trim($slug), '/'));
    }

    public static function is_valid(string $slug): bool
    {
        return (bool) preg_match(self::PATTERN, $slug);
    }

    /**
     * Why this slug cannot be used, or null when it can.
     *
     * @param int $exclude_id The link being edited, which may keep its own slug.
     */
    public static function check(string $slug, int $exclude_id = 0): ?WP_Error
    {
        $slug = self::normalize($slug);
        if (!self::is_valid($slug)) {
            return new WP_Error('qr_redirect_slug_invalid', __('Use lower-case letters, digits and dashes, starting with a letter or a digit (up to 64).', 'qr-redirect'), ['status' => 400]);
        }
        $other = Links::find_by_slug($slug, true);
        if ($other && (int) $other['id'] !== $exclude_id) {
            return new WP_Error('qr_redirect_slug_taken', __('Another short link already uses this address.', 'qr-redirect'), ['status' => 409]);
        }
        if (Settings::prefix() !== '') {
            return null;
        }
        return self::site_conflict($slug);
    }

    /** What on the site already answers at /<slug>, as an error; null when nothing does. */
    public static function site_conflict(string $slug): ?WP_Error
    {
        if (in_array($slug, self::RESERVED, true)) {
            return new WP_Error('qr_redirect_slug_reserved', __('WordPress uses this address for itself.', 'qr-redirect'), ['status' => 409]);
        }
        if (in_array($slug, self::language_slugs(), true)) {
            return new WP_Error('qr_redirect_slug_reserved', __('This is a language code of the site (/it/, /en/…).', 'qr-redirect'), ['status' => 409]);
        }
        $post = self::post_with_slug($slug);
        if ($post) {
            return new WP_Error('qr_redirect_slug_conflict_post', sprintf(
                /* translators: 1: content type, e.g. "Page", 2: its title. */
                __('The %1$s “%2$s” already has this address.', 'qr-redirect'),
                $post['type_label'],
                $post['title']
            ), ['status' => 409, 'post_id' => $post['id'], 'edit' => $post['edit']]);
        }
        $term = self::term_with_slug($slug);
        if ($term) {
            return new WP_Error('qr_redirect_slug_conflict_term', sprintf(
                /* translators: 1: taxonomy, e.g. "Category", 2: the term's name. */
                __('The %1$s “%2$s” already has this address.', 'qr-redirect'),
                $term['taxonomy_label'],
                $term['name']
            ), ['status' => 409]);
        }
        return null;
    }

    /** The prefix itself has to be free in the same way. */
    public static function check_prefix(string $prefix): ?WP_Error
    {
        if ($prefix === '') {
            return null;
        }
        $first = explode('/', $prefix)[0];
        $conflict = self::site_conflict($first);
        if ($conflict) {
            return new WP_Error('qr_redirect_prefix_conflict', sprintf(
                /* translators: 1: the prefix, 2: why it cannot be used. */
                __('The prefix /%1$s/ cannot be used: %2$s', 'qr-redirect'),
                $first,
                $conflict->get_error_message()
            ), ['status' => 409]);
        }
        $link = Links::find_by_slug($first, true);
        if ($link) {
            return new WP_Error('qr_redirect_prefix_conflict', sprintf(
                /* translators: %s: the prefix. */
                __('The prefix /%s/ is a short link already.', 'qr-redirect'),
                $first
            ), ['status' => 409]);
        }
        return null;
    }

    /** @return list<string> Polylang's language slugs (it, en…), when Polylang is active. */
    public static function language_slugs(): array
    {
        $slugs = function_exists('pll_languages_list') ? pll_languages_list(['fields' => 'slug']) : [];
        /**
         * The language codes that can lead an address (/en/…): Polylang's, or another plugin's.
         *
         * @param list<string> $slugs
         */
        $slugs = apply_filters('qr_redirect_language_slugs', is_array($slugs) ? $slugs : []);
        return array_values(array_map('strval', (array) $slugs));
    }

    /**
     * A published (or scheduled, or private) post of a public type with this slug, in any
     * language: Polylang keeps each translation as a post of its own, so one query covers all.
     *
     * @return array{id:int,title:string,type_label:string,edit:string}|null
     */
    public static function post_with_slug(string $slug): ?array
    {
        global $wpdb;
        $types = array_values(array_diff(get_post_types(['public' => true]), ['attachment']));
        if ($types === []) {
            return null;
        }
        $in = implode(',', array_fill(0, count($types), '%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- $in is placeholders only.
        $row = $wpdb->get_row($wpdb->prepare("SELECT ID, post_type FROM {$wpdb->posts} WHERE post_name = %s AND post_status IN ('publish','future','private') AND post_type IN ($in) LIMIT 1", $slug, ...$types));
        if (!$row) {
            return null;
        }
        $type = get_post_type_object((string) $row->post_type);
        return [
            'id' => (int) $row->ID,
            'title' => wp_strip_all_tags(get_the_title((int) $row->ID)),
            'type_label' => $type ? strtolower((string) $type->labels->singular_name) : (string) $row->post_type,
            'edit' => (string) get_edit_post_link((int) $row->ID, 'raw'),
        ];
    }

    /** @return array{name:string,taxonomy_label:string}|null */
    public static function term_with_slug(string $slug): ?array
    {
        global $wpdb;
        $taxonomies = array_values(array_diff(get_taxonomies(['public' => true]), ['post_format', 'language', 'term_language', 'post_translations', 'term_translations']));
        if ($taxonomies === []) {
            return null;
        }
        $in = implode(',', array_fill(0, count($taxonomies), '%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- $in is placeholders only.
        $row = $wpdb->get_row($wpdb->prepare("SELECT t.name, tt.taxonomy FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.slug = %s AND tt.taxonomy IN ($in) LIMIT 1", $slug, ...$taxonomies));
        if (!$row) {
            return null;
        }
        $taxonomy = get_taxonomy((string) $row->taxonomy);
        return [
            'name' => (string) $row->name,
            'taxonomy_label' => $taxonomy ? strtolower((string) $taxonomy->labels->singular_name) : (string) $row->taxonomy,
        ];
    }
}
