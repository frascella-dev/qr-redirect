<?php

/**
 * The plugin's settings: one option, read once per request.
 *
 * Sanitising happens here, by type, whatever wrote the value (the admin app, WP-CLI, a
 * test): an unknown key is dropped, a value of the wrong kind falls back to the default.
 */

declare(strict_types=1);

namespace QrRedirect;

final class Settings
{
    /** @var array<string,mixed>|null */
    private static ?array $cache = null;

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            // Links live at /<slug> (empty) or under /<prefix>/<slug>.
            'prefix' => '',
            'default_status' => 302,
            // Also answer /en/qr when Polylang puts the language in the address.
            'language_prefix' => false,
            // Where a disabled link (or, with a prefix, an unknown one) sends people. Empty: a normal 404.
            'fallback_url' => '',
            // The visitor's real IP behind a proxy: never trusted unless named here.
            'ip_header' => '',
            'country_header' => 'CF-IPCountry',
            'exclude_bots' => true,
            'retention_months' => 13,
            'webhook_url' => '',
            'webhook_secret' => '',
            'delete_data' => false,
        ];
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = get_option(QR_REDIRECT_OPTION, []);
            self::$cache = self::sanitize(is_array($stored) ? $stored : []);
        }
        return self::$cache;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? self::defaults()[$key] ?? null;
    }

    /** @param array<string,mixed> $changes */
    public static function update(array $changes): void
    {
        $next = self::sanitize(array_merge(self::all(), $changes));
        update_option(QR_REDIRECT_OPTION, $next, true);
        self::$cache = $next;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** The prefix without slashes, lower case: "go", "go/qr" or "". */
    public static function prefix(): string
    {
        return (string) self::get('prefix');
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function sanitize(array $input): array
    {
        $out = [];
        foreach (self::defaults() as $key => $default) {
            $value = $input[$key] ?? $default;
            $out[$key] = match (true) {
                is_bool($default) => (is_bool($value) ? $value : (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default)),
                $key === 'default_status' => (in_array((int) $value, [301, 302, 307], true) ? (int) $value : $default),
                $key === 'retention_months' => (is_numeric($value) ? max(1, min(120, (int) $value)) : $default),
                $key === 'prefix' => self::sanitize_prefix(is_string($value) ? $value : ''),
                $key === 'fallback_url', $key === 'webhook_url' => self::sanitize_url(is_string($value) ? $value : ''),
                $key === 'ip_header', $key === 'country_header' => self::sanitize_header(is_string($value) ? $value : ''),
                default => (is_string($value) ? sanitize_text_field($value) : $default),
            };
        }
        return $out;
    }

    /** "/Go/QR/" → "go/qr". Each segment as a slug; anything else is dropped. */
    public static function sanitize_prefix(string $value): string
    {
        $segments = array_filter(explode('/', strtolower(trim($value))), static fn (string $s): bool => $s !== '');
        $segments = array_map(static fn (string $s): string => (string) preg_replace('/[^a-z0-9-]/', '', $s), $segments);
        return implode('/', array_filter($segments, static fn (string $s): bool => $s !== ''));
    }

    /** Only http and https, as a destination must be. */
    public static function sanitize_url(string $value): string
    {
        return Url::clean_target($value);
    }

    /** "cf-connecting-ip" → "CF-Connecting-IP" stays as typed; only letters, digits and dashes. */
    public static function sanitize_header(string $value): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9-]/', '', trim($value)), 0, 64);
    }
}
