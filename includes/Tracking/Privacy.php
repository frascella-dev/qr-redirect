<?php

/**
 * The visitor, made anonymous before anything is stored.
 *
 * The IP is never saved: it is cut (IPv4 to /24, IPv6 to /48) and only used, with the
 * User-Agent, to compute HMAC-SHA256 with a salt that lives one day. The next day the salt
 * is new and the old one is gone, so the same person cannot be linked across days, and
 * "unique visitors" only means something within one day.
 */

declare(strict_types=1);

namespace QrRedirect\Tracking;

use QrRedirect\Redirect\Request;
use QrRedirect\Settings;

final class Privacy
{
    public const SALT_OPTION = 'qr_redirect_salt';

    /**
     * The visitor's IP: REMOTE_ADDR, or the header named in the settings when the site is
     * behind a proxy (CF-Connecting-IP…). Never a header by default: anyone can send one.
     */
    public static function client_ip(Request $request): string
    {
        $header = (string) Settings::get('ip_header');
        if ($header !== '') {
            $value = $request->header($header);
            // X-Forwarded-For lists the client first.
            $first = trim(explode(',', $value)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }
        return filter_var($request->remote_addr, FILTER_VALIDATE_IP) !== false ? $request->remote_addr : '';
    }

    /** 203.0.113.42 → 203.0.113.0; 2001:db8:1:2::3 → 2001:db8:1::. Anything else → "". */
    public static function anonymize(string $ip): string
    {
        $packed = @inet_pton($ip); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid address is an answer, not an error.
        if ($packed === false) {
            return '';
        }
        if (strlen($packed) === 4) {
            $packed[3] = "\0";
        } else {
            // An IPv4-mapped IPv6 (::ffff:203.0.113.42) is an IPv4.
            if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
                return self::anonymize((string) inet_ntop(substr($packed, 12)));
            }
            $packed = substr($packed, 0, 6) . str_repeat("\0", 10);
        }
        return (string) inet_ntop($packed);
    }

    public static function visitor_hash(string $anonymous_ip, string $user_agent): string
    {
        return hash_hmac('sha256', $anonymous_ip . '|' . $user_agent, self::salt());
    }

    /** Today's salt (the site's day), created on first use. */
    public static function salt(): string
    {
        $today = wp_date('Y-m-d');
        $stored = get_option(self::SALT_OPTION);
        if (is_array($stored) && ($stored['day'] ?? '') === $today && is_string($stored['key'] ?? null) && $stored['key'] !== '') {
            return (string) base64_decode($stored['key']);
        }
        $key = random_bytes(32);
        // Replacing the option deletes yesterday's salt with it.
        update_option(self::SALT_OPTION, ['day' => $today, 'key' => base64_encode($key)], true);
        return $key;
    }

    /** The daily job: yesterday's salt goes, a new one is made. */
    public static function rotate_salt(): void
    {
        $stored = get_option(self::SALT_OPTION);
        if (!is_array($stored) || ($stored['day'] ?? '') !== wp_date('Y-m-d')) {
            delete_option(self::SALT_OPTION);
            self::salt();
        }
    }
}
