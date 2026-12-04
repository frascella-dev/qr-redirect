<?php

declare(strict_types=1);

namespace QrRedirect\Tests;

use QrRedirect\Links\Slug;
use QrRedirect\Redirect\Router;

/**
 * With Polylang (Italian without a prefix, English under /en/, as on frascella.dev):
 * slugs of pages in any language block a link, language codes are reserved, /en/qr is
 * answered only with the setting on.
 *
 * Run with: QR_REDIRECT_TEST_PLUGINS=polylang/polylang.php bin/test --group integrations
 *
 * @group integrations
 */
final class PolylangTest extends TestCase
{
    public static function wpSetUpBeforeClass(\WP_UnitTest_Factory $factory): void
    {
        if (!function_exists('PLL') || !isset($GLOBALS['polylang'])) {
            return;
        }
        foreach ([['locale' => 'it_IT', 'slug' => 'it'], ['locale' => 'en_GB', 'slug' => 'en']] as $lang) {
            PLL()->model->languages->add($lang + ['no_default_cat' => true]);
        }
        PLL()->model->languages->clean_cache();
    }

    public function set_up(): void
    {
        parent::set_up();
        if (!function_exists('pll_languages_list') || !isset($GLOBALS['polylang'])) {
            $this->markTestSkipped('Polylang is not loaded (QR_REDIRECT_TEST_PLUGINS=polylang/polylang.php).');
        }
        PLL()->model->languages->clean_cache();
    }

    public function test_language_codes_are_reserved(): void
    {
        $this->assertSame(['it', 'en'], Slug::language_slugs());
        $this->assertSame('qr_redirect_slug_reserved', Slug::check('en')?->get_error_code());
        $this->assertSame('qr_redirect_slug_reserved', Slug::check('it')?->get_error_code());
    }

    public function test_a_page_in_any_language_blocks_the_slug(): void
    {
        $it = self::factory()->post->create(['post_type' => 'page', 'post_name' => 'lavori', 'post_status' => 'publish']);
        pll_set_post_language($it, 'it');
        $en = self::factory()->post->create(['post_type' => 'page', 'post_name' => 'work', 'post_status' => 'publish']);
        pll_set_post_language($en, 'en');
        pll_save_post_translations(['it' => $it, 'en' => $en]);

        $this->assertSame('qr_redirect_slug_conflict_post', Slug::check('lavori')?->get_error_code());
        $this->assertSame('qr_redirect_slug_conflict_post', Slug::check('work')?->get_error_code(), 'The English slug too.');
        $this->assertNull(Slug::check('qr'));
    }

    public function test_language_prefix_setting(): void
    {
        $this->link();
        $this->assertNotNull(Router::resolve($this->request('/qr')));
        $this->assertNull(Router::resolve($this->request('/en/qr')));
        $this->settings(['language_prefix' => true]);
        $this->assertNotNull(Router::resolve($this->request('/en/qr')));
        $this->assertNotNull(Router::resolve($this->request('/IT/QR')));
    }

    public function test_answered_before_polylang_and_canonical_redirects(): void
    {
        $this->assertSame(0, has_action('init', [Router::class, 'intercept']));
        $this->assertGreaterThan(0, has_action('template_redirect', 'redirect_canonical'));
    }
}
