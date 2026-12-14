<?php

/**
 * Plugin Name:       QR Redirect
 * Plugin URI:        https://github.com/frascella-dev/qr-redirect
 * Description:       Short links on your own domain (yoursite.com/qr) that count every opening anonymously and send people where you choose, changeable at any time. With the QR code to print them.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Tested up to:      7.1
 * Requires PHP:      8.3
 * Author:            Emanuele Frascella
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       qr-redirect
 * Domain Path:       /languages
 * Update URI:        https://github.com/frascella-dev/qr-redirect
 *
 * The request for a short link is answered on `init` (priority 0), before WordPress looks
 * for a page: the redirect leaves first, the opening is written afterwards.
 * The main file holds no logic: constants, the autoloaders, the bootstrap.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('QR_REDIRECT_VERSION', '1.0.0');
define('QR_REDIRECT_FILE', __FILE__);
define('QR_REDIRECT_DIR', plugin_dir_path(__FILE__));
define('QR_REDIRECT_URL', plugin_dir_url(__FILE__));
define('QR_REDIRECT_OPTION', 'qr_redirect_settings');

// The plugin's own classes: QrRedirect\Foo\Bar → includes/Foo/Bar.php. The QR library is
// in lib/, prefixed by Strauss (QrRedirect\Vendor\…), so another plugin's copy never clashes.
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'QrRedirect\\')) {
        return;
    }
    $relative = substr($class, 11);
    $map = [
        'Vendor\\chillerlan\\QRCode\\' => 'lib/chillerlan/php-qrcode/src/',
        'Vendor\\chillerlan\\Settings\\' => 'lib/chillerlan/php-settings-container/src/',
    ];
    $file = QR_REDIRECT_DIR . 'includes/' . str_replace('\\', '/', $relative) . '.php';
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($relative, $prefix)) {
            $file = QR_REDIRECT_DIR . $dir . str_replace('\\', '/', substr($relative, strlen($prefix))) . '.php';
            break;
        }
    }
    if (is_readable($file)) {
        require $file;
    }
});

register_activation_hook(__FILE__, [QrRedirect\Install\Installer::class, 'activate']);
register_deactivation_hook(__FILE__, [QrRedirect\Install\Installer::class, 'deactivate']);

QrRedirect\Plugin::boot();
