<?php

declare(strict_types=1);

namespace QrRedirect\Tests;

use QrRedirect\Redirect\Decision;
use QrRedirect\Redirect\Responder;
use QrRedirect\Redirect\Router;
use QrRedirect\Redirect\Target;

/**
 * Which addresses are answered, with what code and headers, and where they lead.
 */
final class RouterTest extends TestCase
{
    /** @return array<string,array{0:string,1:bool}> */
    public static function addresses(): array
    {
        return [
            'lower case' => ['/qr', true],
            'upper case, as on the printed QR' => ['/QR', true],
            'mixed case' => ['/Qr', true],
            'trailing slash' => ['/qr/', true],
            'double slash' => ['//qr//', true],
            'query string' => ['/qr?src=card&x=1', true],
            'fragment' => ['/qr#top', true],
            'index.php permalinks' => ['/index.php/qr', true],
            'encoded' => ['/%71r', true],
            'another page' => ['/chi-sono', false],
            'two segments' => ['/blog/qr', false],
            'prefix of the slug' => ['/q', false],
            'longer than the slug' => ['/qrx', false],
            'home' => ['/', false],
            'language prefix, setting off' => ['/en/qr', false],
        ];
    }

    /** @dataProvider addresses */
    public function test_matches_the_slug_whatever_the_case_and_the_trimmings(string $uri, bool $matches): void
    {
        $this->link();
        $decision = Router::resolve($this->request($uri));
        $this->assertSame($matches, $decision !== null, $uri);
    }

    public function test_only_get_and_head(): void
    {
        $this->link();
        $this->assertNotNull(Router::resolve($this->request('/qr', 'HEAD')));
        $this->assertNull(Router::resolve($this->request('/qr', 'POST')));
    }

    public function test_site_in_a_subfolder(): void
    {
        $this->link();
        update_option('home', 'http://example.org/blog');
        $this->assertNotNull(Router::resolve($this->request('/blog/qr')));
        $this->assertNotNull(Router::resolve($this->request('/BLOG/QR/')));
        $this->assertNull(Router::resolve($this->request('/qr')), 'Outside the folder: not ours.');
        $this->assertNull(Router::resolve($this->request('/blog')));
    }

    public function test_with_a_prefix_only_under_it(): void
    {
        $this->settings(['prefix' => '/Go/']);
        $this->link();
        $this->assertNotNull(Router::resolve($this->request('/go/qr')));
        $this->assertNotNull(Router::resolve($this->request('/GO/QR')));
        $this->assertNull(Router::resolve($this->request('/qr')));
        $this->assertNull(Router::resolve($this->request('/go')));
        $this->assertNull(Router::resolve($this->request('/go/unknown')), 'No fallback: WordPress answers.');

        $this->settings(['prefix' => 'go/qr']);
        $this->link(['slug' => 'menu', 'target_url' => 'https://example.com/menu']);
        $this->assertSame('https://example.com/menu', Router::resolve($this->request('/go/qr/menu'))?->location);
    }

    public function test_language_prefix_when_the_setting_is_on(): void
    {
        $this->link();
        add_filter('qr_redirect_language_slugs', static fn () => ['it', 'en']);
        $this->assertNull(Router::resolve($this->request('/en/qr')));
        $this->settings(['language_prefix' => true]);
        $this->assertNotNull(Router::resolve($this->request('/en/qr')));
        $this->assertNotNull(Router::resolve($this->request('/EN/QR/')));
        $this->assertNull(Router::resolve($this->request('/de/qr')), 'Not a language of the site.');
        $this->assertNull(Router::resolve($this->request('/en')), 'The language home is not a link.');
    }

    public function test_disabled_link_falls_back_or_is_left_alone(): void
    {
        $link = $this->link(['is_active' => false]);
        $this->assertNull(Router::resolve($this->request('/qr')));

        $this->settings(['fallback_url' => 'https://frascella.dev/contatti/']);
        $decision = Router::resolve($this->request('/qr'));
        $this->assertSame(302, $decision?->status);
        $this->assertSame('https://frascella.dev/contatti/', $decision?->location);
        $this->assertNull($decision?->link, 'The fallback is not an opening of the link.');

        // Without a prefix an unknown address is a page of the site, never the fallback.
        $this->assertNull(Router::resolve($this->request('/chi-sono')));
        // With one, everything under it is ours.
        $this->settings(['prefix' => 'go']);
        $this->assertSame('https://frascella.dev/contatti/', Router::resolve($this->request('/go/nothing'))?->location);
        unset($link);
    }

    public function test_status_codes(): void
    {
        $this->assertSame(302, $this->link()['status_code'], 'The default.');
        foreach ([302, 307, 301] as $code) {
            \QrRedirect\Links\Links::update((int) \QrRedirect\Links\Links::find_by_slug('qr', true)['id'], ['status_code' => $code]);
            $this->assertSame($code, Router::resolve($this->request('/qr'))?->status);
        }
        $this->assertWPError(\QrRedirect\Links\Links::update((int) \QrRedirect\Links\Links::find_by_slug('qr', true)['id'], ['status_code' => 308]));
    }

