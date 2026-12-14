<?php

/**
 * wp qr-redirect link list|get|create|update|delete|activate|deactivate
 */

declare(strict_types=1);

namespace QrRedirect\Cli;

use QrRedirect\Links\Links;
use WP_CLI;

/**
 * Manages the short links.
 */
final class LinkCommand
{
    private const FIELDS = ['id', 'slug', 'target_url', 'status_code', 'is_active', 'hits_total', 'last_hit_at'];

    /**
     * Lists the links.
     *
     * ## OPTIONS
     *
     * [--search=<text>]
     * : Slug, destination or note containing this text.
     *
     * [--status=<status>]
     * : active or inactive.
     *
     * [--fields=<fields>]
     * : Comma-separated fields.
     *
     * [--format=<format>]
     * : table, csv, json, yaml, ids or count.
     * ---
     * default: table
     * ---
     *
     * @subcommand list
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function list_(array $args, array $assoc): void
    {
        $result = Links::query(['search' => $assoc['search'] ?? '', 'status' => $assoc['status'] ?? '', 'per_page' => 200, 'page' => 1]);
        $items = $result['items'];
        $page = 1;
        while (count($items) < $result['total']) {
            $more = Links::query(['search' => $assoc['search'] ?? '', 'status' => $assoc['status'] ?? '', 'per_page' => 200, 'page' => ++$page])['items'];
            if ($more === []) {
                break;
            }
            $items = array_merge($items, $more);
        }
        $fields = isset($assoc['fields']) ? explode(',', $assoc['fields']) : self::FIELDS;
        WP_CLI\Utils\format_items($assoc['format'] ?? 'table', array_map([self::class, 'row'], $items), $fields);
    }

    /**
     * Shows one link.
     *
     * ## OPTIONS
     *
     * <slug>
     * : The link's slug.
     *
     * [--format=<format>]
     * : table, json or yaml.
     * ---
     * default: table
     * ---
     *
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function get(array $args, array $assoc): void
    {
        $link = self::find($args[0]);
        $row = self::row($link);
        if (($assoc['format'] ?? 'table') === 'table') {
            WP_CLI\Utils\format_items('table', array_map(static fn ($k, $v) => ['field' => $k, 'value' => is_scalar($v) || $v === null ? (string) $v : (string) wp_json_encode($v)], array_keys($row), $row), ['field', 'value']);
            return;
        }
        WP_CLI::print_value($row, ['format' => $assoc['format']]);
    }

    /**
     * Creates a link.
     *
     * ## OPTIONS
     *
     * <slug>
     * : Lower-case letters, digits and dashes.
     *
     * <target_url>
     * : Where it sends people (http or https).
     *
     * [--status=<code>]
     * : 302, 307 or 301. Default: the one in the settings.
     *
     * [--utm_source=<value>]
     * : utm_source added to the destination.
     *
     * [--utm_medium=<value>]
     * : utm_medium.
     *
     * [--utm_campaign=<value>]
     * : utm_campaign.
     *
     * [--utm_content=<value>]
     * : utm_content.
     *
     * [--utm_term=<value>]
     * : utm_term.
     *
     * [--pass-query]
     * : Forward the request's own parameters to the destination.
     *
     * [--inactive]
     * : Create it switched off.
     *
     * [--note=<text>]
     * : A note for you.
     *
     * [--porcelain]
     * : Print only the new link's ID.
     *
     * ## EXAMPLES
     *
     *     wp qr-redirect link create qr https://frascella.dev/ --utm_source=biglietto --utm_medium=qr --utm_campaign=cinetico
     *
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function create(array $args, array $assoc): void
    {
        $data = ['slug' => $args[0], 'target_url' => $args[1]] + self::data($assoc);
        $data['is_active'] = empty($assoc['inactive']);
        $link = Links::create($data);
        if (is_wp_error($link)) {
            WP_CLI::error($link->get_error_message());
        }
        if (!empty($assoc['porcelain'])) {
            WP_CLI::line((string) $link['id']);
            return;
        }
        WP_CLI::success(sprintf('Created %s → %s', \QrRedirect\Links\Links::short_url((string) $link['slug']), $link['target_url']));
    }

    /**
     * Changes a link.
     *
     * ## OPTIONS
     *
     * <slug>
     * : The link's current slug.
     *
     * [--slug=<new>]
     * : A new slug.
     *
     * [--target_url=<url>]
     * : A new destination.
     *
     * [--status=<code>]
     * : 302, 307 or 301.
     *
     * [--utm_source=<value>]
     * : utm_source added to the destination.
     *
     * [--utm_medium=<value>]
     * : utm_medium.
     *
     * [--utm_campaign=<value>]
     * : utm_campaign.
     *
     * [--utm_content=<value>]
     * : utm_content.
     *
     * [--utm_term=<value>]
     * : utm_term.
     *
     * [--pass-query=<yes|no>]
     * : Forward the request's parameters: yes or no.
     *
     * [--note=<text>]
     * : A note for you.
     *
     * ## EXAMPLES
     *
     *     wp qr-redirect link update qr --target_url=https://frascella.dev/lavori/
     *
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function update(array $args, array $assoc): void
    {
        $link = self::find($args[0]);
        $data = self::data($assoc);
        foreach (['slug', 'target_url'] as $key) {
            if (isset($assoc[$key])) {
                $data[$key] = $assoc[$key];
            }
        }
        if ($data === []) {
            WP_CLI::error('Nothing to change.');
        }
        $result = Links::update((int) $link['id'], $data);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        WP_CLI::success(sprintf('Updated %s → %s', Links::short_url((string) $result['slug']), $result['target_url']));
    }

    /**
     * Deletes links and their openings.
     *
     * ## OPTIONS
     *
     * <slug>...
     * : One or more slugs.
     *
     * [--yes]
     * : Do not ask.
     *
     * @param list<string>         $args
     * @param array<string,string> $assoc
     */
    public function delete(array $args, array $assoc): void
    {
        WP_CLI::confirm(sprintf('Delete %d link(s) and their statistics?', count($args)), $assoc);
        foreach ($args as $slug) {
            $link = self::find($slug);
            Links::delete((int) $link['id']);
            WP_CLI::log("Deleted $slug");
        }
        WP_CLI::success('Done.');
    }

