<?php

/**
 * Tables, capabilities, the daily job, and what uninstalling removes.
 *
 * The schema is versioned in an option of its own: every request compares it with
 * SCHEMA_VERSION (on plugins_loaded) and runs dbDelta only when they differ, so an update
 * through FTP or Git (no activation hook) still migrates. No rewrite rules: the short links
 * are answered before WordPress parses the request.
 */

declare(strict_types=1);

namespace QrRedirect\Install;

final class Installer
{
    public const SCHEMA_VERSION = '1';
    public const SCHEMA_OPTION = 'qr_redirect_schema';
    public const CRON = 'qr_redirect_daily';

    public const CAP_MANAGE = 'qr_redirect_manage_links';
    public const CAP_STATS = 'qr_redirect_view_stats';

    /** Options the plugin writes, for uninstall. */
    private const OPTIONS = [QR_REDIRECT_OPTION, self::SCHEMA_OPTION, 'qr_redirect_salt', 'qr_redirect_slug_index'];

    public static function activate(bool $network_wide = false): void
    {
        // One site at a time in v1: network activation would leave the other sites without tables.
        if (is_multisite() && $network_wide) {
            deactivate_plugins(plugin_basename(QR_REDIRECT_FILE), true, true);
            wp_die(
                esc_html__('QR Redirect works on single sites only: activate it on each site from that site’s Plugins screen, not for the whole network.', 'qr-redirect'),
                esc_html__('QR Redirect', 'qr-redirect'),
                ['back_link' => true]
            );
        }
        self::migrate();
        self::add_caps();
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON);
        }
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook('qr_redirect_purge_more');
    }

    public static function maybe_migrate(): void
    {
        if (get_option(self::SCHEMA_OPTION) !== self::SCHEMA_VERSION) {
            self::migrate();
            self::add_caps();
        }
    }

    public static function table(string $name): string
    {
        global $wpdb;
        return $wpdb->prefix . 'qr_redirect_' . $name;
    }

    public static function migrate(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $links = self::table('links');
        $hits = self::table('hits');

        // One row per short link. The slug is always lower case; the lookup is one query on
        // its unique index (and usually none: see Links\Links::find_by_slug()).
        dbDelta("CREATE TABLE {$links} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(64) NOT NULL,
            target_url text NOT NULL,
            status_code smallint(5) unsigned NOT NULL DEFAULT 302,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            utm_source varchar(100) NULL,
            utm_medium varchar(100) NULL,
            utm_campaign varchar(100) NULL,
            utm_content varchar(100) NULL,
            utm_term varchar(100) NULL,
            pass_query tinyint(1) NOT NULL DEFAULT 0,
            note text NULL,
            qr_options text NULL,
            hits_total bigint(20) unsigned NOT NULL DEFAULT 0,
            last_hit_at datetime NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug)
        ) {$charset};");

        // One row per opening, already anonymous: no IP, no cookie, a hash that changes every day.
        dbDelta("CREATE TABLE {$hits} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            link_id bigint(20) unsigned NOT NULL,
            hit_at datetime NOT NULL,
            visitor_hash char(64) NOT NULL,
            is_bot tinyint(1) NOT NULL DEFAULT 0,
            bot_name varchar(40) NULL,
            is_repeat tinyint(1) NOT NULL DEFAULT 0,
            device varchar(10) NOT NULL DEFAULT 'other',
            os varchar(20) NOT NULL DEFAULT 'other',
            browser varchar(20) NOT NULL DEFAULT 'other',
            referrer_host varchar(190) NULL,
            country char(2) NULL,
            lang varchar(8) NULL,
            src varchar(40) NULL,
            PRIMARY KEY  (id),
            KEY link_hit (link_id,hit_at),
            KEY hit_at (hit_at),
            KEY visitor (visitor_hash,link_id,hit_at)
        ) {$charset};");

        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, true);
    }

    /** The administrator manages links and reads statistics; other roles get them by hand. */
    public static function add_caps(): void
    {
        $admin = get_role('administrator');
        if ($admin) {
            $admin->add_cap(self::CAP_MANAGE);
            $admin->add_cap(self::CAP_STATS);
        }
    }

    /** Only when the setting says so: called from uninstall.php. */
    public static function uninstall(): void
    {
        global $wpdb;
        foreach (['links', 'hits'] as $name) {
            $table = self::table($name);
            $wpdb->query("DROP TABLE IF EXISTS {$table}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- our own tables, on uninstall.
        }
        foreach (self::OPTIONS as $option) {
            delete_option($option);
        }
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_qr\\_redirect\\_%' OR option_name LIKE '\\_transient\\_timeout\\_qr\\_redirect\\_%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        foreach (wp_roles()->role_objects as $role) {
            $role->remove_cap(self::CAP_MANAGE);
            $role->remove_cap(self::CAP_STATS);
        }
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook('qr_redirect_purge_more');
    }
}
