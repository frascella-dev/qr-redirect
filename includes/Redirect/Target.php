<?php

/**
 * The final destination of a link:
 *   1. its target_url;
 *   2. its UTM parameters, only those the destination does not have already;
 *   3. with pass_query, the request's own parameters (not src), again without replacing any;
 *   4. the qr_redirect_target_url filter.
 * Nothing in the request can change the host or the path: it can only add parameters.
 */

declare(strict_types=1);

namespace QrRedirect\Redirect;

use QrRedirect\Links\Links;
use QrRedirect\Url;

final class Target
{
    /** @param array<string,mixed> $link */
    public static function build(array $link, Request $request): string
    {
        $url = (string) $link['target_url'];

        $utm = [];
        foreach (Links::UTM as $key) {
            $value = (string) ($link[$key] ?? '');
            if ($value !== '') {
                $utm[$key] = $value;
            }
        }
        $url = Url::add_missing($url, $utm);

        if (!empty($link['pass_query'])) {
            $query = array_filter(
                $request->query,
                static fn ($key): bool => strtolower((string) $key) !== 'src',
                ARRAY_FILTER_USE_KEY
            );
            $url = Url::add_missing($url, $query);
        }

        /**
         * The destination, just before the redirect.
         *
         * @param string              $url     The destination, with UTM and forwarded parameters.
         * @param array<string,mixed> $link    The link.
         * @param array<string,mixed> $request method, uri, query, headers.
         */
        $filtered = apply_filters('qr_redirect_target_url', $url, $link, $request->to_array());
        // A filter can send people elsewhere, but only to an http(s) address.
        return is_string($filtered) && Url::is_valid_target($filtered) ? $filtered : $url;
    }
}
