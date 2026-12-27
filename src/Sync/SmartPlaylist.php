<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

/** Playlists that exist only on the website, made of rules. */
final class SmartPlaylist
{
    /**
     * @param array<string, mixed> $rules match (any or all), genre, grouping, language, year_from,
     *     year_to, decade, min_plays, loved, added_after, sort, reverse and limit. With songs, a list
     *     of their uid, the playlist has those ones in that order, and nothing else counts
     * @param iterable<array<string, mixed>> $songs songs worked out by LibraryBuilder
     * @return list<int> IDs of the songs, in order
     */
    public static function songs(array $rules, iterable $songs): array
    {
        if (isset($rules['songs'])) {
            $places = array_flip($rules['songs']);
            $found = [];
            foreach ($songs as $song) {
                if (isset($places[$song['uid']])) {
                    $found[$places[$song['uid']]] = $song['id'];
                }
            }
            ksort($found);
            return array_values($found);
        }
        $found = [];
        foreach ($songs as $song) {
            if (self::matches($rules, $song)) {
                $found[] = $song;
            }
        }
        $order = match ($rules['sort'] ?? 'title') {
            'artist' => static fn (array $s): array => [Text::sortKey($s['artist']), $s['sort']],
            'year' => static fn (array $s): array => [$s['year'] ?? 0, $s['sort']],
            'plays' => static fn (array $s): array => [-$s['play_count']],
            'added' => static fn (array $s): array => [$s['added_at'] ?? 0],
            default => static fn (array $s): array => [$s['sort']],
        };
        $direction = empty($rules['reverse']) ? 1 : -1;
        usort($found, static fn (array $a, array $b): int => $direction * self::compare($order($a), $order($b)));
        $ids = array_column($found, 'id');
        return empty($rules['limit']) ? $ids : array_slice($ids, 0, (int) $rules['limit']);
    }

    /**
     * Texts are compared byte by byte, never as numbers.
     *
     * @param list<string|int> $a
     * @param list<string|int> $b
     */
    public static function compare(array $a, array $b): int
    {
        foreach ($a as $i => $value) {
            $result = is_string($value) ? strcmp($value, (string) $b[$i]) : $value <=> $b[$i];
            if ($result !== 0) {
                return $result;
            }
        }
        return 0;
    }

    /**
     * @param array<string, mixed> $rules
     * @param array<string, mixed> $song
     */
    private static function matches(array $rules, array $song): bool
    {
        foreach (['genre', 'grouping', 'language'] as $kind) {
            $wanted = array_unique(array_map(Text::fold(...), array_map(strval(...), (array) ($rules[$kind] ?? []))));
            $common = array_intersect($wanted, array_map(Text::fold(...), $song['terms'][$kind]));
            if ($wanted && count($common) < (($rules['match'] ?? 'any') === 'any' ? 1 : count($wanted))) {
                return false;
            }
        }
        $year = $song['year'] ?? 0;
        return !(
            (!empty($rules['year_from']) && $year < $rules['year_from'])
            || (!empty($rules['year_to']) && (!$year || $year > $rules['year_to']))
            || (!empty($rules['decade']) && LibraryBuilder::decade($year) !== $rules['decade'])
            || (!empty($rules['min_plays']) && $song['play_count'] < $rules['min_plays'])
            || (!empty($rules['loved']) && !$song['loved'])
            || (!empty($rules['added_after'])
                && ($song['added_at'] ?? 0) < strtotime($rules['added_after'] . ' UTC'))
        );
    }
}
