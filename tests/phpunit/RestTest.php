<?php

declare(strict_types=1);

namespace QrRedirect\Tests;

use QrRedirect\Install\Installer;
use WP_REST_Request;

/**
 * The API: who may do what, and the cookie's nonce.
 */
final class RestTest extends TestCase
{
    private int $admin;
    private int $client;
    private int $editor;

    public function set_up(): void
    {
        parent::set_up();
        global $wp_rest_server;
        $wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        do_action('rest_api_init', $wp_rest_server);
        $this->admin = self::factory()->user->create(['role' => 'administrator']);
        $this->editor = self::factory()->user->create(['role' => 'editor']);
        // A client: may read the statistics, not change the links.
        add_role('qr_client', 'Client', ['read' => true, Installer::CAP_STATS => true]);
        $this->client = self::factory()->user->create(['role' => 'qr_client']);
    }

    public function tear_down(): void
    {
        remove_role('qr_client');
        parent::tear_down();
    }

    /** @param array<string,mixed> $body */
    private function call(string $method, string $route, array $body = [], array $query = []): \WP_REST_Response
    {
        $request = new WP_REST_Request($method, '/qr-redirect/v1' . $route);
        if ($body !== []) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body));
        }
        $request->set_query_params($query);
        return rest_do_request($request);
    }

    public function test_anonymous_gets_nothing(): void
    {
        wp_set_current_user(0);
        $this->assertSame(401, $this->call('GET', '/links')->get_status());
        $this->assertSame(401, $this->call('GET', '/stats')->get_status());
        $this->assertSame(401, $this->call('POST', '/links', ['slug' => 'x', 'target_url' => 'https://example.com/'])->get_status());
    }

    public function test_an_editor_without_the_capability_gets_nothing(): void
    {
        wp_set_current_user($this->editor);
        $this->assertSame(403, $this->call('GET', '/links')->get_status());
        $this->assertSame(403, $this->call('GET', '/settings')->get_status());
    }

    public function test_a_client_reads_but_cannot_change(): void
    {
        $link = $this->link();
        wp_set_current_user($this->client);
        $this->assertSame(200, $this->call('GET', '/links')->get_status());
        $this->assertSame(200, $this->call('GET', '/stats')->get_status());
        $this->assertSame(200, $this->call('GET', "/links/{$link['id']}/stats")->get_status());
        $this->assertSame(403, $this->call('PATCH', "/links/{$link['id']}", ['target_url' => 'https://evil.example/'])->get_status());
        $this->assertSame(403, $this->call('POST', '/links', ['slug' => 'x', 'target_url' => 'https://example.com/'])->get_status());
        $this->assertSame(403, $this->call('DELETE', "/links/{$link['id']}")->get_status());
        $this->assertSame(403, $this->call('GET', '/settings')->get_status());
        $this->assertSame(403, $this->call('POST', '/qr/preview', ['slug' => 'qr'])->get_status());
    }

    public function test_admin_crud(): void
    {
        wp_set_current_user($this->admin);
        $created = $this->call('POST', '/links', ['slug' => 'QR', 'target_url' => 'https://frascella.dev/', 'utm_source' => 'biglietto', 'hits_total' => 999]);
        $this->assertSame(201, $created->get_status());
        $link = $created->get_data();
        $this->assertSame('qr', $link['slug']);
        $this->assertSame(0, $link['hits_total'], 'Counters are not writable.');
        $this->assertSame('http://example.org/qr', $link['short_url']);

        $this->assertSame(409, $this->call('POST', '/links', ['slug' => 'qr', 'target_url' => 'https://frascella.dev/'])->get_status());
        $this->assertSame(400, $this->call('POST', '/links', ['slug' => 'x', 'target_url' => 'javascript:alert(1)'])->get_status());

        $updated = $this->call('PATCH', "/links/{$link['id']}", ['target_url' => 'https://frascella.dev/lavori/']);
        $this->assertSame('https://frascella.dev/lavori/', $updated->get_data()['target_url']);

        $bulk = $this->call('POST', '/links/bulk', ['action' => 'deactivate', 'ids' => [$link['id']]]);
        $this->assertSame([$link['id']], $bulk->get_data()['done']);
        $this->assertFalse($this->call('GET', "/links/{$link['id']}")->get_data()['is_active']);

        $this->assertSame(200, $this->call('DELETE', "/links/{$link['id']}")->get_status());
        $this->assertSame(404, $this->call('GET', "/links/{$link['id']}")->get_status());
    }

    public function test_slug_check_and_settings(): void
    {
        wp_set_current_user($this->admin);
        self::factory()->post->create(['post_type' => 'page', 'post_name' => 'contatti', 'post_status' => 'publish', 'post_title' => 'Contatti']);
        $check = $this->call('GET', '/slug-check', [], ['slug' => 'Contatti'])->get_data();
        $this->assertFalse($check['ok']);
        $this->assertSame('qr_redirect_slug_conflict_post', $check['code']);
        $this->assertTrue($this->call('GET', '/slug-check', [], ['slug' => 'menu'])->get_data()['ok']);

        $this->assertSame(409, $this->call('POST', '/settings', ['prefix' => 'contatti'])->get_status());
        $this->assertSame(400, $this->call('POST', '/settings', ['fallback_url' => 'javascript:x'])->get_status());
        $saved = $this->call('POST', '/settings', ['prefix' => '/Go/', 'retention_months' => 6, 'unknown' => 1])->get_data();
        $this->assertSame('go', $saved['settings']['prefix']);
        $this->assertSame(6, $saved['settings']['retention_months']);
        $this->assertArrayNotHasKey('unknown', $saved['settings']);

        // Back to no prefix: links that now meet a page are named.
        $this->link(['slug' => 'menu']);
        self::factory()->post->create(['post_type' => 'page', 'post_name' => 'menu', 'post_status' => 'publish']);
        $back = $this->call('POST', '/settings', ['prefix' => ''])->get_data();
        $this->assertSame(['menu'], array_column($back['conflicts'], 'slug'));
    }

    public function test_the_cookie_needs_its_nonce(): void
    {
        global $wp_rest_auth_cookie;
        wp_set_current_user($this->admin);
        $wp_rest_auth_cookie = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- as WordPress sets it for a logged-in cookie.
        unset($_REQUEST['_wpnonce'], $_SERVER['HTTP_X_WP_NONCE']);
        $result = @rest_cookie_check_errors(null);
        $this->assertTrue($result, 'Without a nonce the cookie is ignored…');
        $this->assertSame(0, get_current_user_id(), '…and the request is anonymous.');
        $this->assertSame(401, $this->call('GET', '/links')->get_status());

        wp_set_current_user($this->admin);
        $_SERVER['HTTP_X_WP_NONCE'] = 'not-a-nonce';
        $this->assertWPError(@rest_cookie_check_errors(null));

        wp_set_current_user($this->admin);
        $_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce('wp_rest');
        $this->assertTrue(@rest_cookie_check_errors(null));
        $this->assertSame($this->admin, get_current_user_id());
        $this->assertSame(200, $this->call('GET', '/links')->get_status());
        unset($_SERVER['HTTP_X_WP_NONCE']);
        $wp_rest_auth_cookie = false; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    public function test_qr_endpoints(): void
    {
        $link = $this->link();
        wp_set_current_user($this->client);
        $svg = $this->call('GET', "/links/{$link['id']}/qr", [], ['format' => 'svg', 'style' => 'dots', 'ecc' => 'h']);
        $this->assertSame(200, $svg->get_status());
        $this->assertSame('image/svg+xml', $svg->get_headers()['Content-Type']);
        $this->assertStringContainsString('<circle', $svg->get_data()['qr_redirect_raw']);

        wp_set_current_user($this->admin);
        $preview = $this->call('POST', '/qr/preview', ['slug' => 'qr', 'options' => ['ecc' => 'Q', 'uppercase' => true]])->get_data();
        $this->assertSame('HTTP://EXAMPLE.ORG/QR', $preview['meta']['text']);
        $this->assertSame('alphanumeric', $preview['meta']['mode']);
        $this->assertSame(25, $preview['meta']['recovery']);
        $this->assertStringStartsWith('<svg', $preview['svg']);
    }
}
