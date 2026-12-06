<?php

/**
 * The admin screens: a React app in build/admin.js (source in src/), as in Concierge,
 * Agenda, Chiaro and Postino. Each menu item is a WordPress page holding the same app,
 * told which view to show by `data-view`.
 *
 *   QR Redirect
 *     Links        the list: address, destination, code, state, openings
 *     Add link     the editor (also ?link=ID to edit), with the QR panel
 *     Statistics   per link or all, by period
 *     Settings     prefix, defaults, privacy, webhook, the cache check
 *
 * Links and Statistics are for anyone with qr_redirect_view_stats (read-only for them);
 * the editor and Settings need qr_redirect_manage_links.
 */

declare(strict_types=1);

namespace QrRedirect\Admin;

use QrRedirect\Install\Installer;
use QrRedirect\Qr\Options;
use QrRedirect\Qr\Png;
use QrRedirect\Settings;

final class Admin
{
    /** @return array<string,array{0:string,1:string,2:string}> page slug => [view, label, capability] */
    public static function views(): array
    {
        return [
            'qr-redirect' => ['links', __('Links', 'qr-redirect'), Installer::CAP_STATS],
            'qr-redirect-edit' => ['edit', __('Add link', 'qr-redirect'), Installer::CAP_MANAGE],
            'qr-redirect-stats' => ['stats', __('Statistics', 'qr-redirect'), Installer::CAP_STATS],
            'qr-redirect-settings' => ['settings', __('Settings', 'qr-redirect'), Installer::CAP_MANAGE],
        ];
    }

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_filter('plugin_action_links_' . plugin_basename(QR_REDIRECT_FILE), static function (array $links): array {
            if (current_user_can(Installer::CAP_MANAGE)) {
                array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=qr-redirect-settings')) . '">' . esc_html__('Settings', 'qr-redirect') . '</a>');
            }
            return $links;
        });
    }

    /** The menu glyph, as WordPress wants it: shapes it can recolour (assets/menu-icon.svg). */
    private static function icon(): string
    {
        $file = QR_REDIRECT_DIR . 'assets/menu-icon.svg';
        if (!is_readable($file)) {
            return 'dashicons-admin-links';
        }
        $svg = (string) file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own icon.
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /** Whoever manages links holds both; a client's role may only read. */
    private static function can(string $cap): bool
    {
        return current_user_can($cap) || ($cap === Installer::CAP_STATS && current_user_can(Installer::CAP_MANAGE));
    }

    public static function menu(): void
    {
        $top = current_user_can(Installer::CAP_MANAGE) ? Installer::CAP_MANAGE : Installer::CAP_STATS;
        $hooks = [add_menu_page(__('QR Redirect', 'qr-redirect'), __('QR Redirect', 'qr-redirect'), $top, 'qr-redirect', [self::class, 'render'], self::icon(), 27)];
        foreach (self::views() as $slug => [, $label, $cap]) {
            if (!self::can($cap)) {
                continue;
            }
            $hooks[] = add_submenu_page('qr-redirect', $label, $label, $top === Installer::CAP_MANAGE ? Installer::CAP_MANAGE : $cap, $slug, [self::class, 'render']);
        }
        foreach (array_filter($hooks) as $hook) {
            add_action("load-$hook", [self::class, 'assets']);
        }
    }

    public static function render(): void
    {
        $page = sanitize_key(wp_unslash((string) ($_GET['page'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which menu page is open; nothing is changed.
        printf('<div class="wrap banco-wrap qr-redirect-wrap"><div id="qr-redirect-app" data-view="%s"></div></div>', esc_attr(self::views()[$page][0] ?? 'links'));
    }

    public static function assets(): void
    {
        add_action('admin_enqueue_scripts', static function (): void {
            $asset_file = QR_REDIRECT_DIR . 'build/admin.asset.php';
            if (!is_readable($asset_file)) {
                return;
            }
            $asset = require $asset_file;
            wp_enqueue_script('qr-redirect-admin', QR_REDIRECT_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true);
            wp_set_script_translations('qr-redirect-admin', 'qr-redirect', QR_REDIRECT_DIR . 'languages');
            $pages = [];
            foreach (self::views() as $slug => [$view]) {
                $pages[$view] = admin_url("admin.php?page=$slug");
            }
            wp_add_inline_script('qr-redirect-admin', 'window.qrRedirectAdmin = ' . wp_json_encode([
                'site' => wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES),
                'pages' => $pages,
                'restRoot' => esc_url_raw(rest_url()),
                'nonce' => wp_create_nonce('wp_rest'),
                'icon' => QR_REDIRECT_URL . 'assets/icon.svg',
                'canManage' => current_user_can(Installer::CAP_MANAGE),
                'home' => untrailingslashit((string) get_option('home')),
                'prefix' => Settings::prefix(),
                'defaultStatus' => (int) Settings::get('default_status'),
                'qrDefaults' => Options::defaults(),
                'png' => Png::available(),
                'version' => QR_REDIRECT_VERSION,
            ]) . ';', 'before');
            if (is_readable(QR_REDIRECT_DIR . 'build/admin.css')) {
                wp_enqueue_style('qr-redirect-admin', QR_REDIRECT_URL . 'build/admin.css', ['wp-components'], $asset['version']);
            } else {
                wp_enqueue_style('wp-components');
            }
        });

        add_filter('admin_body_class', static fn (string $classes): string => "$classes banco-screen qr-redirect-screen");
    }
}