    public function test_response_headers(): void
    {
        $headers = Responder::headers(new Decision(302, 'https://frascella.dev/?utm_source=biglietto', null));
        $this->assertSame('https://frascella.dev/?utm_source=biglietto', $headers['Location']);
        $this->assertSame('no-store, no-cache, must-revalidate, max-age=0', $headers['Cache-Control']);
        $this->assertSame('no-cache', $headers['Pragma']);
        $this->assertSame('noindex, nofollow', $headers['X-Robots-Tag']);
        $this->assertSame('0', $headers['Content-Length']);
        $this->assertArrayNotHasKey('X-QR-Redirect-Check', $headers);
        $this->assertSame('fresh', Responder::headers(new Decision(302, 'https://a.b/', null), true)['X-QR-Redirect-Check']);
    }

    public function test_a_location_cannot_carry_a_header(): void
    {
        $headers = Responder::headers(new Decision(302, "https://a.b/\r\nSet-Cookie: x=1", null));
        $this->assertStringNotContainsString("\n", $headers['Location']);
        $this->assertStringNotContainsString("\r", $headers['Location']);
    }

    public function test_utm_are_added_but_never_replace_the_destinations_own(): void
    {
        $link = $this->link(['target_url' => 'https://frascella.dev/?utm_source=sito#lavori', 'utm_source' => 'biglietto', 'utm_medium' => 'qr', 'utm_campaign' => 'cinetico']);
        $this->assertSame(
            'https://frascella.dev/?utm_source=sito&utm_medium=qr&utm_campaign=cinetico#lavori',
            Target::build($link, $this->request('/qr'))
        );
    }

    public function test_pass_query_adds_the_requests_parameters_except_src(): void
    {
        $link = $this->link(['target_url' => 'https://frascella.dev/?lang=it', 'utm_source' => 'biglietto', 'pass_query' => true]);
        $target = Target::build($link, $this->request('/qr?src=card&lang=en&tavolo=4&utm_source=altro'));
        $this->assertSame('https://frascella.dev/?lang=it&utm_source=biglietto&tavolo=4', $target);

        $link = $this->link(['slug' => 'menu', 'target_url' => 'https://frascella.dev/', 'pass_query' => false]);
        $this->assertSame('https://frascella.dev/', Target::build($link, $this->request('/menu?tavolo=4')));
    }

    public function test_the_request_cannot_change_the_host(): void
    {
        $link = $this->link(['pass_query' => true]);
        $target = Target::build($link, $this->request('/qr?x=//evil.example&@evil.example=1'));
        $this->assertStringStartsWith('https://frascella.dev/?', $target);
        $this->assertSame('frascella.dev', wp_parse_url($target, PHP_URL_HOST));
    }

    public function test_the_target_filter(): void
    {
        $link = $this->link();
        add_filter('qr_redirect_target_url', static fn (string $url, array $l, array $r): string => $url . '#from-' . $r['method'], 10, 3);
        $this->assertSame('https://frascella.dev/#from-GET', Target::build($link, $this->request('/qr')));

        // A filter cannot send people to javascript: or data:: the unfiltered destination stays.
        add_filter('qr_redirect_target_url', static fn (): string => 'javascript:alert(1)', 20);
        $this->assertSame('https://frascella.dev/', Target::build($link, $this->request('/qr')));
    }

    public function test_the_index_answers_without_queries(): void
    {
        global $wpdb;
        $this->link();
        \QrRedirect\Links\Links::index();
        $before = $wpdb->num_queries;
        Router::resolve($this->request('/qr'));
        Router::resolve($this->request('/not-a-link'));
        $this->assertSame($before, $wpdb->num_queries);
    }

    public function test_a_new_destination_applies_at_once(): void
    {
        $link = $this->link();
        \QrRedirect\Links\Links::update((int) $link['id'], ['target_url' => 'https://frascella.dev/lavori/']);
        $this->assertSame('https://frascella.dev/lavori/', Router::resolve($this->request('/qr'))?->location);
    }

    public function test_the_check_is_told_apart_without_storage(): void
    {
        $this->assertFalse(Router::is_check($this->request('/qr')));
        $this->assertFalse(Router::is_check($this->request('/qr', 'GET', [], ['x-qr-redirect-check' => 'guess'])));
        $this->assertTrue(Router::is_check($this->request('/qr', 'GET', [], ['x-qr-redirect-check' => Router::check_token()])));
        $this->assertTrue(Router::is_check($this->request('/qr', 'GET', [], ['x-qr-redirect-check' => Router::check_token(intdiv(time(), 60) - 1)])), 'A minute boundary in between.');
        $this->assertFalse(Router::is_check($this->request('/qr', 'GET', [], ['x-qr-redirect-check' => Router::check_token(intdiv(time(), 60) - 5)])), 'Old tokens expire.');
    }
}
