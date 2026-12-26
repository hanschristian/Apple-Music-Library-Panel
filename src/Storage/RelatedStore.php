<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * Songs related to one song. The score adds up genres and groupings in common (the rarer, the more
 * they count), the same artist or album artist, a close decade, the same language, and how often
 * both songs are played in the same session.
 */
final class RelatedStore
{
    private const WEIGHTS = [
        'terms' => 1.0, 'artist' => 3.0, 'album_artist' => 2.0, 'decade' => 0.8, 'decade_near' => 0.3,
        'language' => 0.8, 'colisten' => 6.0,
    ];

    /** Terms on more songs than this add to the score, but do not bring candidates. */
    private const COMMON_TERM = 700;

    /** Songs played within this number of plays of each other are played together. */
    private const WINDOW = 4;

    /** Seconds of silence that end a session. */
    private const SESSION_GAP = 1800;

    /** @param array<string, float> $weights */
    public function __construct(private readonly Db $db, private readonly array $weights = [])
    {
    }

    /**
     * @param array<string, mixed> $song from CatalogStore::song()
     * @return list<array<string, mixed>> songs with the column why: reason, or the terms and decade in common
     */
    public function find(array $song, int $limit, CatalogStore $catalog): array
    {
        $weights = $this->weights + self::WEIGHTS;
        $terms = $this->termsOf([$song['id']])[$song['id']] ?? [];
        $together = $this->playedTogether($song['id']);
        $total = (int) $this->db->value('SELECT COUNT(*) FROM songs WHERE path IS NOT NULL');
        $rarity = static fn (array $list): float => array_sum(
            array_map(static fn (int $songs): float => log($total / $songs) ** 2, $list)
        );
        $norm = sqrt($rarity($terms['topic'] ?? [])) ?: 1.0;
        $candidates = $this->candidates($song, $terms['topic'] ?? [], array_keys($together));
        $others = $this->termsOf(array_column($candidates, 'id'));
        $scores = $parts = [];
        foreach ($candidates as $other) {
            $id = $other['id'];
            $theirs = $others[$id] ?? [];
            $part = [];
            $shared = array_intersect_key($terms['topic'] ?? [], $theirs['topic'] ?? []);
            if ($shared) {
                $part['terms'] = 3 * $weights['terms'] * $rarity($shared)
                    / ($norm * (sqrt($rarity($theirs['topic'])) ?: 1.0));
            }
            if ($other['artist_id'] === $song['artist_id']) {
                $part['artist'] = $weights['artist'];
            } elseif (!$song['compilation'] && $other['album_artist_id'] === $song['album_artist_id']) {
                $part['album_artist'] = $weights['album_artist'];
            }
            if ($song['year'] && $other['year']) {
                $distance = abs(intdiv($song['year'] - 1, 10) - intdiv($other['year'] - 1, 10));
                $name = [0 => 'decade', 1 => 'decade_near'][$distance] ?? null;
                $part += $name ? [$name => $weights[$name]] : [];
            }
            if (array_intersect_key($terms['language'] ?? [], $theirs['language'] ?? [])) {
                $part['language'] = $weights['language'];
            }
            if (isset($together[$id])) {
                $part['colisten'] = $weights['colisten'] * $together[$id]
                    / sqrt(max(1, $song['scrobbles']) * max(1, $other['scrobbles']));
            }
            $scores[$id] = round(array_sum($part), 9);
            $parts[$id] = $part;
        }
        // The sort is stable: with the same score, the song that was imported first goes first.
        arsort($scores);
        $songs = $catalog->songsById(array_slice(array_keys(array_filter($scores)), 0, $limit));
        foreach ($songs as $id => $row) {
            $songs[$id]['why'] = $this->why($song, $row, $parts[$id], $catalog);
        }
        return array_values($songs);
    }

