<?php

declare(strict_types=1);

namespace QrRedirect\Tests;

use QrRedirect\Links\Links;
use QrRedirect\Tracking\Agent;
use QrRedirect\Tracking\Hits;
use QrRedirect\Tracking\Privacy;
use QrRedirect\Tracking\Stats;
use QrRedirect\Tracking\Webhook;

/**
 * What is recorded of an opening, and what is not.
 */
final class TrackingTest extends TestCase
{
    /** @return array<string,array{0:string,1:?string}> */
    public static function agents(): array
    {
        return [
            'WhatsApp preview' => ['WhatsApp/2.23.20.0 A', 'whatsapp'],
            'Facebook' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', 'facebook'],
            'Facebot' => ['Facebot', 'facebook'],
            'Telegram' => ['TelegramBot (like TwitterBot)', 'telegram'],
            'Slack' => ['Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)', 'slack'],
            'Twitter' => ['Twitterbot/1.0', 'twitter'],
            'LinkedIn' => ['LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)', 'linkedin'],
            'Discord' => ['Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)', 'discord'],
            'Skype' => ['Mozilla/5.0 (Windows NT 6.1; WOW64) SkypeUriPreview Preview/0.5', 'skype'],
            'Pinterest' => ['Pinterest/0.2 (+http://www.pinterest.com/)', 'pinterest'],
            'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'googlebot'],
            'Bing' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', 'bingbot'],
            'Applebot' => ['Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 (KHTML, like Gecko) Applebot/0.1', 'applebot'],
            'DuckDuckGo' => ['DuckDuckBot/1.1; (+http://duckduckgo.com/duckduckbot.html)', 'duckduckbot'],
            'Yandex' => ['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)', 'yandexbot'],
            'curl' => ['curl/8.4.0', 'curl'],
            'wget' => ['Wget/1.21.4', 'wget'],
            'python-requests' => ['python-requests/2.31.0', 'python'],
            'Go' => ['Go-http-client/2.0', 'go-http-client'],
            'HeadlessChrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0.0.0 Safari/537.36', 'headlesschrome'],
            'node-fetch' => ['node-fetch/1.0 (+https://github.com/bitinn/node-fetch)', 'node'],
            'no User-Agent' => ['', 'no-user-agent'],
            'iPhone Safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', null],
            'Android Chrome' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36', null],
            'A Cubot phone is a person' => ['Mozilla/5.0 (Linux; Android 12; CUBOT X50) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36', null],
        ];
    }

    /** @dataProvider agents */
    public function test_bots_and_previews(string $ua, ?string $bot): void
    {
        [$is_bot, $name] = Agent::bot($ua);
        $this->assertSame($bot !== null, $is_bot, $ua);
        $this->assertSame($bot, $name, $ua);
    }

    public function test_bot_filter(): void
    {
        add_filter('qr_redirect_is_bot', static fn (bool $is, string $ua): bool => $is || str_contains($ua, 'MyMonitor'), 10, 2);
        $this->assertSame([true, 'other'], Agent::bot('MyMonitor 1.0'));
    }

    public function test_families(): void
    {
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
        $this->assertSame(['mobile', 'iOS', 'Safari'], [Agent::device($iphone), Agent::os($iphone), Agent::browser($iphone)]);
        $tablet = 'Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';
        $this->assertSame(['tablet', 'Android', 'Chrome'], [Agent::device($tablet), Agent::os($tablet), Agent::browser($tablet)]);
        $edge = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 Edg/130.0';
        $this->assertSame(['desktop', 'Windows', 'Edge'], [Agent::device($edge), Agent::os($edge), Agent::browser($edge)]);
        $samsung = 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0 Mobile Safari/537.36';
        $this->assertSame('Samsung Internet', Agent::browser($samsung));
        $mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7; rv:132.0) Gecko/20100101 Firefox/132.0';
        $this->assertSame(['desktop', 'macOS', 'Firefox'], [Agent::device($mac), Agent::os($mac), Agent::browser($mac)]);
        $this->assertSame('Instagram', Agent::browser($iphone . ' Instagram 300.0'));
    }

    public function test_ip_anonymisation(): void
    {
        $this->assertSame('203.0.113.0', Privacy::anonymize('203.0.113.42'));
        $this->assertSame('2001:db8:1::', Privacy::anonymize('2001:db8:1:2:3:4:5:6'));
        $this->assertSame('2001:db8:1::', Privacy::anonymize('2001:0db8:0001:ffff::1'));
        $this->assertSame('203.0.113.0', Privacy::anonymize('::ffff:203.0.113.42'));
        $this->assertSame('', Privacy::anonymize('not an ip'));
    }

    public function test_the_real_ip_comes_from_a_header_only_when_named(): void
    {
        $request = $this->request('/qr', 'GET', [], ['cf-connecting-ip' => '198.51.100.7', 'x-forwarded-for' => '192.0.2.1, 10.0.0.1'], '10.0.0.1');
        $this->assertSame('10.0.0.1', Privacy::client_ip($request), 'Never a header by default.');
        $this->settings(['ip_header' => 'CF-Connecting-IP']);
        $this->assertSame('198.51.100.7', Privacy::client_ip($request));
        $this->settings(['ip_header' => 'X-Forwarded-For']);
        $this->assertSame('192.0.2.1', Privacy::client_ip($request));
        $this->settings(['ip_header' => 'X-Missing']);
        $this->assertSame('10.0.0.1', Privacy::client_ip($request));
    }

    public function test_the_hash_changes_with_the_day(): void
    {
        $a = Privacy::visitor_hash('203.0.113.0', 'UA');
        $this->assertSame($a, Privacy::visitor_hash('203.0.113.0', 'UA'));
        $this->assertNotSame($a, Privacy::visitor_hash('203.0.113.0', 'UA2'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a);

        // Yesterday's salt: the daily job replaces it, and the same visitor gets another hash.
        update_option(Privacy::SALT_OPTION, ['day' => '2000-01-01', 'key' => base64_encode(random_bytes(32))]);
        Privacy::rotate_salt();
        $stored = get_option(Privacy::SALT_OPTION);
        $this->assertSame(wp_date('Y-m-d'), $stored['day']);
        $this->assertNotSame($a, Privacy::visitor_hash('203.0.113.0', 'UA'));
    }

    public function test_an_opening_is_recorded_anonymously(): void
    {
        $link = $this->link();
        $hit = Hits::record($link, $this->request('/qr?SRC=Card', 'GET', [], ['accept-language' => 'it-IT,it;q=0.9,en;q=0.8', 'referer' => 'https://www.instagram.com/p/xyz?igsh=1', 'cf-ipcountry' => 'IT']));
        $this->assertIsArray($hit);
        $this->assertSame('card', $hit['src']);
        $this->assertSame('it', $hit['lang']);
        $this->assertSame('instagram.com', $hit['referrer_host']);
        $this->assertSame('IT', $hit['country']);
        $this->assertSame('mobile', $hit['device']);
        $this->assertFalse($hit['is_bot']);
        $this->assertFalse($hit['is_repeat']);

        global $wpdb;
        $row = $wpdb->get_row('SELECT * FROM ' . Hits::table(), ARRAY_A); // phpcs:ignore
        $this->assertStringNotContainsString('203.0.113', implode('|', array_map('strval', $row)), 'No IP, whole or cut, is stored.');
        $this->assertSame(1, Links::find((int) $link['id'])['hits_total']);
        $this->assertNotNull(Links::find((int) $link['id'])['last_hit_at']);
    }

    public function test_head_is_not_recorded_and_previews_count_apart(): void
    {
        $link = $this->link();
        $this->assertNull(Hits::record($link, $this->request('/qr', 'HEAD')));

        $preview = Hits::record($link, $this->request('/qr', 'GET', [], ['user-agent' => 'WhatsApp/2.23.20.0 A']));
        $this->assertTrue($preview['is_bot']);
        $this->assertSame('whatsapp', $preview['bot_name']);

        $prefetch = Hits::record($link, $this->request('/qr', 'GET', [], ['sec-purpose' => 'prefetch;prerender']), time() + 100);
        $this->assertTrue($prefetch['is_bot']);
        $this->assertSame('prefetch', $prefetch['bot_name']);

        $this->assertSame(0, Links::find((int) $link['id'])['hits_total'], 'Only people count.');
    }

    public function test_two_openings_within_30_seconds_count_once(): void
    {
        $link = $this->link();
        $t = time();
        $this->assertFalse(Hits::record($link, $this->request('/qr'), $t)['is_repeat']);
        $this->assertTrue(Hits::record($link, $this->request('/qr'), $t + 2)['is_repeat'], 'The camera opened it twice.');
        $this->assertTrue(Hits::record($link, $this->request('/qr'), $t + 30)['is_repeat']);
        $this->assertFalse(Hits::record($link, $this->request('/qr'), $t + 120)['is_repeat']);
        // Another person at the same moment is another opening.
        $this->assertFalse(Hits::record($link, $this->request('/qr', 'GET', [], [], '198.51.100.9'), $t + 121)['is_repeat']);

        $this->assertSame(3, Links::find((int) $link['id'])['hits_total']);
        $report = Stats::report((int) $link['id']);
        $this->assertSame(3, $report['totals']['hits']);
        $this->assertSame(2, $report['totals']['repeats']);
        $this->assertSame(2, $report['totals']['visitors']);
    }

    public function test_more_than_60_a_minute_are_not_written(): void
    {
        global $wpdb;
        $link = $this->link();
        $t = time();
        for ($i = 0; $i < 65; $i++) {
            Hits::record($link, $this->request('/qr'), $t);
        }
        $this->assertSame(60, (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Hits::table())); // phpcs:ignore
    }

    public function test_retention_purge(): void
    {
        global $wpdb;
        $link = $this->link();
        Hits::record($link, $this->request('/qr'), (int) strtotime('-14 months'));
        Hits::record($link, $this->request('/qr', 'GET', [], [], '198.51.100.1'), (int) strtotime('-12 months'));
        Hits::record($link, $this->request('/qr', 'GET', [], [], '198.51.100.2'));
        $this->assertSame(1, Hits::purge_expired());
        $this->assertSame(2, (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Hits::table())); // phpcs:ignore
        $this->settings(['retention_months' => 1]);
        $this->assertSame(1, Hits::purge_expired());
    }

    public function test_purge_in_batches_schedules_the_rest(): void
    {
        global $wpdb;
        $link = $this->link();
        $old = gmdate('Y-m-d H:i:s', (int) strtotime('-2 years'));
        $values = implode(',', array_fill(0, 2000, $wpdb->prepare('(%d, %s, %s)', $link['id'], $old, str_repeat('a', 64))));
        for ($i = 0; $i < 51; $i++) {
            $wpdb->query('INSERT INTO ' . Hits::table() . " (link_id, hit_at, visitor_hash) VALUES $values"); // phpcs:ignore
        }
        $this->assertSame(100000, Hits::purge_expired());
        $this->assertNotFalse(wp_next_scheduled('qr_redirect_purge_more'));
        $this->assertSame(2000, Hits::purge_expired());
    }

    public function test_stats_and_csv_without_the_hash(): void
    {
        $link = $this->link();
        Hits::record($link, $this->request('/qr?src=card'));
        Hits::record($link, $this->request('/qr', 'GET', [], ['user-agent' => 'TelegramBot (like TwitterBot)']));
        $report = Stats::report(null);
        $this->assertSame(1, $report['totals']['hits']);
        $this->assertSame(1, $report['totals']['automatic']);
        $this->assertSame([['value' => 'card', 'hits' => 1]], $report['breakdowns']['src']);
        $this->assertCount(30, $report['series']);
        $this->assertSame(1, end($report['series'])['hits']);
        $this->assertSame(['hits' => 0, 'visitors' => 0], array_intersect_key($report['previous'], ['hits' => 1, 'visitors' => 1]));
        $this->assertSame(30, $report['days']);

        $this->settings(['exclude_bots' => false]);
        $this->assertSame(2, Stats::report(null)['totals']['hits']);

        $out = fopen('php://memory', 'w+');
        Stats::export($out, (int) $link['id']);
        rewind($out);
        $csv = (string) stream_get_contents($out);
        $this->assertStringStartsWith('hit_at,link,is_bot,bot_name,', $csv);
        $this->assertStringNotContainsString('visitor_hash', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1);
        $this->assertDoesNotMatchRegularExpression('/[0-9a-f]{64}/', $csv);
    }

    public function test_period_validation(): void
    {
        $this->assertWPError(Stats::period('2026-12-10', '2026-12-01'));
        $this->assertWPError(Stats::period('yesterday', ''));
        $period = Stats::period('2026-12-01', '2026-12-07');
        $this->assertSame(7, $period['days']);
    }

    public function test_hooks_and_webhook(): void
    {
        $link = $this->link();
        $this->settings(['webhook_url' => 'https://hooks.example.com/qr', 'webhook_secret' => 's3cret']);
        $logged = null;
        add_action('qr_redirect_hit_logged', static function (array $hit) use (&$logged): void {
            $logged = $hit;
        });
        $sent = null;
        add_filter('pre_http_request', static function ($pre, array $args, string $url) use (&$sent) {
            $sent = [$url, $args];
            return ['response' => ['code' => 200, 'message' => 'OK'], 'body' => '', 'headers' => [], 'cookies' => []];
        }, 10, 3);

        Hits::record($link, $this->request('/qr'));
        $this->assertIsArray($logged);
        $this->assertArrayNotHasKey('ip', $logged);
        $this->assertSame('https://hooks.example.com/qr', $sent[0]);
        $this->assertFalse($sent[1]['blocking']);
        $this->assertSame(1, $sent[1]['timeout']);
        $this->assertSame('sha256=' . hash_hmac('sha256', $sent[1]['body'], 's3cret'), $sent[1]['headers']['X-QR-Redirect-Signature']);
        $body = json_decode($sent[1]['body'], true);
        $this->assertSame('qr', $body['link']['slug']);
        $this->assertSame(Webhook::payload($logged, $link), $body);

        // Previews and repeats send nothing.
        $sent = null;
        Hits::record($link, $this->request('/qr'));
        Hits::record($link, $this->request('/qr', 'GET', [], ['user-agent' => 'WhatsApp/2']));
        $this->assertNull($sent);
    }
}
