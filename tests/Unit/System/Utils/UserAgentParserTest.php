<?php

declare(strict_types=1);

namespace Tests\Unit\System\Utils;

use Johncms\Utils\UserAgentParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserAgentParserTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function agents(): iterable
    {
        yield 'known bot' => [
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Googlebot',
        ];
        yield 'bot inside the KHTML comment' => [
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)',
            'ClaudeBot',
        ];
        yield 'bot after the comment' => [
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ShapBot/0.1.0',
            'ShapBot',
        ];
        yield 'bot without a version' => [
            'Mozilla/5.0 (compatible; ExampleCrawler)',
            'ExampleCrawler',
        ];
        yield 'safari without a version' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Safari',
            'Safari · iOS',
        ];
        yield 'mobile safari' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.7 Mobile/15E148 Safari/604.1',
            'Safari 18.7 · iOS',
        ];
        yield 'chrome on windows' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Chrome 131 · Windows',
        ];
        yield 'phone model ending with bot is not a bot' => [
            'Mozilla/5.0 (Linux; Android 11; CUBOT P50 Build/RP1A.200720.011) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
            'Chrome 120 · Android',
        ];
        yield 'bot with a hyphenated name' => [
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ChatGPT-User/1.0; +https://openai.com/bot)',
            'ChatGPT-User',
        ];
        yield 'bot followed by a hyphen' => [
            'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)',
            'Slackbot',
        ];
        yield 'google ads bot' => [
            'AdsBot-Google (+http://www.google.com/adsbot.html)',
            'AdsBot-Google',
        ];
        yield 'link previewer' => [
            'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
            'facebookexternalhit',
        ];
        yield 'meta web indexer posing as edge' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0 (compatible; meta-webindexer/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler))',
            'meta-webindexer',
        ];
        yield 'crawler named only by the link after its version' => [
            'Mozilla/5.0 (compatible; ExampleIndexer/2.0 (+https://example.com/about-our-indexer))',
            'ExampleIndexer',
        ];
        yield 'crawler with the link after a semicolon' => [
            'Mozilla/5.0 (compatible; Archivist/1.4; +http://example.org/archivist.html)',
            'Archivist',
        ];
        yield 'crawler with a model between the name and the version' => [
            'Mozilla/5.0 (compatible; Qwantify/Bleriot/1.1; +https://help.qwant.com/bot)',
            'Qwantify',
        ];
        yield 'yahoo' => [
            'Mozilla/5.0 (compatible; Yahoo! Slurp; http://help.yahoo.com/help/us/ysearch/slurp)',
            'Slurp',
        ];
        yield 'headless chrome' => [
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0.0.0 Safari/537.36',
            'HeadlessChrome',
        ];
        yield 'curl' => ['curl/8.5.0', 'curl'];
        yield 'python requests' => ['python-requests/2.31.0', 'python-requests'];
        yield 'yandex browser' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 YaBrowser/24.12.0.0 Safari/537.36',
            'Yandex Browser 24.12 · Windows',
        ];
        yield 'uc browser' => [
            'Mozilla/5.0 (Linux; U; Android 10; en-US; RMX2185) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/78.0.3904.108 UCBrowser/13.4.0.1306 Mobile Safari/537.36',
            'UC Browser 13.4 · Android',
        ];
        yield 'vivaldi' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Vivaldi/7.0.3495.18',
            'Vivaldi 7 · Windows',
        ];
        yield 'edge' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.2903.86',
            'Edge 131 · Windows',
        ];
        yield 'firefox' => [
            'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
            'Firefox 133 · Linux',
        ];
        yield 'legacy opera' => [
            'Opera/9.80 (Windows NT 6.1; WOW64) Presto/2.12.388 Version/12.16',
            'Opera 12.16 · Windows',
        ];
        yield 'internet explorer 11' => [
            'Mozilla/5.0 (Windows NT 10.0; WOW64; Trident/7.0; rv:11.0) like Gecko',
            'Internet Explorer 11 · Windows',
        ];
        yield 'harmonyos' => [
            'Mozilla/5.0 (Linux; Android 12; HarmonyOS; NOH-AN00) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/99.0 Mobile Safari/537.36',
            'Chrome 99 · HarmonyOS',
        ];
        yield 'unknown agent' => ['SomethingElse', ''];
        yield 'empty agent' => ['', ''];
    }

    #[DataProvider('agents')]
    public function testSummarize(string $agent, string $expected): void
    {
        self::assertSame($expected, UserAgentParser::summarize($agent));
    }
}