    /**
     * @param array<string, mixed> $song
     * @param array<int, int> $topics songs by term
     * @param list<int> $together
     * @return list<array<string, mixed>>
     */
    private function candidates(array $song, array $topics, array $together): array
    {
        $rare = array_filter($topics, static fn (int $songs): bool => $songs <= self::COMMON_TERM);
        $sources = [
            'SELECT id FROM songs WHERE artist_id = ?' => $song['artist_id'],
            'SELECT value FROM json_each(?)' => json_encode($together),
            'SELECT song_id FROM song_terms WHERE term_id IN (SELECT value FROM json_each(?))'
                => json_encode(array_keys($rare)),
        ];
        if (!$song['compilation']) {
            $sources['SELECT s.id FROM songs s JOIN albums b ON b.id = s.album_id WHERE b.artist_id = ?']
                = $song['album_artist_id'];
        }
        // The other versions of the song have their own list.
        return $this->db->rows(
            'SELECT s.id, s.artist_id, s.year, s.scrobbles, b.artist_id AS album_artist_id
             FROM songs s JOIN albums b ON b.id = s.album_id
             WHERE s.path IS NOT NULL AND s.title_key <> ? AND s.id IN (' . implode(' UNION ', array_keys($sources))
            . ') ORDER BY s.id',
            [$song['title_key'], ...array_values($sources)]
        );
    }

    /**
     * @param list<int> $songs
     * @return array<int, array<string, array<int, int>>> by song: genres and groupings (topic) and
     *     languages, each term with its number of songs
     */
    private function termsOf(array $songs): array
    {
        $terms = [];
        $rows = $this->db->rows(
            "SELECT l.song_id, t.id, t.songs, t.kind = 'language' AS language
             FROM song_terms l JOIN terms t ON t.id = l.term_id
             WHERE l.song_id IN (SELECT value FROM json_each(?)) AND t.kind <> 'country'",
            [json_encode($songs)]
        );
        foreach ($rows as $row) {
            $terms[$row['song_id']][$row['language'] ? 'language' : 'topic'][$row['id']] = $row['songs'];
        }
        return $terms;
    }

    /** @return array<int, int> times that each song was played close to this one, in the same session */
    private function playedTogether(int $song): array
    {
        $plays = 'FROM plays p JOIN heard h ON h.id = p.heard_id WHERE p.duplicate = 0 AND h.song_id';
        $times = [];
        foreach ($this->db->rows("SELECT p.played_at $plays = ? ORDER BY p.played_at", [$song]) as $play) {
            foreach (['<' => 'DESC', '>' => 'ASC'] as $side => $order) {
                $last = $play['played_at'];
                $near = $this->db->rows(
                    "SELECT h.song_id, p.played_at $plays IS NOT NULL AND p.played_at $side ?
                     ORDER BY p.played_at $order LIMIT " . self::WINDOW,
                    [$last]
                );
                foreach ($near as $other) {
                    if (abs($other['played_at'] - $last) > self::SESSION_GAP) {
                        break;
                    }
                    $last = $other['played_at'];
                    $times[$other['song_id']] = ($times[$other['song_id']] ?? 0) + 1;
                }
            }
        }
        unset($times[$song]);
        return $times;
    }

    /**
     * @param array<string, mixed> $song
     * @param array<string, mixed> $other
     * @param array<string, float> $parts
     * @return array{reason: string}|array{terms: list<array<string, mixed>>, year: ?int}
     */
    private function why(array $song, array $other, array $parts, CatalogStore $catalog): array
    {
        arsort($parts);
        $top = (string) array_key_first($parts);
        if ($top === 'artist' && $other['album_id'] === $song['album_id']) {
            return ['reason' => 'album'];
        }
        if (in_array($top, ['artist', 'album_artist', 'colisten'], true)) {
            return ['reason' => $top];
        }
        $theirs = $catalog->songTerms($other['id']);
        $shared = static fn (string $kind): array => array_values(array_filter(
            $theirs[$kind],
            static fn (array $term): bool => in_array($term['path'], array_column($song['terms'][$kind], 'path'), true)
        ));
        $year = isset($parts['decade']) ? $other['year'] : null;
        $terms = array_slice($shared('genre'), 0, 2);
        if (count($terms) + (int) ($year !== null) < 2) {
            $terms = [...$terms, ...array_slice($shared('language'), 0, 1)];
        }
        return $terms || $year !== null ? ['terms' => $terms, 'year' => $year] : ['reason' => 'similar'];
    }
}
