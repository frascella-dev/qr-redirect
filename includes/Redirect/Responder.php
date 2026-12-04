<?php

/**
 * Sends the redirect and closes the connection, so the visitor is on the way before the
 * opening is written: fastcgi_finish_request() (PHP-FPM), litespeed_finish_request()
 * (LiteSpeed), or an empty body with Content-Length: 0 and Connection: close.
 */

declare(strict_types=1);

namespace QrRedirect\Redirect;

final class Responder
{
    /**
     * The headers of the answer, besides the status line.
     *
     * @return array<string,string>
     */
    public static function headers(Decision $decision, bool $check = false): array
    {
        $headers = [
            'Location' => wp_sanitize_redirect($decision->location),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => 'Thu, 01 Jan 1970 00:00:00 GMT',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Length' => '0',
        ];
        if ($check) {
            $headers['X-QR-Redirect-Check'] = 'fresh';
        }
        return $headers;
    }

    public static function send(Decision $decision, bool $check = false): void
    {
        // For the caching plugins that look for it (WP Rocket, W3 Total Cache, WP Super Cache…).
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the caching plugins' own constant.
        }
        // LiteSpeed Cache's own switch.
        do_action('litespeed_control_set_nocache', 'qr-redirect'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's hook.

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            status_header($decision->status);
            foreach (self::headers($decision, $check) as $name => $value) {
                header("$name: $value", true);
            }
        }
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            if (!headers_sent()) {
                header('Connection: close');
            }
            flush();
        }
    }
}
