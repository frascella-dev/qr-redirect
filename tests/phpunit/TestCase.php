<?php

declare(strict_types=1);

namespace QrRedirect\Tests;

use QrRedirect\Links\Links;
use QrRedirect\Redirect\Request;
use QrRedirect\Settings;

abstract class TestCase extends \WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        global $wpdb;
        // Our tables are created outside the test transaction (dbDelta): empty them by hand.
        $wpdb->query('DELETE FROM ' . Links::table()); // phpcs:ignore
        $wpdb->query('DELETE FROM ' . \QrRedirect\Tracking\Hits::table()); // phpcs:ignore
        delete_option(QR_REDIRECT_OPTION);
        delete_option(Links::INDEX_OPTION);
        Settings::flush();
        Links::flush();
        update_option('home', 'http://example.org');
    }

    /** @param array<string,mixed> $data */
    protected function link(array $data = []): array
    {
        $link = Links::create($data + ['slug' => 'qr', 'target_url' => 'https://frascella.dev/']);
        $this->assertIsArray($link, is_wp_error($link) ? $link->get_error_message() : '');
        return $link;
    }

    /**
     * @param array<string,mixed>  $query
     * @param array<string,string> $headers
     */
    protected function request(string $uri, string $method = 'GET', array $query = [], array $headers = [], string $ip = '203.0.113.42'): Request
    {
        if ($query === [] && str_contains($uri, '?')) {
            parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        }
        $headers += ['user-agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'];
        return new Request($method, $uri, $query, array_change_key_case($headers), $ip);
    }

    /** @param array<string,mixed> $settings */
    protected function settings(array $settings): void
    {
        Settings::update($settings);
    }
}
