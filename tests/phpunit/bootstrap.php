<?php
/**
 * PHPUnit bootstrap: the WordPress test suite (wp-phpunit), with QR Redirect loaded as a
 * must-use plugin. Run through bin/test, which starts it inside the dev Docker.
 */

declare(strict_types=1);

$qr_redirect_root = dirname(__DIR__, 2);
require_once $qr_redirect_root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $qr_redirect_root . '/vendor/autoload.php';

putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');
$qr_redirect_tests = getenv('WP_TESTS_DIR') ?: $qr_redirect_root . '/vendor/wp-phpunit/wp-phpunit';
require_once $qr_redirect_tests . '/includes/functions.php';

// Integration tests load the plugins they cover: QR_REDIRECT_TEST_PLUGINS="polylang/polylang.php".
$qr_redirect_plugins = array_filter(explode(',', (string) getenv('QR_REDIRECT_TEST_PLUGINS')));

tests_add_filter('muplugins_loaded', static function () use ($qr_redirect_root, $qr_redirect_plugins): void {
    foreach ($qr_redirect_plugins as $plugin) {
        $file = WP_PLUGIN_DIR . '/' . trim($plugin);
        if (is_readable($file)) {
            require_once $file;
        } else {
            fwrite(STDERR, "Integration plugin missing: {$plugin}\n");
        }
    }
    if (in_array('polylang/polylang.php', $qr_redirect_plugins, true)) {
        // As Polylang's own tests: the admin model and context, so languages can be added.
        tests_add_filter('pll_model', static fn () => 'PLL_Admin_Model');
        tests_add_filter('pll_context', static fn () => 'PLL_Admin');
    }
    require $qr_redirect_root . '/qr-redirect.php';
    QrRedirect\Install\Installer::migrate();
});
tests_add_filter('init', static fn () => QrRedirect\Install\Installer::add_caps(), 1);

require $qr_redirect_tests . '/includes/bootstrap.php';
require_once __DIR__ . '/TestCase.php';
