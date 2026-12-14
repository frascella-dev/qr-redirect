<?php

/**
 * The suggested text for the site's privacy policy (Settings → Privacy → Policy Guide).
 * English in the code, Italian from the translation, like every other string.
 */

declare(strict_types=1);

namespace QrRedirect;

final class Privacy
{
    public static function boot(): void
    {
        add_action('admin_init', [self::class, 'policy']);
    }

    public static function policy(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        $months = (int) Settings::get('retention_months');
        $paragraphs = [
            __('This site uses short links (for example the ones in our QR codes) that send you on to another page. When you open one, we record that it was opened, without cookies and without storing your IP address.', 'qr-redirect'),
            __('What we record: the date and time, the kind of device, operating system and browser (families only, no versions), the site you came from (its domain only), the first language your browser asks for and, when our hosting provider supplies it, the country. To count each visitor once per day, your IP address is shortened and combined with your browser’s identifier into a code that cannot be reversed; the key for that code changes every day and the old one is deleted, so visits on different days cannot be connected.', 'qr-redirect'),
            sprintf(
                /* translators: %d: number of months. */
                _n('These records do not identify you and are deleted automatically after %d month.', 'These records do not identify you and are deleted automatically after %d months.', $months, 'qr-redirect'),
                $months
            ),
        ];
        $content = '<p class="privacy-policy-tutorial">' . esc_html__('Suggested text for the section about statistics. QR Redirect stores no personal data: there is nothing to export or erase on request.', 'qr-redirect') . '</p>';
        foreach ($paragraphs as $paragraph) {
            $content .= '<p>' . esc_html($paragraph) . '</p>';
        }
        wp_add_privacy_policy_content(__('QR Redirect', 'qr-redirect'), wp_kses_post($content));
    }
}
