<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\OrderStore;

/**
 * Genres that are written in several ways in the songs, such as Italo-Disco and Italo Disco (docs/corrections.md).
 *
 * The one with hyphens or signs is replaced only when the library also has the same one without them.
 */
final class Genres
{
    /** Setting: whether they are corrected each time that the Mac sends songs. It belongs to one copy of the website. */
    public const AUTOMATIC = 'names.clean_genres';

    public function __construct(private readonly Db $db)
    {
    }

    /**
     * @param array<string, int> $songs number of songs by genre, as it is written
     * @return array<string, string> the genre that replaces each one that has to change
     */
    public static function replacements(array $songs): array
    {
        $clean = [];
        foreach ($songs as $name => $count) {
            $name = (string) $name;
            $best = $clean[self::key($name)] ?? null;
            if (!self::hasSigns($name) && ($best === null || [$count, $best] > [$songs[$best], $name])) {
                $clean[self::key($name)] = $name;
            }
        }
        $new = [];
        foreach (array_keys($songs) as $name) {
            $name = (string) $name;
            if (self::hasSigns($name) && isset($clean[self::key($name)])) {
                $new[$name] = $clean[self::key($name)];
            }
        }
        return $new;
    }

    /** @return list<array{old: string, new: string, songs: int}> what correct() would change */
    public function found(): array
    {
        $counts = $this->counts();
        $found = [];
        foreach (self::replacements($counts) as $old => $new) {
            $found[] = ['old' => (string) $old, 'new' => $new, 'songs' => $counts[$old]];
        }
        return $found;
    }

    /** Corrects them on the website, and asks the Mac to do it in the files and in Music. @return int songs */
    public function correct(int $now): int
    {
        $new = self::replacements($this->counts());
        if (!$new) {
            return 0;
        }
        $changes = [];
        foreach ($this->tags() as $song) {
            $genres = Terms::values($song['genre_tag']);
            if (array_intersect_key($new, array_flip($genres))) {
                $genres = array_map(static fn (string $g): string => $new[$g] ?? $g, $genres);
                $changes[$song['uid']] = ['genre' => implode('/ ', array_unique($genres))];
            }
        }
        return (new OrderStore($this->db))->correct($changes, $now);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];
        foreach ($this->tags() as $song) {
            foreach (Terms::values($song['genre_tag']) as $genre) {
                $counts[$genre] = ($counts[$genre] ?? 0) + 1;
            }
        }
        return $counts;
    }

    /** @return iterable<array{uid: string, genre_tag: string}> */
    private function tags(): iterable
    {
        return $this->db->each('SELECT uid, genre_tag FROM songs WHERE removed_at IS NULL AND genre_tag IS NOT NULL ORDER BY id');
    }

    private static function hasSigns(string $genre): bool
    {
        return (bool) preg_match('/[^\p{L}\p{M}\p{N} ]/u', $genre);
    }

    /** The same for "Synth-Pop", "Synth Pop" and "SynthPop". Accents count. */
    private static function key(string $genre): string
    {
        return (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', Text::fold($genre));
    }
}
