<?php

/**
 * What the User-Agent says, in families only: device, system, browser, and whether the
 * opening comes from a program (a link preview, a search engine, a script) rather than a
 * person. A few regular expressions; versions are never kept.
 */

declare(strict_types=1);

namespace QrRedirect\Tracking;

final class Agent
{
    /** pattern => bot name. Link previews first: they are the most common on short links. */
    private const BOTS = [
        '/whatsapp/i' => 'whatsapp',
        '/facebookexternalhit|facebot|facebookcatalog/i' => 'facebook',
        '/telegrambot/i' => 'telegram',
        '/slackbot|slack-imgproxy/i' => 'slack',
        '/twitterbot/i' => 'twitter',
        '/linkedinbot/i' => 'linkedin',
        '/discordbot/i' => 'discord',
        '/skypeuripreview/i' => 'skype',
        '/pinterest/i' => 'pinterest',
        '/googlebot|google-inspectiontool|googleother|adsbot-google|mediapartners-google|google-read-aloud/i' => 'googlebot',
        '/bingbot|bingpreview|msnbot/i' => 'bingbot',
        '/applebot/i' => 'applebot',
        '/duckduckbot|duckassistbot/i' => 'duckduckbot',
        '/yandex(bot|images|mobilebot)?/i' => 'yandexbot',
        '/^curl\//i' => 'curl',
        '/^wget\//i' => 'wget',
        '/python-requests|python-urllib|aiohttp|httpx/i' => 'python',
        '/go-http-client/i' => 'go-http-client',
        '/headlesschrome/i' => 'headlesschrome',
        '/node-fetch|axios\/|undici/i' => 'node',
        '/(?<!cu)bot\b|crawler|spider|preview|scraper|monitor|uptime/i' => 'other',
    ];

    /**
     * Whether a program asked, and which one.
     *
     * @param array<string,string> $headers
     * @return array{0:bool,1:?string}
     */
    public static function bot(string $user_agent, array $headers = []): array
    {
        $name = null;
        if (trim($user_agent) === '') {
            $name = 'no-user-agent';
        } else {
            foreach (self::BOTS as $pattern => $bot) {
                if (preg_match($pattern, $user_agent)) {
                    $name = $bot;
                    break;
                }
            }
        }
        /**
         * Whether an opening comes from a program rather than a person.
         *
         * @param bool                 $is_bot
         * @param string               $user_agent
         * @param array<string,string> $headers Lower-case names.
         */
        $is_bot = (bool) apply_filters('qr_redirect_is_bot', $name !== null, $user_agent, $headers);
        if (!$is_bot) {
            return [false, null];
        }
        return [true, $name ?? 'other'];
    }

    /** mobile, tablet, desktop or other. */
    public static function device(string $ua): string
    {
        return match (true) {
            $ua === '' => 'other',
            (bool) preg_match('/ipad|tablet|kindle|silk\/|playbook|(android(?!.*mobile))/i', $ua) => 'tablet',
            (bool) preg_match('/mobi|iphone|ipod|android.*mobile|windows phone|blackberry|opera mini/i', $ua) => 'mobile',
            (bool) preg_match('/windows nt|macintosh|mac os x|x11|linux x86_64|cros/i', $ua) => 'desktop',
            default => 'other',
        };
    }

    /** iOS, Android, Windows, macOS, Linux or other. */
    public static function os(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/iphone|ipad|ipod|cpu (iphone )?os \d/i', $ua) => 'iOS',
            (bool) preg_match('/android/i', $ua) => 'Android',
            (bool) preg_match('/windows/i', $ua) => 'Windows',
            (bool) preg_match('/macintosh|mac os x/i', $ua) => 'macOS',
            (bool) preg_match('/linux|x11|cros/i', $ua) => 'Linux',
            default => 'other',
        };
    }

    /** The browser family. In-app browsers (Instagram, Facebook) count as their own. */
    public static function browser(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/instagram/i', $ua) => 'Instagram',
            (bool) preg_match('/fban|fbav|fb_iab/i', $ua) => 'Facebook',
            (bool) preg_match('/edg(e|a|ios)?\//i', $ua) => 'Edge',
            (bool) preg_match('/opr\/|opera|opt\//i', $ua) => 'Opera',
            (bool) preg_match('/samsungbrowser/i', $ua) => 'Samsung Internet',
            (bool) preg_match('/firefox|fxios/i', $ua) => 'Firefox',
            (bool) preg_match('/chrome|crios|chromium/i', $ua) => 'Chrome',
            (bool) preg_match('/safari|applewebkit.*mobile/i', $ua) => 'Safari',
            default => 'other',
        };
    }
}
