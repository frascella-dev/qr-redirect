<?php

/**
 * After every counted human opening, a POST to the address in the settings: JSON with the
 * same fields as qr_redirect_hit_logged, signed X-QR-Redirect-Signature: sha256=<HMAC of the
 * body with the secret>. Non-blocking, a one-second timeout, no retries.
 */

declare(strict_types=1);

namespace QrRedirect\Tracking;

use QrRedirect\Settings;

final class Webhook
{
    /**
     * @param array<string,mixed> $hit
     * @param array<string,mixed> $link
     */
    public static function send(array $hit, array $link): void
    {
        $url = (string) Settings::get('webhook_url');
        if ($url === '') {
            return;
        }
        $body = (string) wp_json_encode(self::payload($hit, $link));
        $headers = ['Content-Type' => 'application/json', 'User-Agent' => 'QR Redirect/' . QR_REDIRECT_VERSION];
        $secret = (string) Settings::get('webhook_secret');
        if ($secret !== '') {
            $headers['X-QR-Redirect-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }
        wp_safe_remote_post($url, [
            'body' => $body,
            'headers' => $headers,
            'timeout' => 1,
            'blocking' => false,
            'redirection' => 0,
        ]);
    }

    /**
     * @param array<string,mixed> $hit
     * @param array<string,mixed> $link
     * @return array<string,mixed>
     */
    public static function payload(array $hit, array $link): array
    {
        return [
            'event' => 'qr_redirect.hit',
            'hit' => $hit,
            'link' => [
                'id' => (int) $link['id'],
                'slug' => (string) $link['slug'],
                'target_url' => (string) $link['target_url'],
            ],
        ];
    }
}
