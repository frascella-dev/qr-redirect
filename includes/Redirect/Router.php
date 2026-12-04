<?php

/**
 * Answers the short links, on `init` at priority 0: before Polylang chooses a language,
 * before redirect_canonical, before WordPress looks for a page.
 *
 * resolve() decides (and is what the tests call); intercept() sends the answer, closes the
 * connection, then records the opening and exits.
 */

declare(strict_types=1);

namespace QrRedirect\Redirect;

use QrRedirect\Links\Links;
use QrRedirect\Links\Slug;
use QrRedirect\Settings;
use QrRedirect\Tracking\Hits;

final class Router
{
    /** The header the Settings → Check button sends, to be told apart from a visitor. */
    public const CHECK_HEADER = 'x-qr-redirect-check';

    public static function boot(): void
    {
        add_action('init', [self::class, 'intercept'], 0);
    }

    public static function intercept(): void
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) {
            return;
        }
        $request = Request::from_globals();
        $decision = self::resolve($request);
        if ($decision === null) {
            return;
        }
        $check = self::is_check($request);
        if ($decision->link !== null) {
            /** Just before a link's redirect is sent. */
            do_action('qr_redirect_before_redirect', $decision->link, $decision->location);
        }
        Responder::send($decision, $check);
        if ($decision->link !== null && !$check) {
            Hits::record($decision->link, $request);
        }
        exit;
    }

    /** What to answer, or null to let WordPress carry on. */
    public static function resolve(Request $request): ?Decision
    {
        if ($request->method !== 'GET' && $request->method !== 'HEAD') {
            return null;
        }
        $path = $request->relative_path((string) wp_parse_url((string) get_option('home'), PHP_URL_PATH));
        if ($path === null || $path === '') {
            return null;
        }
        $segments = explode('/', $path);

        // /en/qr → qr, when Polylang puts languages in the address and the setting allows it.
        if (Settings::get('language_prefix') && count($segments) > 1 && in_array($segments[0], Slug::language_slugs(), true)) {
            array_shift($segments);
        }

        $prefix = Settings::prefix();
        if ($prefix !== '') {
            // With a prefix, everything under it is ours: an unknown link falls back too.
            $prefix_segments = explode('/', $prefix);
            if (count($segments) <= count($prefix_segments) || array_slice($segments, 0, count($prefix_segments)) !== $prefix_segments) {
                return null;
            }
            $rest = array_slice($segments, count($prefix_segments));
            $slug = count($rest) === 1 ? $rest[0] : '';
            $link = Slug::is_valid($slug) ? Links::find_by_slug($slug) : null;
            if (!$link || empty($link['is_active'])) {
                return self::fallback();
            }
        } else {
            // Without one, only a single segment that is a registered slug.
            if (count($segments) !== 1 || !Slug::is_valid($segments[0])) {
                return null;
            }
            $link = Links::find_by_slug($segments[0]);
            if (!$link) {
                return null;
            }
            if (empty($link['is_active'])) {
                return self::fallback();
            }
        }

        return new Decision((int) $link['status_code'], Target::build($link, $request), $link);
    }

    private static function fallback(): ?Decision
    {
        $url = (string) Settings::get('fallback_url');
        return $url !== '' ? new Decision(302, $url, null) : null;
    }

    /** The Settings → Check request: answered as usual, marked, and not recorded. */
    public static function is_check(Request $request): bool
    {
        $sent = $request->header(self::CHECK_HEADER);
        if ($sent === '') {
            return false;
        }
        $minute = intdiv(time(), 60);
        return hash_equals(self::check_token($minute), $sent) || hash_equals(self::check_token($minute - 1), $sent);
    }

    /**
     * The check's token for a minute: an HMAC with the site's salt, nothing stored. A token
     * kept in a transient would not reach the web process when the check runs from WP-CLI
     * and the object cache is per process (APCu, as on CloudGround).
     */
    public static function check_token(?int $minute = null): string
    {
        return hash_hmac('sha256', 'qr-redirect-check|' . ($minute ?? intdiv(time(), 60)), wp_salt('nonce'));
    }
}
