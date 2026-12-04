<?php

/**
 * Wires everything to WordPress. One line per part, each a class with its own boot().
 */

declare(strict_types=1);

namespace QrRedirect;

final class Plugin
{
    public static function boot(): void
    {
        add_action('plugins_loaded', [Install\Installer::class, 'maybe_migrate'], 5);
        add_action('init', [self::class, 'load_textdomain']);

        // The short links themselves: init, priority 0, before Polylang and redirect_canonical.
        Redirect\Router::boot();

        // Daily: a new salt for the visitor hashes, and openings older than the retention.
        add_action(Install\Installer::CRON, [Tracking\Privacy::class, 'rotate_salt']);
        $purge = static function (): void {
            Tracking\Hits::purge_expired();
        };
        add_action(Install\Installer::CRON, $purge);
        add_action('qr_redirect_purge_more', $purge);

        // The REST API (qr-redirect/v1): the admin app, scripts, other services.
        Rest\Api::boot();
        // The suggested text for the privacy policy.
        Privacy::boot();
        // Concierge (and WordPress's own AI features) see three tools: create, retarget, read stats.
        Integrations\Abilities::boot();

        if (is_admin()) {
            Admin\Admin::boot();
        }
        // The warning in the editor when a page takes a short link's address.
        Admin\Conflicts::boot();

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('qr-redirect link', Cli\LinkCommand::class);
            \WP_CLI::add_command('qr-redirect', Cli\Command::class);
        }
    }

    public static function load_textdomain(): void
    {
        load_plugin_textdomain('qr-redirect', false, dirname(plugin_basename(QR_REDIRECT_FILE)) . '/languages');
    }
}
