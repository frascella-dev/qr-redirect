<?php

/**
 * The other way round from the slug check: a page (or post) whose address is a short link's.
 * The link answers first, so the page cannot be reached at that address: say so in the
 * editor — a notice in the block editor, an admin notice in the classic one.
 *
 * Only without a prefix: with one, links and pages never share an address.
 */

declare(strict_types=1);

namespace QrRedirect\Admin;

use QrRedirect\Links\Links;
use QrRedirect\Settings;

final class Conflicts
{
    public static function boot(): void
    {
        add_action('enqueue_block_editor_assets', [self::class, 'block_editor']);
        add_action('admin_notices', [self::class, 'classic_notice']);
    }

    /** @return list<string> */
    private static function slugs(): array
    {
        if (Settings::prefix() !== '') {
            return [];
        }
        return array_map('strval', array_keys(Links::index()['links']));
    }

    private static function message(): string
    {
        /* translators: %s: the short link's address. */
        return __('A short link of QR Redirect uses the same address, %s: the link answers first and this page cannot be reached there. Change this page’s slug, or the link’s.', 'qr-redirect');
    }

    /** Watches the slug as it is edited, and warns while it matches a link. */
    public static function block_editor(): void
    {
        $slugs = self::slugs();
        if ($slugs === [] || count($slugs) > 5000) {
            return;
        }
        wp_register_script('qr-redirect-conflicts', false, ['wp-data', 'wp-notices', 'wp-editor', 'wp-dom-ready'], QR_REDIRECT_VERSION, true);
        wp_enqueue_script('qr-redirect-conflicts');
        $data = wp_json_encode([
            'slugs' => $slugs,
            'home' => untrailingslashit((string) get_option('home')),
            'message' => self::message(),
        ]);
        wp_add_inline_script('qr-redirect-conflicts', <<<JS
(function (cfg) {
    var shown = null;
    wp.domReady(function () {
        wp.data.subscribe(function () {
            var editor = wp.data.select('core/editor');
            if (!editor || !editor.getCurrentPostType) { return; }
            var slug = (editor.getEditedPostSlug && editor.getEditedPostSlug()) || '';
            slug = String(slug).toLowerCase();
            var hit = cfg.slugs.indexOf(slug) !== -1 ? slug : null;
            if (hit === shown) { return; }
            var notices = wp.data.dispatch('core/notices');
            notices.removeNotice('qr-redirect-conflict');
            shown = hit;
            if (hit) {
                notices.createWarningNotice(cfg.message.replace('%s', cfg.home + '/' + hit), { id: 'qr-redirect-conflict', isDismissible: true });
            }
        });
    });
})($data);
JS);
    }

    public static function classic_notice(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->base !== 'post' || $screen->is_block_editor() || empty($_GET['post'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which post is open.
            return;
        }
        $post = get_post(absint($_GET['post'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!$post || $post->post_name === '' || !in_array(strtolower($post->post_name), self::slugs(), true)) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html(sprintf(self::message(), untrailingslashit((string) get_option('home')) . '/' . $post->post_name))
        );
    }
}
