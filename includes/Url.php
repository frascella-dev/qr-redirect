<?php

/**
 * Addresses: what a destination may be, and how query parameters are added to one.
 *
 * A destination is an absolute http or https URL with a host — never javascript:, data:,
 * a relative path or a protocol-relative "//host". wp_http_validate_url() is not used on
 * purpose: it resolves the host in DNS (slow, and offline in tests) and refuses private
 * addresses, which are legitimate destinations on an intranet or a local copy.
 */

declare(strict_types=1);

namespace QrRedirect;

final class Url
{
    public static function is_valid_target(string $url): bool
    {
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return false;
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        // A host of letters, digits, dots and dashes, an IPv4, or a bracketed IPv6.
        $host = (string) $parts['host'];
        if (str_starts_with($host, '[')) {
            return filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }
        $ascii = '/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i';
        if (preg_match($ascii, $host)) {
            return true;
        }
        // An internationalised domain (caffè.it): valid when its punycode form is.
        $puny = function_exists('idn_to_ascii') ? idn_to_ascii($host) : false;
        return is_string($puny) && (bool) preg_match($ascii, $puny);
    }

    /** The cleaned destination, or '' when it cannot be one. */
    public static function clean_target(string $url): string
    {
        $url = trim($url);
        if (!self::is_valid_target($url)) {
            return '';
        }
        $clean = esc_url_raw($url, ['http', 'https']);
        return self::is_valid_target($clean) ? $clean : '';
    }

    /**
     * Adds parameters that the URL does not already have: an existing one is never replaced.
     * The fragment (#…) stays at the end.
     *
     * @param array<string,string|array<mixed>> $params
     */
    public static function add_missing(string $url, array $params): string
    {
        if ($params === []) {
            return $url;
        }
        $fragment = '';
        $hash = strpos($url, '#');
        if ($hash !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }
        $existing = [];
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        if ($query !== '') {
            parse_str($query, $existing);
        }
        $add = [];
        foreach ($params as $key => $value) {
            $key = (string) $key;
            if ($key === '' || array_key_exists($key, $existing) || $value === '' || $value === []) {
                continue;
            }
            $add[$key] = $value;
        }
        if ($add === []) {
            return $url . $fragment;
        }
        $glue = $query === '' ? (str_ends_with($url, '?') ? '' : '?') : '&';
        return $url . $glue . http_build_query($add, '', '&', PHP_QUERY_RFC3986) . $fragment;
    }
}
