<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use DateTimeImmutable;
use DateTimeZone;
use MusicLibrary\Sync\Terms;
use MusicLibrary\Sync\Text;

/**
 * The listening history by year, in the time zone of the website.
 *
 * Artists are known by their key, so that the plays of the ones that are not in the library count too.
 */
final class YearStore
{
    /** @var array<int, array{int, int}>|null first second of each year, and of the next one */
    private ?array $years = null;

    /** Columns of the songs in the tables of heard(), besides their plays. */
    private const SONG = 'id, uid, persistent_id, title, title_key, path, sort, loved, year, length, track, disc, added_at, artist_id, album_id';

    /** @var array<int, Scope> of heard() */
    private array $heard = [];

    /** What the table year_plays has now: name() of a scope. */
    private ?string $prepared = null;

    /** @var array<string, array<int, array<int|string, int>>> */
    private array $counts = [];

    /** @var array<int|string, array{artist: string, artist_path: ?string}> */
    private array $artists = [];

    public function __construct(private readonly Db $db, private readonly DateTimeZone $zone)
    {
    }

    /** @return array<int, array{int, int}> from the first play to the last one, also the years without any */
    public function years(): array
    {
        if ($this->years === null) {
            $this->years = [];
            $span = $this->db->rows('SELECT MIN(played_at) AS first, MAX(played_at) AS last FROM plays WHERE duplicate = 0')[0];
            if ($span['first'] !== null) {
                $year = fn (int $time): int => (int) (new DateTimeImmutable("@$time"))->setTimezone($this->zone)->format('Y');
                $start = fn (int $year): int => (new DateTimeImmutable("$year-01-01", $this->zone))->getTimestamp();
                foreach (range($year($span['first']), $year($span['last'])) as $n) {
                    $this->years[$n] = [$start($n), $start($n + 1)];
                }
            }
        }
        return $this->years;
    }

    /** The songs that were played in a year, where plays and heard_at only count that year. Null: there is no such year. */
    public function heard(int $year): ?Scope
    {
        $span = $this->years()[$year] ?? null;
        if ($span === null || isset($this->heard[$year])) {
            return $this->heard[$year] ?? null;
        }
        $table = "temp.heard_$year";
        $this->db->run("DROP TABLE IF EXISTS $table");
        $this->db->run("CREATE TEMP TABLE heard_$year AS SELECT " . self::SONG . ", y.plays, y.heard_at FROM songs JOIN (
            SELECT h.song_id, COUNT(*) AS plays, MAX(p.played_at) AS heard_at FROM plays p CROSS JOIN heard h ON h.id = p.heard_id
            WHERE p.duplicate = 0 AND p.played_at >= $span[0] AND p.played_at < $span[1] AND h.song_id IS NOT NULL GROUP BY h.song_id
            ) y ON y.song_id = songs.id WHERE path IS NOT NULL");
        $this->db->run("CREATE UNIQUE INDEX temp.heard_{$year}_id ON heard_$year (id)");
        return $this->heard[$year] = Scope::heardIn($table, $span);
    }

    /** @return array<int, int> songs of a scope that were played in each year */
    public function songs(?Scope $scope = null): array
    {
        return array_map(static fn (array $year): int => $year[0], $this->counted(
            'songs',
            'SELECT c.year, 0 AS item, COUNT(DISTINCT c.song_id) AS plays',
            'JOIN songs s ON s.id = c.song_id AND s.path IS NOT NULL',
            $scope
        ));
    }

    /** @return array<int, int> plays of each year that has some, the first one first */
    public function totals(?Scope $scope = null): array
    {
        return array_map(static fn (array $year): int => $year[0], $this->counted(
            'totals',
            'SELECT c.year, 0 AS item, SUM(c.plays) AS plays',
            '',
            $scope
        ));
    }

    /**
     * Plays of each artist by year, the most played one first. "Various artists" is not one.
     *
     * @return array<int, array<int|string, int>>
     */
    public function artists(?Scope $scope = null): array
    {
        $name = 'artists' . self::name($scope);
        if (isset($this->counts[$name])) {
            return $this->counts[$name];
        }
        $counts = $this->counted(
            'artists',
            'SELECT c.year, a.key AS item, SUM(c.plays) AS plays, a.name AS artist, a.path AS artist_path',
            'JOIN songs s ON s.id = c.song_id JOIN artists a ON a.id = s.artist_id AND a.is_various = 0',
            $scope
        );
        if ($scope !== null) {
            return $counts;
        }
        // The plays of songs that are not in the library only have the name of the artist.
        $aliases = new Terms(['artist' => $this->db->pairs("SELECT variant_key, canonical FROM aliases WHERE kind = 'artist'")]);
        $known = array_column($this->db->rows('SELECT key, name AS artist, path AS artist_path FROM artists WHERE is_various = 0'), null, 'key');
        $keys = [];
        foreach ($this->rows('SELECT c.year, c.artist, SUM(c.plays) AS plays', 'c.song_id IS NULL', 'c.artist') as $row) {
            $key = $keys[$row['artist']] ??= Text::artistKey($aliases->name('artist', $row['artist']));
            $this->artists[$key] ??= $known[$key] ?? ['artist' => $row['artist'], 'artist_path' => null];
            $counts[$row['year']][$key] = ($counts[$row['year']][$key] ?? 0) + $row['plays'];
        }
        foreach ($counts as &$year) {
            arsort($year);
        }
        ksort($counts);
        return $this->counts[$name] = $counts;
    }

