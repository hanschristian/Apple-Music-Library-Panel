<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

/** What a program says that it is: a bot, or the device, browser and system of a person. */
final class UserAgent
{
    private const BOTS = '~bot\b|bot/|crawl|spider|slurp|archiver|facebookexternalhit|embedly|preview|monitor|uptime|'
        . 'pingdom|feedfetcher|feedly|rss|curl|wget|python|go-http|java/|okhttp|libwww|httpclient|axios|node-fetch|'
        . 'headless|phantom|scrapy|lighthouse|pagespeed|gtmetrix|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|'
        . 'gptbot|claudebot|ccbot|perplexity|amazonbot|applebot|bingpreview|yandex|baidu|duckduckbot|seznam|'
        . 'sogou|exabot|ia_archiver|zgrab|masscan|nmap|nikto|censys|expanse|scan~i';

    private const BOT_NAME = '~([A-Za-z][\w.-]*(?:bot|crawler|spider|Bot|Crawler|Spider)[\w.-]*)~';

    // The first one that matches counts, so the order matters.
    private const BROWSERS = [
        'Edge' => '~Edg(e|A|iOS)?/~', 'Opera' => '~OPR/|Opera~', 'Samsung Internet' => '~SamsungBrowser~',
        'Firefox' => '~Firefox/|FxiOS~', 'Vivaldi' => '~Vivaldi~', 'Chrome' => '~Chrome/|CriOS~',
        'Safari' => '~Safari/~',
    ];

    private const SYSTEMS = [
        'iOS' => '~iPhone|iPad|iPod~', 'Android' => '~Android~', 'macOS' => '~Mac OS X|Macintosh~',
        'Windows' => '~Windows~', 'ChromeOS' => '~CrOS~', 'Linux' => '~Linux~',
    ];

    public function __construct(private readonly string $text)
    {
    }

    /** Name of the bot, or null for the browser of a person. */
    public function bot(): ?string
    {
        if ($this->text === '' || $this->text === '-') {
            return '(no user agent)';
        }
        $isBrowser = str_contains($this->text, 'Mozilla/') || str_contains($this->text, 'Opera');
        if ($isBrowser && !preg_match(self::BOTS, $this->text)) {
            return null;
        }
        if (preg_match(self::BOT_NAME, $this->text, $match)) {
            return mb_substr($match[1], 0, 40);
        }
        $name = explode('/', explode(' ', $this->text, 2)[0], 2)[0];
        if (strtolower($name) === 'mozilla') {
            $name = preg_match('~compatible; ([^;)/ ]+)~', $this->text, $match) ? $match[1] : '';
        }
        return mb_substr($name, 0, 40) ?: 'Other bot';
    }

    public function device(): string
    {
        return match (1) {
            preg_match('~iPad|Tablet|Android(?!.*Mobile)~', $this->text) => 'tablet',
            preg_match('~Mobi|iPhone|iPod|Windows Phone~', $this->text) => 'mobile',
            default => 'desktop',
        };
    }

    public function browser(): string
    {
        return $this->first(self::BROWSERS);
    }

    public function system(): string
    {
        return $this->first(self::SYSTEMS);
    }

    /** @param array<string, string> $names */
    private function first(array $names): string
    {
        foreach ($names as $name => $pattern) {
            if (preg_match($pattern, $this->text)) {
                return $name;
            }
        }
        return 'Other';
    }
}
