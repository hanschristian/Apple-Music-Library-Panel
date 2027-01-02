<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/** Where to listen to a song, album or artist: its own page on each service or, if unknown, a search. */
final class Services
{
    /**
     * @param array<string, mixed> $song
     * @return array<string, string> address by service
     */
    public static function song(array $song): array
    {
        return self::links(
            '/' . self::lastfm($song['artist']) . '/_/' . self::lastfm($song['title']),
            "{$song['artist']} {$song['title']}",
            $song['links'] + self::discogs($song['discogs_master'], $song['discogs_release'])
        );
    }

    /**
     * The embedded player of some songs, one after another, or null when none has its own address on YouTube Music.
     *
     * @param array<string> $addresses
     */
    public static function player(array $addresses): ?string
    {
        $ids = array_values(self::videos($addresses));
        // With a list, the player starts at the first song of the list, not at that of the address.
        return $ids === [] ? null : "https://www.youtube-nocookie.com/embed/$ids[0]?autoplay=1&playsinline=1"
            . (count($ids) > 1 ? '&playlist=' . implode(',', $ids) : '');
    }

    /** ID on YouTube of each address that has one, with the same keys. @param array<string> $addresses @return array<string> */
    public static function videos(array $addresses): array
    {
        $ids = [];
        foreach ($addresses as $key => $address) {
            if (preg_match('~^https://(?:music|www)\.youtube\.com/watch\?v=([\w-]{11})(?:&|$)~D', $address, $match)) {
                $ids[$key] = $match[1];
            }
        }
        return $ids;
    }

    /** Page of the same video as an embedded player, for who cannot or does not want to use it. */
    public static function watch(string $player): string
    {
        return 'https://www.youtube.com/watch?v=' . substr(strtok($player, '?') ?: '', -11);
    }

    /**
     * @param array<string, mixed> $album
     * @return array<string, string>
     */
    public static function album(array $album): array
    {
        $first = static fn (string $field): ?string => array_values(array_filter(
            array_column($album['tracks'], $field)
        ))[0] ?? null;
        return self::links(
            '/' . self::lastfm($album['is_various'] ? 'Various Artists' : $album['artist'])
                . '/' . self::lastfm($album['title']),
            $album['is_various'] ? $album['title'] : "{$album['artist']} {$album['title']}",
            $album['links'] + self::discogs(
                (string) ($album['discogs']['master_id'] ?? $first('discogs_master')),
                (string) ($album['discogs']['release_id'] ?? $first('discogs_release'))
            )
        );
    }

    /**
     * @param array<string, mixed> $artist
     * @return array<string, string>
     */
    public static function artist(array $artist): array
    {
        return self::links(
            '/' . self::lastfm($artist['name']),
            $artist['name'],
            array_filter(['discogs' => $artist['discogs']['url'] ?? null]),
            'artist'
        );
    }

    /**
     * @param array<string, string> $known
     * @return array<string, string>
     */
    private static function links(string $lastfm, string $search, array $known, string $type = 'all'): array
    {
        $text = urlencode($search);
        return [
            'lastfm' => "https://www.last.fm/music$lastfm",
            'apple' => $known['apple'] ?? "https://music.apple.com/search?term=$text",
            'discogs' => $known['discogs'] ?? "https://www.discogs.com/search/?q=$text&type=$type",
            'youtube' => $known['youtube'] ?? "https://music.youtube.com/search?q=$text",
            'spotify' => $known['spotify'] ?? 'https://open.spotify.com/search/' . rawurlencode($search),
        ];
    }

    /** @return array<string, string> */
    private static function discogs(?string $master, ?string $release): array
    {
        foreach (['master' => $master, 'release' => $release] as $kind => $id) {
            if ($id !== null && ctype_digit($id) && (int) $id > 0) {
                return ['discogs' => "https://www.discogs.com/$kind/$id"];
            }
        }
        return [];
    }

    private static function lastfm(string $name): string
    {
        return urlencode(strtr($name, '/', ' '));
    }
}
