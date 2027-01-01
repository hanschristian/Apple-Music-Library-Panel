<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

/** Where a visit comes from. */
final class Source
{
    public const LONGEST = 300;

    /**
     * The page with the link, without its query, or what the link says in utm_source, which goes first.
     * Null for a link of this website, or when it is not known.
     *
     * @param string $host of the website
     * @param string $base path of the website, with both slashes
     */
    public static function find(string $referrer, string $label, string $host, string $base): ?string
    {
        $label = trim((string) preg_replace('~^https?://~i', '', mb_scrub($label)));
        if (preg_match('~^[\w.-]+(/[^\s?#]*)?$~u', $label)) {
            return mb_substr(rtrim(strtolower(strtok($label, '/')) . strstr($label, '/'), '/'), 0, self::LONGEST);
        }
        $parts = parse_url(mb_scrub($referrer));
        $from = preg_replace('~^www\.~', '', strtolower($parts['host'] ?? ''));
        $path = $parts['path'] ?? '/';
        if ($from === '' || ($from === preg_replace('~^www\.~', '', $host) && str_starts_with("$path/", $base))) {
            return null;
        }
        // Apps give their name instead of an address.
        $scheme = in_array($parts['scheme'] ?? '', ['http', 'https'], true) ? '' : ($parts['scheme'] ?? '') . '://';
        return mb_substr($scheme . $from . rtrim($path, '/'), 0, self::LONGEST);
    }
}
