<?php

/**
 * A REST answer that is not JSON (an SVG, a PNG, a CSV): sent as it is, with its own type.
 */

declare(strict_types=1);

namespace QrRedirect\Rest;

use WP_REST_Response;

final class Raw
{
    private static bool $hooked = false;

    public static function response(string $body, string $type, string $filename = ''): WP_REST_Response
    {
        $response = new WP_REST_Response(['qr_redirect_raw' => $body]);
        $response->header('Content-Type', $type);
        $response->header('Cache-Control', 'no-store');
        $response->header('X-Content-Type-Options', 'nosniff');
        if ($filename !== '') {
            $response->header('Content-Disposition', 'attachment; filename="' . sanitize_file_name($filename) . '"');
        }
        if (str_starts_with($type, 'image/svg')) {
            // An SVG opened from the API is a picture, never a page that runs scripts.
            $response->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'");
        }
        if (!self::$hooked) {
            self::$hooked = true;
            add_filter('rest_pre_serve_request', [self::class, 'serve'], 10, 2);
        }
        return $response;
    }

    /** WordPress has sent the headers; print the body instead of its JSON. */
    public static function serve(bool $served, mixed $result): bool
    {
        if ($served || !$result instanceof \WP_HTTP_Response) {
            return $served;
        }
        $data = $result->get_data();
        if (!is_array($data) || !array_key_exists('qr_redirect_raw', $data) || count($data) !== 1) {
            return $served;
        }
        echo $data['qr_redirect_raw']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an image or a CSV, with its own Content-Type and nosniff.
        return true;
    }
}