    /** @return array{artist: string, artist_path: ?string} of an artist of artists() */
    public function artist(int|string $key): array
    {
        return $this->artists[$key];
    }

    /**
     * Plays of each genre by year, the most played one first. A play counts for every genre of its song.
     *
     * @return array<int, array<int, int>> by ID of the genre
     */
    public function genres(?Scope $scope = null): array
    {
        return $this->counted(
            'genres',
            'SELECT c.year, t.id AS item, SUM(c.plays) AS plays',
            "JOIN song_terms l ON l.song_id = c.song_id JOIN terms t ON t.id = l.term_id AND t.kind = 'genre'",
            $scope
        );
    }

    /** @return array<int, array<int, int>> plays of each album by year, the most played one first, by ID */
    public function albums(?Scope $scope = null): array
    {
        return $this->counted(
            'albums',
            'SELECT c.year, s.album_id AS item, SUM(c.plays) AS plays',
            'JOIN songs s ON s.id = c.song_id AND s.path IS NOT NULL',
            $scope
        );
    }

    /** @return array<int, int> plays by year of the songs that are in the library: the ones whose genre is known */
    public function known(?Scope $scope = null): array
    {
        return array_map(static fn (array $year): int => $year[0], $this->counted(
            'known',
            'SELECT c.year, 0 AS item, SUM(c.plays) AS plays',
            'JOIN songs s ON s.id = c.song_id AND s.path IS NOT NULL',
            $scope
        ));
    }

    /**
     * The values with the largest part of the years, so that a year with few plays counts as much as the others.
     *
     * @param array<int, array<int|string, int>> $counts from artists() or genres()
     * @param array<int, int> $totals plays of each year
     * @return list<int|string>
     */
    public static function largest(array $counts, array $totals, int $limit): array
    {
        $parts = [];
        foreach ($counts as $year => $values) {
            foreach ($values as $id => $plays) {
                $parts[$id] = ($parts[$id] ?? 0) + $plays / max(1, $totals[$year] ?? 1);
            }
        }
        arsort($parts);
        return array_slice(array_keys($parts), 0, $limit);
    }

    /**
     * Artists of a year that had not been played before it.
     *
     * @return array<int|string, int> their plays that year. Nothing in the first one, when all of them are new
     */
    public function firstHeard(int $year): array
    {
        $new = $year === array_key_first($this->years()) ? [] : $this->artists()[$year] ?? [];
        foreach ($this->artists() as $other => $artists) {
            if ($other < $year) {
                $new = array_diff_key($new, $artists);
            }
        }
        return $new;
    }

    /** @return array<int, array<int|string, int>> by year and ID, the largest first */
    private function counted(string $what, string $select, string $join, ?Scope $scope): array
    {
        $name = $what . self::name($scope);
        if (!isset($this->counts[$name])) {
            $this->counts[$name] = [];
            foreach ($this->rows($select, 'TRUE', 'item', $join, $scope) as $row) {
                $this->counts[$name][$row['year']][$row['item']] = $row['plays'];
                if ($what === 'artists') {
                    $this->artists[$row['item']] ??= ['artist' => $row['artist'], 'artist_path' => $row['artist_path']];
                }
            }
        }
        return $this->counts[$name];
    }

    /** @return list<array<string, mixed>> from the table year_plays, called c */
    private function rows(string $select, string $condition, string $group, string $join = '', ?Scope $scope = null): array
    {
        if ($this->years() === []) {
            return [];
        }
        $this->prepare($scope);
        return $this->db->rows(
            "$select FROM year_plays c $join WHERE $condition GROUP BY c.year, $group ORDER BY c.year, plays DESC, $group"
        );
    }

    /** Adds up the plays of a scope by year in a table of this connection. Counting them once makes every list fast. */
    private function prepare(?Scope $scope): void
    {
        $name = self::name($scope);
        if ($this->prepared === $name) {
            return;
        }
        $years = implode(', ', array_map(
            static fn (int $year, array $span): string => "($year, $span[0], $span[1])",
            array_keys($this->years()),
            $this->years()
        ));
        // The order of the tables is fixed: a part of the library starts from its songs, and all of it from the dates.
        $from = $scope === null
            ? 'y CROSS JOIN plays p ON p.played_at >= y.start AND p.played_at < y.stop CROSS JOIN heard h ON h.id = p.heard_id
               WHERE p.duplicate = 0'
            : "heard h CROSS JOIN plays p ON p.heard_id = h.id CROSS JOIN y ON p.played_at >= y.start AND p.played_at < y.stop
               WHERE p.duplicate = 0 AND h.song_id IN (SELECT s.id FROM songs s WHERE {$scope->condition}){$scope->during()}";
        $this->db->run('DROP TABLE IF EXISTS temp.year_plays');
        $this->db->run('CREATE TEMP TABLE year_plays (year INTEGER, song_id INTEGER, artist TEXT, plays INTEGER)');
        $this->db->run(
            "WITH y (year, start, stop) AS (VALUES $years)
             INSERT INTO temp.year_plays
             SELECT y.year, h.song_id, CASE WHEN h.song_id IS NULL THEN h.artist END AS artist, COUNT(*)
             FROM $from GROUP BY h.song_id, 3, y.year",
            $scope->values ?? []
        );
        $this->prepared = $name;
    }

    private static function name(?Scope $scope): string
    {
        return $scope === null ? '' : ' ' . $scope->condition . json_encode($scope->values);
    }
}
