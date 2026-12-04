<?php

declare(strict_types=1);

namespace QrRedirect\Tests;

use QrRedirect\Links\Links;
use QrRedirect\Links\Slug;

/**
 * Saving links: slugs, destinations, conflicts with the site's own addresses.
 */
final class LinksTest extends TestCase
{
    public function test_slugs_are_stored_in_lower_case(): void
    {
        $link = $this->link(['slug' => '/QR/']);
        $this->assertSame('qr', $link['slug']);
        $this->assertSame('http://example.org/qr', Links::short_url('qr'));
    }

    /** @return array<string,array{0:string}> */
    public static function bad_slugs(): array
    {
        return [
            'empty' => [''],
            'starts with a dash' => ['-qr'],
            'underscore' => ['q_r'],
            'space' => ['q r'],
            'slash inside' => ['a/b'],
            'accent' => ['caffè'],
            'too long' => [str_repeat('a', 65)],
        ];
    }

    /** @dataProvider bad_slugs */
    public function test_invalid_slugs(string $slug): void
    {
        $this->assertWPError(Links::create(['slug' => $slug, 'target_url' => 'https://example.com/']));
    }

    /** @return array<string,array{0:string}> */
    public static function bad_targets(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html;base64,PHNjcmlwdD4='],
            'relative' => ['/contatti/'],
            'protocol-relative' => ['//evil.example/'],
            'ftp' => ['ftp://example.com/file'],
            'no host' => ['https://'],
            'spaces' => ['https://exa mple.com/'],
            'line break' => ["https://example.com/\r\nX: 1"],
        ];
    }

    /** @dataProvider bad_targets */
    public function test_only_http_destinations(string $target): void
    {
        $result = Links::create(['slug' => 'qr', 'target_url' => $target]);
        $this->assertWPError($result);
        $this->assertSame('qr_redirect_target_invalid', $result->get_error_code());
    }

    public function test_good_destinations(): void
    {
        foreach (['https://frascella.dev/', 'http://localhost:8090/x?y=1#z', 'https://[2001:db8::1]/', 'https://caffè.it/menu'] as $i => $url) {
            $this->assertIsArray(Links::create(['slug' => "ok-$i", 'target_url' => $url]), $url);
        }
    }

    public function test_unique_slug(): void
    {
        $this->link();
        $error = Links::create(['slug' => 'QR', 'target_url' => 'https://example.com/']);
        $this->assertSame('qr_redirect_slug_taken', $error->get_error_code());
    }

    public function test_reserved_paths_and_languages(): void
    {
        foreach (['wp-admin', 'wp-json', 'feed', 'sitemap', 'robots.txt', 'favicon.ico'] as $slug) {
            if (Slug::is_valid($slug)) {
                $this->assertSame('qr_redirect_slug_reserved', Slug::check($slug)?->get_error_code(), $slug);
            } else {
                $this->assertSame('qr_redirect_slug_invalid', Slug::check($slug)?->get_error_code(), $slug);
            }
        }
        add_filter('qr_redirect_language_slugs', static fn () => ['it', 'en']);
        $this->assertSame('qr_redirect_slug_reserved', Slug::check('en')?->get_error_code());
    }

    public function test_a_page_or_a_term_with_the_same_slug_blocks_it(): void
    {
        self::factory()->post->create(['post_type' => 'page', 'post_name' => 'contatti', 'post_status' => 'publish']);
        self::factory()->post->create(['post_type' => 'post', 'post_name' => 'novita', 'post_status' => 'future', 'post_date' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS)]);
        self::factory()->post->create(['post_type' => 'page', 'post_name' => 'bozza', 'post_status' => 'draft']);
        self::factory()->term->create(['taxonomy' => 'category', 'slug' => 'eventi', 'name' => 'Eventi']);

        $this->assertSame('qr_redirect_slug_conflict_post', Slug::check('contatti')?->get_error_code());
        $this->assertSame('qr_redirect_slug_conflict_post', Slug::check('novita')?->get_error_code());
        $this->assertNull(Slug::check('bozza'), 'A draft has no address yet.');
        $this->assertSame('qr_redirect_slug_conflict_term', Slug::check('eventi')?->get_error_code());

        // With a prefix, links and pages never meet.
        $this->settings(['prefix' => 'go']);
        $this->assertNull(Slug::check('contatti'));
        // The prefix itself must be free.
        $this->assertSame('qr_redirect_prefix_conflict', Slug::check_prefix('contatti')?->get_error_code());
        $this->assertNull(Slug::check_prefix('go'));
    }

    public function test_keeping_its_own_slug_is_not_a_conflict(): void
    {
        $link = $this->link();
        $this->assertIsArray(Links::update((int) $link['id'], ['slug' => 'qr', 'note' => 'x']));
        $this->assertNull(Slug::check('qr', (int) $link['id']));
    }

    public function test_save_and_delete_hooks(): void
    {
        $events = [];
        add_action('qr_redirect_link_saved', static function (array $link, bool $is_new) use (&$events): void {
            $events[] = [$is_new ? 'new' : 'saved', $link['slug']];
        }, 10, 2);
        add_action('qr_redirect_link_deleted', static function (int $id) use (&$events): void {
            $events[] = ['deleted', $id];
        });
        $link = $this->link();
        Links::update((int) $link['id'], ['target_url' => 'https://example.com/']);
        Links::delete((int) $link['id']);
        $this->assertSame([['new', 'qr'], ['saved', 'qr'], ['deleted', (int) $link['id']]], $events);
        $this->assertNull(Links::find_by_slug('qr'), 'The index forgot it.');
    }

    public function test_query_search_and_state(): void
    {
        $this->link();
        $this->link(['slug' => 'menu', 'target_url' => 'https://ristorante.example/menu', 'is_active' => false]);
        $this->assertSame(2, Links::query()['total']);
        $this->assertSame(['menu'], array_column(Links::query(['search' => 'ristorante'])['items'], 'slug'));
        $this->assertSame(['menu'], array_column(Links::query(['status' => 'inactive'])['items'], 'slug'));
        $this->assertSame(['all' => 2, 'active' => 1, 'inactive' => 1], Links::query(['status' => 'active'])['counts']);
    }

    public function test_utm_and_note_are_trimmed_and_nullable(): void
    {
        $link = $this->link(['utm_source' => '  biglietto ', 'utm_medium' => '', 'note' => '']);
        $this->assertSame('biglietto', $link['utm_source']);
        $this->assertNull($link['utm_medium']);
        $this->assertNull($link['note']);
    }

    public function test_the_first_link_of_the_spec(): void
    {
        $link = $this->link([
            'slug' => 'qr',
            'target_url' => 'https://frascella.dev/',
            'status_code' => 302,
            'utm_source' => 'biglietto',
            'utm_medium' => 'qr',
            'utm_campaign' => 'cinetico',
            'note' => 'QR sul retro dei biglietti Cinetico (5 fotogrammi), stampati dic. 2026',
        ]);
        $decision = \QrRedirect\Redirect\Router::resolve($this->request('/QR'));
        $this->assertSame(302, $decision->status);
        $this->assertSame('https://frascella.dev/?utm_source=biglietto&utm_medium=qr&utm_campaign=cinetico', $decision->location);
        $this->assertSame($link['id'], $decision->link['id']);
    }
}
