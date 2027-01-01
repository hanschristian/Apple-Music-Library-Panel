<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use DateTimeImmutable;

/**
 * Lists worked out from what has been played: tops, last played, charts and memories.
 * Lists with a value are rows with one more column, value: plays, a date or a year.
 */
final class InsightStore
{
    private const DAY = 86400;

    /** Days of each chart. The charts end at the last play, because an export is not live. */
    public const PERIODS = ['week' => 7, 'month' => 30, 'year' => 365, 'all' => null];

    private const HEARD = 'FROM plays p JOIN heard h ON h.id = p.heard_id WHERE p.duplicate = 0';

    public function __construct(
        private readonly Db $db,
        private readonly CatalogStore $catalog,
        private readonly DateTimeImmutable $now,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function topSongs(Scope $scope, int $limit): array
    {
        return $this->songs('s.plays', $scope, 's.plays > 0', 's.plays DESC, s.title, s.id', $limit);
    }

    /** @return list<array<string, mixed>> */
    public function lastSongs(Scope $scope, int $limit): array
    {
        return $this->songs('s.heard_at', $scope, 's.heard_at > 0', 's.heard_at DESC, s.id', $limit);
    }

    /** @return list<array<string, mixed>> */
    public function topAlbums(Scope $scope, int $limit): array
    {
        return $this->albums('SUM(s.plays)', $scope, $limit);
    }

    /** @return list<array<string, mixed>> */
    public function lastAlbums(Scope $scope, int $limit): array
    {
        return $this->albums('MAX(s.heard_at)', $scope, $limit);
    }

    /** @return list<array<string, mixed>> */
    public function topArtists(int $limit): array
    {
        return $this->artists('plays', $limit);
    }

    /** @return list<array<string, mixed>> artists of the songs of a scope, by the plays of those songs */
    public function topArtistsOf(Scope $scope, int $limit): array
    {
        return $this->artistsOf('SUM(s.plays)', $scope, $limit);
    }

    /** @return list<array<string, mixed>> */
    private function artistsOf(string $value, Scope $scope, int $limit): array
    {
        return $this->db->rows(
            "SELECT a.name AS artist, a.path AS artist_path, $value AS value FROM songs s
             JOIN artists a ON a.id = s.artist_id WHERE {$scope->condition} AND a.is_various = 0
             GROUP BY a.id HAVING value > 0 ORDER BY value DESC, a.sort LIMIT ?",
            [...$scope->values, $limit]
        );
    }

    /** @return list<array<string, mixed>> */
    public function lastArtists(int $limit, ?Scope $scope = null): array
    {
        return $scope === null ? $this->artists('heard_at', $limit) : $this->artistsOf('MAX(s.heard_at)', $scope, $limit);
    }

    /**
     * @param Scope|null $scope null: the whole library
     * @param list<int> $except IDs of the terms that are left out: the ones that all the songs of the scope have
     * @return list<array<string, mixed>> by the plays of the songs of the scope
     */
    public function topTerms(string $kind, int $limit, ?Scope $scope = null, array $except = []): array
    {
        return $scope === null ? $this->terms('plays', $kind, $limit) : $this->termsOf('SUM(s.plays)', $kind, $limit, $scope, $except);
    }

    /** @param list<int> $except as in topTerms() @return list<array<string, mixed>> */
    private function termsOf(string $value, string $kind, int $limit, Scope $scope, array $except): array
    {
        return $this->db->rows(
            "SELECT t.kind, t.name, t.path, $value AS value FROM songs s
             JOIN song_terms l ON l.song_id = s.id JOIN terms t ON t.id = l.term_id
             WHERE {$scope->condition} AND t.kind = ? AND t.id NOT IN (SELECT value FROM json_each(?))
             GROUP BY t.id HAVING value > 0 ORDER BY value DESC, t.name LIMIT ?",
            [...$scope->values, $kind, json_encode($except), $limit]
        );
    }

    /** @param list<int> $except as in topTerms() @return list<array<string, mixed>> */
    public function lastTerms(string $kind, int $limit, ?Scope $scope = null, array $except = []): array
    {
        return $scope === null ? $this->terms('heard_at', $kind, $limit) : $this->termsOf('MAX(s.heard_at)', $kind, $limit, $scope, $except);
    }

    /**
     * The song that was played last. The history can know less than Music, or more.
     *
     * @return array<string, mixed>|null
     */
    public function lastPlayed(Scope $scope): ?array
    {
        $songs = [...$this->recentlyPlayed(1, $scope), ...$this->lastSongs($scope, 1)];
        usort($songs, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);
        return $songs[0] ?? null;
    }

    /** @return list<array<string, mixed>> the last plays of songs in the library */
    public function recentlyPlayed(int $limit, ?Scope $scope = null): array
    {
        $plays = $this->db->rows(
            'SELECT h.song_id, p.played_at ' . self::HEARD . self::among($scope)
            . ' AND h.song_id IS NOT NULL ORDER BY p.played_at DESC, p.id DESC LIMIT ?',
            [...$scope->values ?? [], $limit]
        );
        return $this->withSongs($plays, 'played_at');
    }

    /** @return list<array<string, mixed>> */
    public function recentlyAdded(int $limit, ?Scope $scope = null): array
    {
        return $this->catalog->albums(
            $scope === null ? Scope::allAlbums() : Scope::albumsWith($scope),
            Order::by('added', Order::COLUMNS['albums']),
            $limit
        );
    }

    /** @return array{total: int, first: ?int, last: ?int} */
    public function history(): array
    {
        return $this->db->rows(
            'SELECT COUNT(*) AS total, MIN(played_at) AS first, MAX(played_at) AS last FROM plays WHERE duplicate = 0'
        )[0];
    }

    /** @return list<array<string, mixed>> plays, newest first, each one with its song when it is in the library */
    public function plays(int $limit, int $offset): array
    {
        $plays = $this->db->rows(
            'SELECT h.song_id, p.played_at, h.artist, h.title, h.album ' . self::HEARD
            . ' ORDER BY p.played_at DESC, p.id DESC LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
        $songs = $this->catalog->songsById(array_filter(array_column($plays, 'song_id')));
        return array_map(static fn (array $p): array => $p + ['song' => $songs[$p['song_id'] ?? 0] ?? null], $plays);
    }

    /**
     * Most played of one of PERIODS, as in chart().
     *
     * @return array<string, mixed>|null null when nothing was played
     */
    public function period(string $period, int $limit, ?Scope $scope = null): ?array
    {
        $end = $this->history()['last'];
        $days = self::PERIODS[$period];
        return $end === null ? null : $this->chart($days === null ? null : $end - $days * self::DAY, $limit, scope: $scope);
    }

    /**
     * Most played songs of each one of PERIODS.
     *
     * @return array<string, list<array<string, mixed>>> nothing when nothing was played
     */
    public function songsByPeriod(int $limit, ?Scope $scope = null): array
    {
        $end = $this->history()['last'];
        return $end === null ? [] : array_map(fn (?int $days): array => $days === null
            ? $this->topSongs($scope ?? Scope::all(), $limit)
            : $this->songsBetween($end - $days * self::DAY, PHP_INT_MAX, $limit, $scope), self::PERIODS);
    }

    /**
     * Most played songs, albums, artists and genres between two dates, without the second one.
     *
     * @return array<string, mixed> with their total of plays
     */
    public function chart(?int $start, int $limit, int $end = PHP_INT_MAX, ?Scope $scope = null): array
    {
        if ($start === null) {
            $songs = $scope ?? Scope::all();
            return [
                'total' => (int) $this->db->value("SELECT SUM(s.plays) FROM songs s WHERE {$songs->condition}", $songs->values),
                'songs' => $this->topSongs($songs, $limit),
                'albums' => $this->topAlbums($songs, $limit),
                'artists' => $scope === null ? $this->topArtists($limit) : $this->topArtistsOf($scope, $limit),
                'genres' => $this->topTerms('genre', $limit, $scope),
            ];
        }
        $values = [...$scope->values ?? [], $start, $end];
        $top = fn (string $sql): array => $this->db->rows(self::counts($scope) . " $sql LIMIT ?", [...$values, $limit]);
        return [
            'total' => (int) $this->db->value(self::counts($scope) . ' SELECT SUM(total) FROM c', $values),
            'songs' => $this->songsBetween($start, $end, $limit, $scope),
            'albums' => $this->withAlbums($top(
                'SELECT s.album_id, SUM(c.total) AS total FROM c JOIN songs s ON s.id = c.song_id
                 GROUP BY s.album_id ORDER BY total DESC, s.album_id'
            ), 'total'),
            'artists' => $top(
                'SELECT a.name AS artist, a.path AS artist_path, SUM(c.total) AS value FROM c
                 JOIN songs s ON s.id = c.song_id JOIN artists a ON a.id = s.artist_id
                 WHERE a.is_various = 0 GROUP BY a.id ORDER BY value DESC, a.sort'
            ),
            'genres' => $top(
                "SELECT t.kind, t.name, t.path, SUM(c.total) AS value FROM c
                 JOIN song_terms l ON l.song_id = c.song_id JOIN terms t ON t.id = l.term_id
                 WHERE t.kind = 'genre' GROUP BY t.id ORDER BY value DESC, t.sort"
            ),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function songsBetween(int $start, int $end, int $limit, ?Scope $scope): array
    {
        return $this->withSongs($this->db->rows(
            self::counts($scope) . ' SELECT c.song_id, c.total FROM c JOIN songs s ON s.id = c.song_id ORDER BY c.total DESC, s.sort, s.id LIMIT ?',
            [...$scope->values ?? [], $start, $end, $limit]
        ), 'total');
    }

    /** Plays of each song between two dates, as the table c. */
    private static function counts(?Scope $scope): string
    {
        return 'WITH c AS (SELECT h.song_id, COUNT(*) AS total ' . self::HEARD . self::among($scope)
            . ' AND p.played_at >= ? AND p.played_at < ? AND h.song_id IS NOT NULL GROUP BY h.song_id)';
    }

    /** @return list<array<string, mixed>> songs played on this day of other years, the most recent year first */
    public function onThisDay(int $limit, ?Scope $scope = null): array
    {
        $today = $this->now->setTime(0, 0);
        $first = $this->history()['first'];
        $found = [];
        for ($ago = 1; $first !== null && count($found) < $limit; $ago++) {
            $day = $today->modify("-$ago years");
            if ($day->getTimestamp() + self::DAY < $first) {
                break;
            }
            if ($day->format('d') !== $today->format('d')) {
                continue; // 29 February
            }
            $plays = $this->db->rows(
                'SELECT h.song_id, MAX(p.played_at) AS last ' . self::HEARD
                . self::among($scope) . ' AND p.played_at >= ? AND p.played_at < ? AND h.song_id IS NOT NULL
                 GROUP BY h.song_id ORDER BY last DESC',
                [...$scope->values ?? [], $day->getTimestamp(), $day->modify('+1 day')->getTimestamp()]
            );
            foreach ($plays as $play) {
                $found[$play['song_id']] ??= ['song_id' => $play['song_id'], 'year' => (int) $day->format('Y')];
            }
        }
        return $this->withSongs(array_slice($found, 0, $limit), 'year');
    }

    /** @return list<array<string, mixed>> albums that were played, but not in the last two years */
    public function rediscover(int $limit, ?Scope $scope = null): array
    {
        $albums = $scope === null ? Scope::allAlbums() : Scope::albumsWith($scope);
        return $this->db->rows(
            CatalogStore::ALBUM . " WHERE {$albums->condition} AND b.path IS NOT NULL AND b.plays > 0 AND b.heard_at < ?
                 AND b.cover_song_id IS NOT NULL ORDER BY b.plays DESC, b.title LIMIT ?",
            [...$albums->values, $this->now->modify('-2 years')->getTimestamp(), $limit]
        );
    }

    /** @return array{year: int, months: array<string, int>} plays of each month of a year: by default, this one */
    public function listeningYear(?Scope $scope = null, ?int $year = null): array
    {
        $year ??= (int) $this->now->format('Y');
        $months = array_map(fn (int $m): DateTimeImmutable => $this->now->setDate($year, $m, 1)->setTime(0, 0), range(1, 13));
        $starts = array_map(static fn (DateTimeImmutable $m): int => $m->getTimestamp(), $months);
        $sums = [];
        for ($month = 0; $month < 12; $month++) {
            $end = $starts[$month + 1];
            $sums[] = "COALESCE(SUM(p.played_at >= $starts[$month] AND p.played_at < $end), 0)";
        }
        // Without a scope, the plays of songs that are not in the library count too.
        $totals = $this->db->rows(
            'SELECT ' . implode(', ', $sums) . ' ' . self::HEARD . self::among($scope) . ' AND p.played_at >= ? AND p.played_at < ?',
            [...$scope->values ?? [], $starts[0], $starts[12]]
        )[0];
        return ['year' => $year, 'months' => array_combine(
            array_map(static fn (DateTimeImmutable $m): string => $m->format('Y-m'), array_slice($months, 0, 12)),
            array_map(intval(...), array_values($totals))
        )];
    }

    /** @return array<string, mixed>|null one album with a cover, the same one all day */
    public function randomAlbum(?Scope $scope = null): ?array
    {
        $ids = array_column($this->db->rows(
            'SELECT id FROM albums WHERE path IS NOT NULL AND cover_song_id IS NOT NULL'
            . ($scope === null ? '' : " AND id IN (SELECT s.album_id FROM songs s WHERE {$scope->condition})") . ' ORDER BY key',
            $scope->values ?? []
        ), 'id');
        $id = $ids[crc32($this->now->format('Y-m-d')) % max(1, count($ids))] ?? null;
        return $id === null ? null : $this->catalog->albumsById([$id])[$id];
    }

    /**
     * Loved in Music (newest in the library first), then loved only in Last.fm, then those that are
     * not in the library.
     *
     * @return list<array<string, mixed>> song (or null), artist, title, apple and lastfm
     */
    public function loved(?Order $order = null, int $limit = -1, int $offset = 0): array
    {
        // Without an order, those of Music go first, and the newest of each source.
        $by = $order === null ? 'song_id IS NULL, apple DESC, at DESC, id' : $order->sql([
            'title' => 'by_title %1$s, by_artist, id',
            'artist' => 'by_artist %1$s, by_title, id',
            'album' => 'by_album IS NULL, by_album %1$s, by_title, id',
            'year' => 'by_year IS NULL, by_year %1$s, by_title, id',
            'time' => 'by_time IS NULL, by_time %1$s, by_title, id',
            'plays' => 'by_plays IS NULL, by_plays %1$s, by_title, id',
            'heard' => 'COALESCE(by_heard, 0) = 0, by_heard %1$s, by_title, id',
            'source' => '(1 - apple) * 2 + lastfm %1$s, at DESC, id',
        ][$order->column]);
        $rows = $this->db->rows(
            "SELECT * FROM (SELECT s.id AS song_id, a.name AS artist, s.title,
                 s.sort AS by_title, a.sort AS by_artist, b.sort AS by_album, s.year AS by_year, s.length AS by_time, s.plays AS by_plays, s.heard_at AS by_heard, 1 AS apple,
                 EXISTS (SELECT 1 FROM lastfm_loved l WHERE l.song_id = s.id) AS lastfm,
                 s.added_at AS at, s.id AS id
             FROM songs s JOIN artists a ON a.id = s.artist_id JOIN albums b ON b.id = s.album_id
             WHERE s.loved = 1 AND s.path IS NOT NULL
             UNION ALL
             SELECT l.song_id, l.artist, l.title,
                 COALESCE(s.sort, LOWER(l.title)), COALESCE(a.sort, LOWER(l.artist)), b.sort, s.year, s.length, s.plays, s.heard_at, 0, 1, MAX(COALESCE(l.loved_at, 0)), l.id
             FROM lastfm_loved l LEFT JOIN songs s ON s.id = l.song_id LEFT JOIN albums b ON b.id = s.album_id
             LEFT JOIN artists a ON a.id = s.artist_id
             WHERE COALESCE(s.loved, 0) = 0 GROUP BY COALESCE(l.song_id, -l.id))
             ORDER BY $by LIMIT ? OFFSET ?",
            [$limit, $offset]
        );
        $songs = $this->catalog->songsById(array_filter(array_column($rows, 'song_id')));
        return array_map(static fn (array $r): array => $r + ['song' => $songs[$r['song_id'] ?? 0] ?? null], $rows);
    }

    /** @return list<array<string, mixed>> loved songs of a scope, the newest in the library first. The value is their plays */
    public function lovedSongs(Scope $scope, int $limit): array
    {
        return $this->songs(
            's.plays',
            $scope,
            '(s.loved = 1 OR EXISTS (SELECT 1 FROM lastfm_loved l WHERE l.song_id = s.id))',
            's.added_at DESC, s.id',
            $limit
        );
    }

    /** @return array{songs: int, lastfm: int} */
    public function lovedTotals(): array
    {
        return $this->db->rows(
            'SELECT (SELECT COUNT(*) FROM songs WHERE loved = 1 AND path IS NOT NULL)
                 + (SELECT COUNT(DISTINCT COALESCE(l.song_id, -l.id)) FROM lastfm_loved l
                    LEFT JOIN songs s ON s.id = l.song_id WHERE COALESCE(s.loved, 0) = 0) AS songs,
                 (SELECT COUNT(*) FROM lastfm_loved) AS lastfm'
        )[0];
    }

    /** @return list<array<string, mixed>> */
    public function lovedAlbums(int $limit = -1): array
    {
        return $this->db->rows(
            CatalogStore::ALBUM . ' WHERE b.loved = 1 AND b.path IS NOT NULL ORDER BY b.added_at DESC, b.id LIMIT ?',
            [$limit]
        );
    }

    /** @return array<string, int> songs added by year (%Y) or month (%Y-%m) */
    public function added(string $format): array
    {
        return $this->db->pairs(
            "SELECT strftime(?, added_at, 'unixepoch') AS date, COUNT(*) FROM songs
             WHERE path IS NOT NULL AND added_at IS NOT NULL GROUP BY date ORDER BY date",
            [$format]
        );
    }

    /** Condition for the plays of the songs of a scope, after HEARD. */
    private static function among(?Scope $scope): string
    {
        return $scope === null ? '' : " AND h.song_id IN (SELECT s.id FROM songs s WHERE {$scope->condition})";
    }

    /** @return list<array<string, mixed>> */
    private function songs(string $value, Scope $scope, string $condition, string $order, int $limit): array
    {
        return $this->db->rows(
            str_replace(' FROM songs s', ", $value AS value FROM songs s", CatalogStore::SONG)
            . " WHERE {$scope->condition} AND $condition ORDER BY $order LIMIT ?",
            [...$scope->values, $limit]
        );
    }

    /** @return list<array<string, mixed>> */
    private function albums(string $value, Scope $scope, int $limit): array
    {
        return $this->withAlbums($this->db->rows(
            "SELECT s.album_id, $value AS value FROM songs s JOIN albums b ON b.id = s.album_id
             WHERE {$scope->condition} GROUP BY s.album_id HAVING value > 0 ORDER BY value DESC, b.key LIMIT ?",
            [...$scope->values, $limit]
        ), 'value');
    }

    /** @return list<array<string, mixed>> */
    private function artists(string $value, int $limit): array
    {
        return $this->db->rows(
            "SELECT name AS artist, path AS artist_path, $value AS value FROM artists
             WHERE path IS NOT NULL AND is_various = 0 AND $value > 0 ORDER BY $value DESC, name LIMIT ?",
            [$limit]
        );
    }

    /** @return list<array<string, mixed>> */
    private function terms(string $value, string $kind, int $limit): array
    {
        return $this->db->rows(
            "SELECT kind, name, path, $value AS value FROM terms
             WHERE kind = ? AND $value > 0 ORDER BY $value DESC, name LIMIT ?",
            [$kind, $limit]
        );
    }

    /**
     * @param array<array<string, mixed>> $rows with song_id
     * @return list<array<string, mixed>> the songs, with the column $value of each row
     */
    private function withSongs(array $rows, string $value): array
    {
        return self::join($this->catalog->songsById(array_column($rows, 'song_id')), $rows, 'song_id', $value);
    }

    /**
     * @param array<array<string, mixed>> $rows with album_id
     * @return list<array<string, mixed>> the albums, with the column $value of each row
     */
    private function withAlbums(array $rows, string $value): array
    {
        return self::join($this->catalog->albumsById(array_column($rows, 'album_id')), $rows, 'album_id', $value);
    }

    /** @return list<array<string, mixed>> */
    private static function join(array $items, array $rows, string $id, string $value): array
    {
        $joined = [];
        foreach ($rows as $row) {
            if (isset($items[$row[$id]])) {
                $joined[] = ['value' => $row[$value]] + $items[$row[$id]];
            }
        }
        return $joined;
    }
}
