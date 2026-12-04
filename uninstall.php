<?php

/**
 * Deleting the plugin removes its data only when the settings say so (QR Redirect →
 * Settings → "Delete links and statistics when the plugin is deleted"): printed QR codes
 * outlive a reinstall, and so should the links they point to.
 *
 * Kept data keeps the capabilities too: a client's role that may read the statistics
 * still may after a reinstall.
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

define('QR_REDIRECT_DIR', __DIR__ . '/');
define('QR_REDIRECT_FILE', __DIR__ . '/qr-redirect.php');
define('QR_REDIRECT_OPTION', 'qr_redirect_settings');
require_once __DIR__ . '/includes/Install/Installer.php';

$qr_redirect_settings = get_option(QR_REDIRECT_OPTION, []);
if (!empty($qr_redirect_settings['delete_data'])) {
    QrRedirect\Install\Installer::uninstall();
    return;
}

wp_clear_scheduled_hook(QrRedirect\Install\Installer::CRON);
wp_clear_scheduled_hook('qr_redirect_purge_more');
