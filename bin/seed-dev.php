<?php

/**
 * Development only: two months of believable openings on a local WordPress, to see the
 * statistics full. Never on a real site: it refuses unless the environment is local or
 * development, or the site's address is localhost.
 *
 *   cd ../../dev && bin/wp eval-file wp-content/plugins/qr-redirect/bin/seed-dev.php
 */

use QrRedirect\Links\Links;
use QrRedirect\Redirect\Request;
use QrRedirect\Tracking\Hits;

$qr_redirect_host = (string) wp_parse_url((string) get_option('home'), PHP_URL_HOST);
if (!in_array(wp_get_environment_type(), ['local', 'development'], true) && !in_array($qr_redirect_host, ['localhost', '127.0.0.1'], true)) {
    WP_CLI::error('Only on a local WordPress.');
}

mt_srand(7);
$qr_redirect_links = [];
foreach ([['qr', 'https://frascella.dev/', 6], ['menu', 'https://example.com/menu', 3], ['vetrina', 'https://example.com/', 1]] as [$slug, $url, $weight]) {
    $link = Links::find_by_slug($slug, true) ?: Links::create(['slug' => $slug, 'target_url' => $url]);
    $qr_redirect_links[] = [$link, $weight];
}

/** @param list<array{0:mixed,1:int}> $weighted */
$qr_redirect_pick = static function (array $weighted): mixed {
    $roll = mt_rand(1, array_sum(array_column($weighted, 1)));
    foreach ($weighted as [$value, $weight]) {
        $roll -= $weight;
        if ($roll <= 0) {
            return $value;
        }
    }
    return $weighted[0][0];
};

$agents = [
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 45],
    ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36', 30],
    ['Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0 Mobile Safari/537.36', 10],
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15', 8],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36', 5],
    ['WhatsApp/2.23.20.0 A', 4],
    ['TelegramBot (like TwitterBot)', 2],
];
$count = 0;
for ($day = 60; $day >= 0; $day--) {
    $weekend = in_array((int) wp_date('N', time() - $day * DAY_IN_SECONDS), [6, 7], true);
    $base = 4 + (int) round(3 * sin($day / 5)) + ($day < 20 ? 4 : 0) + ($weekend ? 3 : 0);
    for ($i = 0, $n = max(0, $base + mt_rand(-2, 3)); $i < $n; $i++) {
        $link = $qr_redirect_pick($qr_redirect_links);
        $query = $link['slug'] === 'qr' ? array_filter(['src' => $qr_redirect_pick([['card', 5], ['', 3], ['flyer', 2]])]) : [];
        $headers = [
            'user-agent' => $qr_redirect_pick($agents),
            'accept-language' => $qr_redirect_pick([['it-IT,it;q=0.9', 8], ['en-GB,en;q=0.9', 2], ['de-DE', 1]]),
            'referer' => $qr_redirect_pick([['', 8], ['https://www.instagram.com/', 2], ['https://www.linkedin.com/feed/', 1]]),
            'cf-ipcountry' => $qr_redirect_pick([['IT', 9], ['GB', 1], ['DE', 1]]),
        ];
        // A pool of regulars: some people come back on the same day, as with a menu.
        $ip = '198.51.100.' . mt_rand(1, 40) * (mt_rand(1, 3) === 1 ? 1 : 6);
        $at = time() - $day * DAY_IN_SECONDS - mt_rand(0, 80000);
        $request = new Request('GET', '/' . $link['slug'], $query, $headers, $ip);
        Hits::record($link, $request, $at);
        if (mt_rand(1, 10) === 1) {
            Hits::record($link, $request, $at + 3); // The camera opened it twice.
        }
        $count++;
    }
}
WP_CLI::success("$count openings over 61 days.");
