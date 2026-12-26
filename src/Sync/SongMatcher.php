<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

/** Finds the song of the library that a play from another source belongs to. */
final class SongMatcher
{
    private const MIN_UNIQUE_TITLE = 6;

    /** @var array<string, list<array<string, mixed>>> */
    private array $exact = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $loose = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $titles = [];

    /** @var array<string, string> */
    private static array $cache = [];

    /** @param iterable<array<string, mixed>> $songs id, title, artist, album_artist, album and added_at */
    public function __construct(iterable $songs)
    {
        foreach ($songs as $song) {
            $title = self::looseText($song['title']);
            $this->titles[$title][] = $song;
            foreach (array_unique([$song['artist'], $song['album_artist']]) as $artist) {
                $this->exact[Text::words($artist) . "\x1f" . Text::words($song['title'])][] = $song;
                $this->loose[self::looseText($artist) . "\x1f" . $title][] = $song;
            }
        }
    }

    /** ID of the song, or null: exact artist and title, then without versions, then by title alone. */
    public function find(string $artist, string $title, string $album = ''): ?int
    {
        $songs = $this->exact[Text::words($artist) . "\x1f" . Text::words($title)]
            ?? $this->loose[self::looseText($artist) . "\x1f" . self::looseText($title)]
            ?? $this->byTitle($artist, $title, $album);
        if (!$songs) {
            return null;
        }
        $wanted = Text::words($album);
        if (count($songs) > 1 && $album !== '') {
            foreach ($songs as $song) {
                if (Text::words($song['album']) === $wanted) {
                    return $song['id'];
                }
            }
        }
        $first = $songs[0];
        foreach ($songs as $song) {
            if (($song['added_at'] ?? 0) < ($first['added_at'] ?? 0)) {
                $first = $song;
            }
        }
        return $first['id'];
    }

    /**
     * The artist shares a word or the album is the same. A long title that only one song has is
     * enough by itself, because the artist may have another name here.
     *
     * @return list<array<string, mixed>>
     */
    private function byTitle(string $artist, string $title, string $album): array
    {
        $key = self::looseText($title);
        $songs = $this->titles[$key] ?? [];
        $words = self::longWords($artist);
        $wanted = Text::words($album);
        $good = array_values(array_filter(
            $songs,
            static fn (array $s): bool => array_intersect(
                $words,
                [...self::longWords($s['artist']), ...self::longWords($s['album_artist'])]
            ) || ($wanted !== '' && Text::words($s['album']) === $wanted)
        ));
        if ($good) {
            return $good;
        }
        return count($songs) === 1 && mb_strlen($key) >= self::MIN_UNIQUE_TITLE ? $songs : [];
    }

    /** @return list<string> */
    private static function longWords(string $text): array
    {
        return array_values(array_filter(
            explode(' ', self::looseText($text)),
            static fn (string $word): bool => mb_strlen($word) > 2
        ));
    }

    /** Without brackets, versions, guest artists or a leading "The". */
    private static function looseText(string $text): string
    {
        if (isset(self::$cache[$text])) {
            return self::$cache[$text];
        }
        $plain = Text::words((string) preg_replace([
            '/(*UCP)\s*[(\[][^)\]]*[)\]]/u',
            '/(*UCP)\s+-\s+(remaster(ed)?|live|single version|radio edit|mono|stereo).*$/iu',
            '/(*UCP)\s+(feat\.?|ft\.?|featuring|with)\s+.*$/iu',
        ], '', $text));
        if (count(self::$cache) >= Text::REMEMBERED) {
            self::$cache = [];
        }
        return self::$cache[$text] = str_starts_with($plain, 'the ') ? substr($plain, 4) : $plain;
    }
}
