<?php

/**
 * Three tools for AI assistants, as WordPress Abilities (6.9+): create a link, change a
 * link's destination, read its statistics. Marked public for MCP, which is how Concierge
 * offers other plugins' abilities: they appear in Concierge → Tools → "Other plugins'
 * abilities", off until the site owner turns them on. Without the Abilities API (before
 * WordPress 6.9) nothing is registered.
 */

declare(strict_types=1);

namespace QrRedirect\Integrations;

use QrRedirect\Install\Installer;
use QrRedirect\Links\Links;
use QrRedirect\Rest\Api;
use QrRedirect\Tracking\Stats;
use WP_Error;

final class Abilities
{
    public static function boot(): void
    {
        add_action('wp_abilities_api_categories_init', [self::class, 'category']);
        add_action('wp_abilities_api_init', [self::class, 'register']);
    }

    public static function category(): void
    {
        if (function_exists('wp_register_ability_category')) {
            wp_register_ability_category('qr-redirect', [
                'label' => __('Short links', 'qr-redirect'),
                'description' => __('Short links with a changeable destination and anonymous counts.', 'qr-redirect'),
            ]);
        }
    }

    public static function register(): void
    {
        if (!function_exists('wp_register_ability')) {
            return;
        }
        $manage = static fn (): bool => current_user_can(Installer::CAP_MANAGE);
        $view = static fn (): bool => Api::can_view();
        $meta = static fn (bool $readonly, bool $destructive = false): array => [
            'show_in_rest' => true,
            'mcp' => ['public' => true],
            'annotations' => ['readonly' => $readonly, 'destructive' => $destructive, 'idempotent' => $readonly],
        ];

        wp_register_ability('qr-redirect/create-link', [
            'label' => __('Create a short link', 'qr-redirect'),
            'description' => 'Creates a short link on this site (e.g. https://example.com/menu) that redirects to target_url and counts each opening anonymously. slug: lower-case letters, digits and dashes. Returns the link with its short_url. The QR code is at /wp-json/qr-redirect/v1/links/{id}/qr?format=svg.',
            'category' => 'qr-redirect',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'slug' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]{0,63}$'],
                    'target_url' => ['type' => 'string', 'format' => 'uri'],
                    'status_code' => ['type' => 'integer', 'enum' => [302, 307, 301], 'default' => 302],
                    'utm_source' => ['type' => 'string'],
                    'utm_medium' => ['type' => 'string'],
                    'utm_campaign' => ['type' => 'string'],
                    'note' => ['type' => 'string'],
                ],
                'required' => ['slug', 'target_url'],
                'additionalProperties' => false,
            ],
            'execute_callback' => static function (array $input): array|WP_Error {
                $link = Links::create($input);
                return is_wp_error($link) ? $link : Api::present($link);
            },
            'permission_callback' => $manage,
            'meta' => $meta(false),
        ]);

        wp_register_ability('qr-redirect/update-target', [
            'label' => __('Change a short link’s destination', 'qr-redirect'),
            'description' => 'Changes where an existing short link sends people, from the next opening on. Identify the link by slug. Optionally turn it on or off with is_active.',
            'category' => 'qr-redirect',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'slug' => ['type' => 'string'],
                    'target_url' => ['type' => 'string', 'format' => 'uri'],
                    'is_active' => ['type' => 'boolean'],
                ],
                'required' => ['slug'],
                'additionalProperties' => false,
            ],
            'execute_callback' => static function (array $input): array|WP_Error {
                $link = Links::find_by_slug((string) $input['slug'], true);
                if (!$link) {
                    return new WP_Error('qr_redirect_not_found', 'No short link has this slug.');
                }
                $link = Links::update((int) $link['id'], array_intersect_key($input, ['target_url' => 1, 'is_active' => 1]));
                return is_wp_error($link) ? $link : Api::present($link);
            },
            'permission_callback' => $manage,
            'meta' => $meta(false),
        ]);

        wp_register_ability('qr-redirect/get-stats', [
            'label' => __('Read short link statistics', 'qr-redirect'),
            'description' => 'Openings of a short link (or of all links, without slug) over a period: totals, unique visitors per day, openings per day, and breakdowns by device, system, browser, referrer, country, language and src. Automatic openings (link previews, crawlers) are counted apart. Dates as YYYY-MM-DD in the site\'s timezone; default: the last 30 days.',
            'category' => 'qr-redirect',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'slug' => ['type' => 'string'],
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                ],
                'additionalProperties' => false,
            ],
            'execute_callback' => static function (array $input = []): array|WP_Error {
                $id = null;
                if (!empty($input['slug'])) {
                    $link = Links::find_by_slug((string) $input['slug'], true);
                    if (!$link) {
                        return new WP_Error('qr_redirect_not_found', 'No short link has this slug.');
                    }
                    $id = (int) $link['id'];
                }
                return Stats::report($id, (string) ($input['from'] ?? ''), (string) ($input['to'] ?? ''));
            },
            'permission_callback' => $view,
            'meta' => $meta(true),
        ]);
    }
}