    /**
     * Switches links on.
     *
     * ## OPTIONS
     *
     * <slug>...
     *
     * @param list<string> $args
     */
    public function activate(array $args): void
    {
        foreach ($args as $slug) {
            Links::set_active((int) self::find($slug)['id'], true);
        }
        WP_CLI::success('Activated.');
    }

    /**
     * Switches links off: they stop redirecting (or go to the fallback address).
     *
     * ## OPTIONS
     *
     * <slug>...
     *
     * @param list<string> $args
     */
    public function deactivate(array $args): void
    {
        foreach ($args as $slug) {
            Links::set_active((int) self::find($slug)['id'], false);
        }
        WP_CLI::success('Deactivated.');
    }

    /** @return array<string,mixed> */
    public static function find(string $slug): array
    {
        $link = Links::find_by_slug($slug, true);
        if (!$link) {
            WP_CLI::error("No link with the slug \"$slug\".");
        }
        return $link;
    }

    /**
     * @param array<string,string> $assoc
     * @return array<string,mixed>
     */
    private static function data(array $assoc): array
    {
        $data = [];
        if (isset($assoc['status'])) {
            $data['status_code'] = (int) $assoc['status'];
        }
        foreach (Links::UTM as $key) {
            if (isset($assoc[$key])) {
                $data[$key] = $assoc[$key];
            }
        }
        if (isset($assoc['pass-query'])) {
            $data['pass_query'] = $assoc['pass-query'] === true || $assoc['pass-query'] === '' || filter_var($assoc['pass-query'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($assoc['note'])) {
            $data['note'] = $assoc['note'];
        }
        return $data;
    }

    /**
     * @param array<string,mixed> $link
     * @return array<string,mixed>
     */
    private static function row(array $link): array
    {
        $link['is_active'] = $link['is_active'] ? 'yes' : 'no';
        $link['pass_query'] = !empty($link['pass_query']) ? 'yes' : 'no';
        $link['short_url'] = Links::short_url((string) $link['slug']);
        return $link;
    }
}
