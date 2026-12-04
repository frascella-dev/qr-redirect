<?php

/**
 * The Check button of the settings: asks the site for one of its links, as a visitor
 * would, and reads the answer: the code, the Location, the cache headers.
 *
 * The request carries a one-time token in X-QR-Redirect-Check. When the plugin itself
 * answers, it echoes "X-QR-Redirect-Check: fresh" and records nothing; when the answer
 * lacks it, something in front of WordPress (a caching plugin, the host, Cloudflare)
 * answered from its cache — and a new destination would not reach people.
 */

declare(strict_types=1);

namespace QrRedirect\Rest;

use QrRedirect\Links\Links;
use QrRedirect\Redirect\Router;
use QrRedirect\Redirect\Target;
use QrRedirect\Redirect\Request;

final class Verify
{
    /** @return array<string,mixed> */
    public static function run(string $slug = ''): array
    {
        $link = $slug !== '' ? Links::find_by_slug($slug, true) : null;
        if (!$link) {
            foreach (Links::index()['links'] as $entry) {
                $candidate = is_array($entry) ? $entry : Links::find((int) $entry);
                if ($candidate && !empty($candidate['is_active'])) {
                    $link = $candidate;
                    break;
                }
            }
        }
        if (!$link || empty($link['is_active'])) {
            return ['ok' => false, 'status' => 'no_link', 'message' => __('Create an active link first: the check opens one of them.', 'qr-redirect'), 'checks' => []];
        }

        $url = Links::short_url((string) $link['slug']);
        $token = wp_generate_password(32, false);
        set_transient(Router::CHECK_TRANSIENT, $token, 2 * MINUTE_IN_SECONDS);
        /** The address the check requests: a local copy behind Docker may need another host. */
        $request_url = (string) apply_filters('qr_redirect_loopback_url', $url);
        $response = wp_remote_get($request_url, [
            'redirection' => 0,
            'timeout' => 10,
            'headers' => [Router::CHECK_HEADER => $token, 'User-Agent' => 'Mozilla/5.0 (QR Redirect check)'],
            'sslverify' => (bool) apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter for requests to the site itself.
        ]);
        delete_transient(Router::CHECK_TRANSIENT);

        if (is_wp_error($response)) {
            return ['ok' => false, 'status' => 'error', 'url' => $url, 'message' => sprintf(
                /* translators: %s: the error. */
                __('The site could not reach itself: %s', 'qr-redirect'),
                $response->get_error_message()
            ), 'checks' => []];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $location = (string) wp_remote_retrieve_header($response, 'location');
        $cache_control = strtolower((string) wp_remote_retrieve_header($response, 'cache-control'));
        $fresh = strtolower((string) wp_remote_retrieve_header($response, 'x-qr-redirect-check')) === 'fresh';
        $expected = wp_sanitize_redirect(Target::build($link, new Request('GET', '/', [], [], '')));
        $cache_hit = self::cache_hit($response);

        $checks = [
            [
                'id' => 'code',
                'ok' => $code === (int) $link['status_code'],
                'label' => sprintf(
                    /* translators: 1: the code received, 2: the code expected. */
                    __('Answer code %1$d (expected %2$d)', 'qr-redirect'),
                    $code,
                    (int) $link['status_code']
                ),
            ],
            [
                'id' => 'location',
                'ok' => $location === $expected,
                'label' => $location === $expected ? __('Location is the link’s destination', 'qr-redirect') : sprintf(
                    /* translators: %s: the Location header received. */
                    __('Location is not the link’s destination: %s', 'qr-redirect'),
                    $location !== '' ? $location : '—'
                ),
            ],
            [
                'id' => 'no_store',
                'ok' => str_contains($cache_control, 'no-store'),
                'label' => sprintf(
                    /* translators: %s: the Cache-Control header received. */
                    __('Cache-Control: %s', 'qr-redirect'),
                    $cache_control !== '' ? $cache_control : '—'
                ),
            ],
            [
                'id' => 'fresh',
                'ok' => $fresh && !$cache_hit,
                'label' => $fresh && !$cache_hit
                    ? __('Answered by WordPress, not from a cache', 'qr-redirect')
                    : __('Answer served from a cache: add an exclusion for the links (the README explains how, for each caching plugin and Cloudflare)', 'qr-redirect'),
            ],
        ];
        $ok = !in_array(false, array_column($checks, 'ok'), true);
        return [
            'ok' => $ok,
            'status' => $ok ? 'ok' : 'problems',
            'url' => $url,
            'message' => $ok ? __('The link answers straight from WordPress, without a cache: a new destination applies at once.', 'qr-redirect') : __('Something in front of the link needs attention.', 'qr-redirect'),
            'checks' => $checks,
        ];
    }

    /** @param array<string,mixed> $response */
    private static function cache_hit(array $response): bool
    {
        foreach (['cf-cache-status', 'x-cache', 'x-litespeed-cache', 'x-proxy-cache', 'x-cache-status', 'x-wp-rocket', 'x-srcache-fetch-status', 'x-varnish-cache'] as $name) {
            $value = strtolower((string) wp_remote_retrieve_header($response, $name));
            if ($value !== '' && preg_match('/\bhit\b/', $value)) {
                return true;
            }
        }
        $age = (string) wp_remote_retrieve_header($response, 'age');
        return $age !== '' && (int) $age > 0;
    }
}
