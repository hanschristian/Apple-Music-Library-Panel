<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/** The most played artists of an account of Last.fm. Only the server asks for them, never the browser. */
final class Lastfm
{
    private const ADDRESS = 'https://ws.audioscrobbler.com/2.0/';
    private const ARTISTS = 500;
    private const SECONDS = 8;
    private const MAX_BYTES = 4000000;

    /** Errors of Last.fm that the visitor can do something about. */
    private const PROBLEMS = [6 => 'user', 17 => 'private'];

    public static function isUser(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{2,30}$/D', $name);
    }

    /** @return array<string, int>|string plays by artist, or the name of a problem */
    public static function artists(string $user, string $key): array|string
    {
        $handle = curl_init(self::ADDRESS . '?' . http_build_query([
            'method' => 'user.gettopartists', 'user' => $user, 'limit' => self::ARTISTS, 'format' => 'json', 'api_key' => $key,
        ]));
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'MusicLibrary/1.0',
            CURLOPT_CONNECTTIMEOUT => self::SECONDS, CURLOPT_TIMEOUT => self::SECONDS, CURLOPT_ENCODING => '',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static fn ($handle, int $size, int $received): int => (int) ($received > self::MAX_BYTES),
        ]);
        $body = curl_exec($handle);
        curl_close($handle);
        return self::read(is_string($body) ? $body : '');
    }

    /** @return array<string, int>|string */
    public static function read(string $body): array|string
    {
        $data = json_decode($body, true);
        if (!isset($data['topartists'])) {
            return self::PROBLEMS[$data['error'] ?? 0] ?? 'down';
        }
        $found = $data['topartists']['artist'] ?? [];
        $artists = [];
        // With only one artist, it is not in a list.
        foreach (isset($found['name']) ? [$found] : $found as $artist) {
            if (is_string($artist['name'] ?? null) && (int) ($artist['playcount'] ?? 0) > 0) {
                $artists[mb_substr($artist['name'], 0, 200)] = (int) $artist['playcount'];
            }
        }
        return $artists ?: 'empty';
    }
}
