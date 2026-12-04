<?php

/**
 * The REST API, qr-redirect/v1: what the admin app uses, and what scripts and other
 * services can use with an application password.
 *
 *   GET/POST          /links                 list (search, status, page) / create
 *   GET/PATCH/DELETE  /links/{id}
 *   POST              /links/bulk            activate, deactivate or delete several
 *   GET               /links/{id}/stats      ?from=&to=&group=day|week|month
 *   GET               /links/{id}/qr         ?format=svg|png&ecc=q&style=dots…
 *   GET               /stats                 ?from=&to=&group=
 *   GET               /stats/export          CSV of the period's openings (?link=)
 *   POST              /qr/preview            the editor's live preview
 *   GET               /slug-check            ?slug=&id=
 *   GET/POST          /settings
 *   POST              /settings/verify       the cache check
 *
 * Managing links needs qr_redirect_manage_links; reading links and statistics needs
 * qr_redirect_view_stats (or the first). Authentication is WordPress's own: the cookie
 * with the REST nonce, or an application password.
 */

declare(strict_types=1);

namespace QrRedirect\Rest;

use QrRedirect\Install\Installer;
use QrRedirect\Links\Links;
use QrRedirect\Links\Slug;
use QrRedirect\Qr\Generator;
use QrRedirect\Qr\Options;
use QrRedirect\Qr\Png;
use QrRedirect\Qr\Svg;
use QrRedirect\Settings;
use QrRedirect\Tracking\Stats;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Api
{
    public const NS = 'qr-redirect/v1';

    /** Fields a client may write on a link. */
    private const WRITABLE = ['slug', 'target_url', 'status_code', 'is_active', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'pass_query', 'note', 'qr_options'];

    public static function boot(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function can_manage(): bool
    {
        return current_user_can(Installer::CAP_MANAGE);
    }

    public static function can_view(): bool
    {
        return current_user_can(Installer::CAP_MANAGE) || current_user_can(Installer::CAP_STATS);
    }

    public static function routes(): void
    {
        $manage = [self::class, 'can_manage'];
        $view = [self::class, 'can_view'];
        $id = ['id' => ['type' => 'integer', 'required' => true]];
        $period = [
            'from' => ['type' => 'string', 'default' => '', 'pattern' => '^(\d{4}-\d{2}-\d{2})?$'],
            'to' => ['type' => 'string', 'default' => '', 'pattern' => '^(\d{4}-\d{2}-\d{2})?$'],
            'group' => ['type' => 'string', 'default' => 'day', 'enum' => ['day', 'week', 'month']],
        ];

        register_rest_route(self::NS, '/links', [
            ['methods' => 'GET', 'callback' => [self::class, 'list_links'], 'permission_callback' => $view, 'args' => [
                'search' => ['type' => 'string', 'default' => ''],
                'status' => ['type' => 'string', 'default' => '', 'enum' => ['', 'active', 'inactive']],
                'page' => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
                'per_page' => ['type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200],
                'orderby' => ['type' => 'string', 'default' => 'created', 'enum' => ['created', 'slug', 'hits', 'last_hit']],
                'order' => ['type' => 'string', 'default' => 'desc', 'enum' => ['asc', 'desc']],
            ]],
            ['methods' => 'POST', 'callback' => [self::class, 'create_link'], 'permission_callback' => $manage],
        ]);
        register_rest_route(self::NS, '/links/bulk', [
            'methods' => 'POST',
            'callback' => [self::class, 'bulk'],
            'permission_callback' => $manage,
            'args' => [
                'action' => ['type' => 'string', 'required' => true, 'enum' => ['activate', 'deactivate', 'delete']],
                'ids' => ['type' => 'array', 'required' => true, 'items' => ['type' => 'integer']],
            ],
        ]);
        register_rest_route(self::NS, '/links/(?P<id>\d+)', [
            ['methods' => 'GET', 'callback' => [self::class, 'get_link'], 'permission_callback' => $view, 'args' => $id],
            ['methods' => 'PATCH, PUT, POST', 'callback' => [self::class, 'update_link'], 'permission_callback' => $manage, 'args' => $id],
            ['methods' => 'DELETE', 'callback' => [self::class, 'delete_link'], 'permission_callback' => $manage, 'args' => $id],
        ]);
        register_rest_route(self::NS, '/links/(?P<id>\d+)/stats', [
            'methods' => 'GET',
            'callback' => [self::class, 'link_stats'],
            'permission_callback' => $view,
            'args' => $id + $period,
        ]);
        register_rest_route(self::NS, '/links/(?P<id>\d+)/qr', [
            'methods' => 'GET',
            'callback' => [self::class, 'link_qr'],
            'permission_callback' => $view,
            'args' => $id + ['format' => ['type' => 'string', 'default' => 'svg', 'enum' => ['svg', 'png']]],
        ]);
        register_rest_route(self::NS, '/stats', [
            'methods' => 'GET',
            'callback' => [self::class, 'stats'],
            'permission_callback' => $view,
            'args' => $period,
        ]);
        register_rest_route(self::NS, '/stats/export', [
            'methods' => 'GET',
            'callback' => [self::class, 'export'],
            'permission_callback' => $view,
            'args' => $period + ['link' => ['type' => 'integer', 'default' => 0]],
        ]);
        register_rest_route(self::NS, '/qr/preview', [
            'methods' => 'POST',
            'callback' => [self::class, 'preview'],
            'permission_callback' => $manage,
        ]);
        register_rest_route(self::NS, '/slug-check', [
            'methods' => 'GET',
            'callback' => [self::class, 'slug_check'],
            'permission_callback' => $manage,
            'args' => ['slug' => ['type' => 'string', 'required' => true], 'id' => ['type' => 'integer', 'default' => 0]],
        ]);
        register_rest_route(self::NS, '/settings', [
            ['methods' => 'GET', 'callback' => [self::class, 'get_settings'], 'permission_callback' => $manage],
            ['methods' => 'POST, PATCH', 'callback' => [self::class, 'save_settings'], 'permission_callback' => $manage],
        ]);
        register_rest_route(self::NS, '/settings/verify', [
            'methods' => 'POST',
            'callback' => static fn (WP_REST_Request $r) => Verify::run((string) $r->get_param('slug')),
            'permission_callback' => $manage,
        ]);
    }

    /**
     * A link as the API returns it: the row, and its address.
     *
     * @param array<string,mixed> $link
     * @return array<string,mixed>
     */
    public static function present(array $link): array
    {
        $link['short_url'] = Links::short_url((string) $link['slug']);
        return $link;
    }

    public static function list_links(WP_REST_Request $request): WP_REST_Response
    {
        $result = Links::query([
            'search' => $request['search'],
            'status' => $request['status'],
            'page' => $request['page'],
            'per_page' => $request['per_page'],
            'orderby' => $request['orderby'],
            'order' => $request['order'],
        ]);
        $result['items'] = array_map([self::class, 'present'], $result['items']);
        $response = new WP_REST_Response($result);
        $response->header('X-WP-Total', (string) $result['total']);
        return $response;
    }

    /** @return array<string,mixed> */
    private static function body(WP_REST_Request $request): array
    {
        $params = $request->get_json_params() ?: $request->get_body_params();
        return array_intersect_key(is_array($params) ? $params : [], array_flip(self::WRITABLE));
    }

    public static function create_link(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $link = Links::create(self::body($request));
        return is_wp_error($link) ? $link : new WP_REST_Response(self::present($link), 201);
    }

    public static function get_link(WP_REST_Request $request): array|WP_Error
    {
        $link = Links::find((int) $request['id']);
        return $link ? self::present($link) : self::not_found();
    }

    public static function update_link(WP_REST_Request $request): array|WP_Error
    {
        $link = Links::update((int) $request['id'], self::body($request));
        return is_wp_error($link) ? $link : self::present($link);
    }

    public static function delete_link(WP_REST_Request $request): array|WP_Error
    {
        return Links::delete((int) $request['id']) ? ['deleted' => true, 'id' => (int) $request['id']] : self::not_found();
    }

    /** @return array{done:list<int>,failed:list<int>} */
    public static function bulk(WP_REST_Request $request): array
    {
        $done = [];
        $failed = [];
        foreach (array_unique(array_map('intval', (array) $request['ids'])) as $id) {
            $ok = match ((string) $request['action']) {
                'activate' => !is_wp_error(Links::set_active($id, true)),
                'deactivate' => !is_wp_error(Links::set_active($id, false)),
                default => Links::delete($id),
            };
            if ($ok) {
                $done[] = $id;
            } else {
                $failed[] = $id;
            }
        }
        return ['done' => $done, 'failed' => $failed];
    }

    public static function link_stats(WP_REST_Request $request): array|WP_Error
    {
        $link = Links::find((int) $request['id']);
        if (!$link) {
            return self::not_found();
        }
        $report = Stats::report((int) $link['id'], (string) $request['from'], (string) $request['to'], (string) $request['group']);
        return is_wp_error($report) ? $report : ['link' => self::present($link)] + $report;
    }

    public static function stats(WP_REST_Request $request): array|WP_Error
    {
        return Stats::report(null, (string) $request['from'], (string) $request['to'], (string) $request['group']);
    }

    /**
     * The QR options of a request: the link's own, changed by the query string
     * (ecc, style, finder, fg, bg, invert, transparent, margin, upper, src).
     *
     * @param array<string,mixed> $saved
     * @return array<string,mixed>
     */
    public static function qr_options(array $saved, WP_REST_Request $request): array
    {
        $map = ['ecc' => 'ecc', 'style' => 'module_style', 'finder' => 'finder_style', 'fg' => 'fg', 'bg' => 'bg', 'invert' => 'invert', 'transparent' => 'transparent', 'margin' => 'margin', 'upper' => 'uppercase', 'src' => 'src'];
        $options = $saved;
        foreach ($map as $param => $key) {
            $value = $request->get_param($param);
            if ($value !== null && $value !== '') {
                $options[$key] = in_array($key, ['fg', 'bg'], true) && !str_starts_with((string) $value, '#') ? '#' . $value : $value;
            }
        }
        return Options::sanitize($options);
    }

    public static function link_qr(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $link = Links::find((int) $request['id']);
        if (!$link) {
            return self::not_found();
        }
        $options = self::qr_options((array) $link['qr_options'], $request);
        $matrix = Generator::matrix((string) $link['slug'], $options);
        $name = 'qr-' . $link['slug'];
        if ($request['format'] === 'png') {
            $png = Png::render($matrix, $options, (int) ($request->get_param('size') ?: 1024));
            return is_wp_error($png) ? $png : Raw::response($png, 'image/png', $request->get_param('download') ? "$name.png" : '');
        }
        $svg = Svg::render($matrix, $options);
        return Raw::response('<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg, 'image/svg+xml', $request->get_param('download') ? "$name.svg" : '');
    }

    public static function export(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $link_id = (int) $request['link'] ?: null;
        $slug = 'all';
        if ($link_id !== null) {
            $link = Links::find($link_id);
            if (!$link) {
                return self::not_found();
            }
            $slug = (string) $link['slug'];
        }
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            return new WP_Error('qr_redirect_export', __('The export could not be prepared.', 'qr-redirect'), ['status' => 500]);
        }
        $done = Stats::export($stream, $link_id, (string) $request['from'], (string) $request['to']);
        if (is_wp_error($done)) {
            return $done;
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        $period = Stats::period((string) $request['from'], (string) $request['to']);
        $suffix = is_array($period) ? $period['from'] . '_' . $period['to'] : gmdate('Y-m-d');
        return Raw::response($csv, 'text/csv; charset=utf-8', "qr-redirect-$slug-$suffix.csv");
    }

    /** @return array<string,mixed> */
    public static function preview(WP_REST_Request $request): array
    {
        $params = $request->get_json_params() ?: [];
        $slug = Slug::normalize((string) ($params['slug'] ?? ''));
        if (!Slug::is_valid($slug)) {
            $slug = 'qr';
        }
        $options = Options::sanitize(is_array($params['options'] ?? null) ? $params['options'] : []);
        return [
            'svg' => Svg::render(Generator::matrix($slug, $options), $options),
            'meta' => Generator::describe($slug, $options),
            'png' => Png::available(),
        ];
    }

    /** @return array<string,mixed> */
    public static function slug_check(WP_REST_Request $request): array
    {
        $slug = Slug::normalize((string) $request['slug']);
        $error = Slug::check($slug, (int) $request['id']);
        return [
            'slug' => $slug,
            'ok' => $error === null,
            'code' => $error?->get_error_code(),
            'message' => $error?->get_error_message(),
            'edit' => $error ? ($error->get_error_data()['edit'] ?? null) : null,
            'url' => Links::short_url($slug),
        ];
    }

    /** @return array<string,mixed> */
    public static function get_settings(): array
    {
        return [
            'settings' => Settings::all(),
            'home' => untrailingslashit((string) get_option('home')),
            'polylang' => function_exists('pll_languages_list'),
            'languages' => Slug::language_slugs(),
            'png' => Png::available(),
            'version' => QR_REDIRECT_VERSION,
        ];
    }

    public static function save_settings(WP_REST_Request $request): array|WP_Error
    {
        $input = $request->get_json_params() ?: $request->get_body_params();
        $input = array_intersect_key(is_array($input) ? $input : [], Settings::defaults());

        if (array_key_exists('prefix', $input)) {
            $prefix = Settings::sanitize_prefix((string) $input['prefix']);
            $error = Slug::check_prefix($prefix);
            if ($error) {
                return $error;
            }
        }
        foreach (['fallback_url' => __('The fallback address', 'qr-redirect'), 'webhook_url' => __('The webhook address', 'qr-redirect')] as $key => $label) {
            if (array_key_exists($key, $input) && trim((string) $input[$key]) !== '' && Settings::sanitize_url((string) $input[$key]) === '') {
                return new WP_Error('qr_redirect_invalid_url', sprintf(
                    /* translators: %s: which setting, e.g. "The fallback address". */
                    __('%s has to be a full address starting with https:// or http://.', 'qr-redirect'),
                    $label
                ), ['status' => 400]);
            }
        }

        $before = Settings::prefix();
        Settings::update($input);
        $out = self::get_settings();

        // Links go back beside the pages: say which ones now hide (or are hidden by) a page.
        $out['conflicts'] = [];
        if ($before !== '' && Settings::prefix() === '') {
            foreach (array_keys(Links::index()['links']) as $slug) {
                $error = Slug::site_conflict((string) $slug);
                if ($error) {
                    $out['conflicts'][] = ['slug' => (string) $slug, 'message' => $error->get_error_message()];
                }
            }
        }
        return $out;
    }

    private static function not_found(): WP_Error
    {
        return new WP_Error('qr_redirect_not_found', __('This link does not exist.', 'qr-redirect'), ['status' => 404]);
    }
}
