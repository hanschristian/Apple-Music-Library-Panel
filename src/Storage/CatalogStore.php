<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\Genres;
use MusicLibrary\Sync\LibraryBuilder;
use MusicLibrary\Sync\Text;

/**
 * What the pages read: songs, albums, artists, terms, dates, playlists and stations.
 *
 * Every song row has the columns of SONG and every album row those of ALBUM, so that the same
 * templates show them anywhere.
 */
final class CatalogStore
{
    public const SONG = 'SELECT s.id, s.uid, s.title, s.path, s.loved, s.year, s.length, s.plays, s.heard_at,
             a.name AS artist, a.path AS artist_path, a.is_various,
             b.id AS album_id, b.title AS album, b.path AS album_path
         FROM songs s JOIN artists a ON a.id = s.artist_id JOIN albums b ON b.id = s.album_id';

    public const ALBUM = 'SELECT b.id, b.title, b.path, b.year, b.added_at, b.songs, b.length, b.plays, b.heard_at,
             a.id AS artist_id, a.name AS artist, a.path AS artist_path, a.is_various
         FROM albums b JOIN artists a ON a.id = b.artist_id';

    /** A station, with the seconds that it has played. */
    private const STATION = 'SELECT s.*, COALESCE((SELECT SUM(t.seconds) FROM station_time t WHERE t.station = s.uid), 0) AS listened
        FROM stations s';

    /** Columns of the orders of the stations, besides their name. */
    private const STATION_ORDERS = ['plays' => 'play_count', 'listened' => 'listened', 'heard' => 'last_played_at'];

    /** Orders of each list, by the columns of Order::COLUMNS. */
    private const ALBUM_ORDERS = [
        'added' => 'b.added_at %1$s, b.id',
        'year' => 'b.year IS NULL, b.year %1$s, b.added_at %1$s, b.id',
        'name' => 'b.sort %1$s, a.sort %1$s',
        'artist' => 'a.sort %1$s, COALESCE(b.year, 0) %1$s, b.sort %1$s',
        'plays' => 'b.plays %1$s, b.added_at %1$s, b.id',
    ];

    private const SONG_ORDERS = [
        'title' => 's.sort %1$s, a.sort, b.year, s.id',
        'artist' => 'a.sort %1$s, b.year, b.sort, COALESCE(s.disc, 1), COALESCE(s.track, 999), s.sort, s.id',
        'album' => 'b.sort %1$s, b.id, COALESCE(s.disc, 1), COALESCE(s.track, 999), s.sort, s.id',
        'year' => 's.year IS NULL, s.year %1$s, s.sort, s.id',
        'time' => 'COALESCE(s.length, 0) %1$s, s.sort, s.id',
        'plays' => 's.plays %1$s, s.sort, s.id',
        // Songs that have not been played go last in both directions.
        'heard' => 'COALESCE(s.heard_at, 0) = 0, s.heard_at %1$s, s.sort, s.id',
        'position' => 'i.position %1$s',
    ];

    private const ARTIST_ORDERS = [
        'name' => 'a.sort %1$s, a.id',
        'albums' => 'a.albums %1$s, a.sort, a.id',
        'songs' => 'a.songs %1$s, a.sort, a.id',
        'plays' => 'a.plays %1$s, a.sort, a.id',
    ];

    /** @var array<int, array{songs: int, length: float}>|null */
    private ?array $years = null;

    public function __construct(private readonly Db $db)
    {
    }

    /** @return array{songs: int, albums: int, artists: int, genres: int, plays: int, length: float} */
    public function totals(): array
    {
        return $this->db->rows(
            "SELECT COUNT(*) AS songs, COALESCE(SUM(length), 0) AS length,
                 (SELECT COUNT(*) FROM albums WHERE path IS NOT NULL) AS albums,
                 (SELECT COUNT(*) FROM artists WHERE path IS NOT NULL AND is_various = 0) AS artists,
                 (SELECT COUNT(*) FROM terms WHERE kind = 'genre') AS genres,
                 (SELECT COUNT(*) FROM plays WHERE duplicate = 0) AS plays
             FROM songs WHERE path IS NOT NULL"
        )[0];
    }

    // Songs

    /** @return list<array<string, mixed>> */
    public function songs(Scope $scope, Order $order, int $limit, int $offset = 0): array
    {
        return $this->db->rows(
            $scope->read(self::SONG) . " WHERE {$scope->condition} ORDER BY " . $order->sql(self::SONG_ORDERS[$order->column])
            . ' LIMIT ? OFFSET ?',
            [...$scope->values, $limit, $offset]
        );
    }

    /** @return array{songs: int, length: float} */
    public function count(Scope $scope): array
    {
        return $this->db->rows(
            $scope->read("SELECT COUNT(*) AS songs, COALESCE(SUM(s.length), 0) AS length FROM songs s WHERE {$scope->condition}"),
            $scope->values
        )[0];
    }

    /** @return array{songs: int, albums: int, artists: int, length: float, plays: int, loved: int} */
    public function summary(Scope $scope): array
    {
        return $this->db->rows(
            $scope->read("SELECT COUNT(*) AS songs, COUNT(DISTINCT s.album_id) AS albums, COUNT(DISTINCT s.artist_id) AS artists,
                 COALESCE(SUM(s.length), 0) AS length, COALESCE(SUM(s.plays), 0) AS plays,
                 COALESCE(SUM(s.loved), 0) AS loved
             FROM songs s WHERE {$scope->condition}"),
            $scope->values
        )[0];
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> by ID, in the same order
     */
    public function songsById(array $ids): array
    {
        return $this->byId(self::SONG . ' WHERE s.path IS NOT NULL AND s.id', $ids);
    }

    /** @return array<string, mixed>|null the song with that persistent ID in Music */
    public function songOnMac(string $persistentId): ?array
    {
        return $this->row(self::SONG . ' WHERE s.persistent_id = ? AND s.path IS NOT NULL', [$persistentId]);
    }

    /** @return array<string, mixed>|null */
    public function songWithId(string $uid): ?array
    {
        return $this->row(self::SONG . ' WHERE s.uid = ? AND s.path IS NOT NULL', [$uid]);
    }

    /** @return array<string, mixed>|null everything about one song */
    public function song(string $path): ?array
    {
        $song = $this->row(
            'SELECT s.*, a.name AS artist, a.path AS artist_path, a.is_various, b.title AS album,
                 b.path AS album_path, o.id AS album_artist_id, o.name AS album_artist, o.path AS album_artist_path,
                 o.is_various AS by_various
             FROM songs s JOIN artists a ON a.id = s.artist_id JOIN albums b ON b.id = s.album_id
             JOIN artists o ON o.id = b.artist_id WHERE s.path = ?',
            [$path]
        );
        if (!$song) {
            return null;
        }
        $song['terms'] = $this->songTerms($song['id']);
        $song['links'] = $this->links('song_links', 'song_id', $song['id'])
            + array_intersect_key($this->links('album_links', 'album_id', $song['album_id']), ['spotify' => 0]);
        $song['playlists'] = $this->db->rows(
            'SELECT DISTINCT p.name, p.path FROM playlist_items i JOIN playlists p ON p.id = i.playlist_id
             WHERE i.song_id = ? AND p.path IS NOT NULL ORDER BY p.sort',
            [$song['id']]
        );
        $song['versions'] = $this->db->rows(
            self::SONG . ' WHERE s.title_key = ? AND s.id <> ? AND s.path IS NOT NULL ORDER BY s.added_at, s.id',
            [$song['title_key'], $song['id']]
        );
        return $song;
    }

    /** @return array<string, string> address on YouTube Music of a song, or of each song of an album in their order, by ID (uid) */
    public function youtube(int $id, bool $isAlbum = false): array
    {
        return $this->db->pairs(
            "SELECT s.uid, l.url FROM songs s JOIN song_links l ON l.song_id = s.id AND l.service = 'youtube'
             WHERE s." . ($isAlbum ? 'album_id' : 'id') . ' = ? AND s.path IS NOT NULL AND l.url IS NOT NULL
             ORDER BY COALESCE(s.disc, 1), COALESCE(s.track, 999), s.sort',
            [$id]
        );
    }

    /** @return array<string, list<array<string, mixed>>> terms by kind */
    public function songTerms(int $song): array
    {
        $terms = ['genre' => [], 'grouping' => [], 'language' => [], 'country' => []];
        $rows = $this->db->rows(
            'SELECT t.kind, t.name, t.path FROM song_terms l JOIN terms t ON t.id = l.term_id
             WHERE l.song_id = ? ORDER BY l.position',
            [$song]
        );
        foreach ($rows as $row) {
            $terms[$row['kind']][] = $row;
        }
        return $terms;
    }

    // Albums

    /** @param Scope $scope of albums @return list<array<string, mixed>> */
    public function albums(Scope $scope, Order $order, int $limit, int $offset = 0): array
    {
        return $this->db->rows(
            self::ALBUM . " WHERE {$scope->condition} ORDER BY " . $order->sql(self::ALBUM_ORDERS[$order->column]) . ' LIMIT ? OFFSET ?',
            [...$scope->values, $limit, $offset]
        );
    }

    /** @param Scope $scope of albums */
    public function countAlbums(Scope $scope): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM albums b WHERE {$scope->condition}", $scope->values);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> by ID, in the same order
     */
    public function albumsById(array $ids): array
    {
        return $this->byId(self::ALBUM . ' WHERE b.path IS NOT NULL AND b.id', $ids);
    }

    /** @return array<string, mixed>|null everything about one album */
    public function album(string $path): ?array
    {
        $album = $this->row(
            'SELECT b.*, a.name AS artist, a.path AS artist_path, a.is_various, c.name AS country, c.path AS country_path
             FROM albums b JOIN artists a ON a.id = b.artist_id LEFT JOIN terms c ON c.id = a.country_id
             WHERE b.path = ?',
            [$path]
        );
        if (!$album) {
            return null;
        }
        $album['discogs'] = self::decode($album['discogs']);
        $album['tracks'] = $this->db->rows(
            str_replace('s.id,', 's.id, s.track, s.disc, s.discogs_master, s.discogs_release,', self::SONG)
            . ' WHERE s.album_id = ? AND s.path IS NOT NULL ORDER BY COALESCE(s.disc, 1), COALESCE(s.track, 999), s.sort',
            [$album['id']]
        );
        $album['genres'] = $this->commonTerms('genre', 's.album_id = ?', $album['id']);
        $album['languages'] = $this->commonTerms('language', 's.album_id = ?', $album['id']);
        $album['links'] = $this->links('album_links', 'album_id', $album['id']);
        $album['more'] = $album['is_various'] ? [] : $this->albumsBy($album['artist_id'], $album['id']);
        return $album;
    }

    /** @return list<array<string, mixed>> albums of one artist, oldest first */
    public function albumsBy(int $artist, int $except = 0): array
    {
        return $this->db->rows(
            self::ALBUM . ' WHERE b.artist_id = ? AND b.id <> ? AND b.path IS NOT NULL
             ORDER BY COALESCE(b.year, 9999), b.sort',
            [$artist, $except]
        );
    }

    /** @return list<array<string, mixed>> */
    public function albumGenres(int $album, int $limit): array
    {
        return array_slice($this->commonTerms('genre', 's.album_id = ?', $album), 0, $limit);
    }

    /**
     * @param list<int> $albums
     * @return array<int, list<array<string, mixed>>> genres by album, the most frequent ones first
     */
    public function genresOf(array $albums, int $limit): array
    {
        $genres = [];
        $rows = $this->db->rows(
            "SELECT s.album_id, t.kind, t.name, t.path FROM songs s JOIN song_terms l ON l.song_id = s.id
             JOIN terms t ON t.id = l.term_id
             WHERE s.album_id IN (SELECT value FROM json_each(?)) AND s.path IS NOT NULL AND t.kind = 'genre'
             GROUP BY s.album_id, t.id ORDER BY COUNT(*) DESC, t.key",
            [json_encode($albums)]
        );
        foreach ($rows as $row) {
            if (count($genres[$row['album_id']] ?? []) < $limit) {
                $genres[$row['album_id']][] = $row;
            }
        }
        return $genres;
    }

    /** Terms of a group of songs, the most frequent first. */
    private function commonTerms(string $kind, string $songs, int $id): array
    {
        return $this->db->rows(
            "SELECT t.kind, t.name, t.path FROM songs s JOIN song_terms l ON l.song_id = s.id
             JOIN terms t ON t.id = l.term_id
             WHERE $songs AND s.path IS NOT NULL AND t.kind = ? GROUP BY t.id ORDER BY COUNT(*) DESC, t.key",
            [$id, $kind]
        );
    }

    // Artists

    /** @param Scope $scope of artists @return list<array<string, mixed>> */
    public function artists(Scope $scope, Order $order, int $limit, int $offset = 0): array
    {
        return $this->db->rows(
            "SELECT a.id, a.name AS artist, a.path AS artist_path, a.albums, a.songs, a.plays, c.kind, c.name, c.path
             FROM artists a LEFT JOIN terms c ON c.id = a.country_id
             WHERE {$scope->condition} ORDER BY " . $order->sql(self::ARTIST_ORDERS[$order->column])
            . ' LIMIT ? OFFSET ?',
            [...$scope->values, $limit, $offset]
        );
    }

    /** @param Scope $scope of artists */
    public function countArtists(Scope $scope): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM artists a WHERE {$scope->condition}", $scope->values);
    }

    /**
     * @param list<int> $artists
     * @return array<int, list<string>> addresses of the albums with songs of each artist, the most recent first
     */
    public function albumPaths(array $artists): array
    {
        $paths = [];
        $rows = $this->db->rows(
            'SELECT DISTINCT l.artist_id, b.id, b.path, b.year, b.added_at FROM artist_songs l
             JOIN songs s ON s.id = l.song_id JOIN albums b ON b.id = s.album_id
             WHERE l.artist_id IN (SELECT value FROM json_each(?)) AND b.path IS NOT NULL
             ORDER BY b.year DESC, b.added_at DESC, b.id',
            [json_encode($artists)]
        );
        foreach ($rows as $row) {
            $paths[$row['artist_id']][] = $row['path'];
        }
        return $paths;
    }

    /** @return array<string, mixed>|null everything about one artist */
    public function artist(string $path): ?array
    {
        $artist = $this->row(
            'SELECT a.*, c.name AS country, c.path AS country_path
             FROM artists a LEFT JOIN terms c ON c.id = a.country_id WHERE a.path = ?',
            [$path]
        );
        if (!$artist) {
            return null;
        }
        $id = $artist['id'];
        $songs = 's.id IN (SELECT song_id FROM artist_songs WHERE artist_id = ?)';
        return [
            'discogs' => self::decode($artist['discogs']),
            'genres' => $this->commonTerms('genre', $songs, $id),
            'languages' => $this->commonTerms('language', $songs, $id),
            'own_albums' => $this->albumsBy($id),
            'appears_on' => $this->db->rows(
                self::ALBUM . ' WHERE b.artist_id <> ? AND b.id IN (
                     SELECT s.album_id FROM artist_songs l JOIN songs s ON s.id = l.song_id WHERE l.artist_id = ?)
                 ORDER BY COALESCE(b.year, 9999), b.sort',
                [$id, $id]
            ),
            'members' => $this->credits('joint_id', 'member_id', $id),
            'credited_in' => $this->credits('member_id', 'joint_id', $id),
        ] + $artist;
    }

    /** @return list<array<string, mixed>> */
    private function credits(string $from, string $to, int $artist): array
    {
        return $this->db->rows(
            "SELECT a.name AS artist, a.path AS artist_path FROM artist_members m JOIN artists a ON a.id = m.$to
             WHERE m.$from = ? AND a.path IS NOT NULL ORDER BY m.position, a.sort",
            [$artist]
        );
    }

    /** Address of the page of an artist, from any way of writing the name. */
    public function artistPath(string $name): ?string
    {
        return $this->db->value(
            'SELECT path FROM artists WHERE key = ? AND path IS NOT NULL',
            [Text::artistKey($name)]
        ) ?: null;
    }

    /** @return list<array<string, mixed>> artists whose photo has a source */
    public function photos(): array
    {
        $rows = $this->db->rows(
            'SELECT name AS artist, path AS artist_path, photo FROM artists
             WHERE photo IS NOT NULL AND path IS NOT NULL ORDER BY sort'
        );
        return array_map(static fn (array $row): array => $row + self::decode($row['photo']), $rows);
    }

    // Genres, groupings, languages and countries

    /** @return list<array<string, mixed>> */
    public function terms(string $kind, string $order = 'sort'): array
    {
        return $this->db->rows("SELECT * FROM terms WHERE kind = ? ORDER BY $order, sort", [$kind]);
    }

    /** @return array<int, int> number of artists of each country, by its ID */
    public function artistsByCountry(): array
    {
        $scope = Scope::allArtists();
        return $this->db->pairs("SELECT a.country_id, COUNT(*) FROM artists a WHERE {$scope->condition} AND a.country_id IS NOT NULL GROUP BY a.country_id");
    }

    /** @return array<string, mixed>|null */
    public function term(string $path): ?array
    {
        return $this->row('SELECT * FROM terms WHERE path = ?', [$path]);
    }

    /** @param string $kind artist, album or playlist @return array<string, mixed>|null only its id, name and path */
    public function named(string $kind, string $path): ?array
    {
        return $this->row('SELECT id, ' . ($kind === 'album' ? 'title' : 'name') . " AS name, path FROM {$kind}s WHERE path = ?", [$path]);
    }

    /** @return list<array<string, mixed>> terms of the songs of a scope, with their number of songs there */
    public function termsOf(string $kind, Scope $scope): array
    {
        return $this->db->rows(
            "SELECT t.id, t.kind, t.name, t.path, COUNT(*) AS songs FROM songs s
             JOIN song_terms l ON l.song_id = s.id JOIN terms t ON t.id = l.term_id
             WHERE t.kind = ? AND {$scope->condition} GROUP BY t.id ORDER BY t.sort",
            [$kind, ...$scope->values]
        );
    }

    /** @return array<string, int> songs of a scope by decade, the oldest first */
    public function decadesOf(Scope $scope): array
    {
        $decades = [];
        foreach ($this->songYears($scope) as $year => $songs) {
            $decade = (string) LibraryBuilder::decade($year);
            $decades[$decade] = ($decades[$decade] ?? 0) + $songs;
        }
        ksort($decades);
        return $decades;
    }

    /** @return array<string, mixed> the term with that name, without a path when no song has it */
    public function termNamed(string $kind, string $name): array
    {
        return $this->row('SELECT * FROM terms WHERE kind = ? AND key = ?', [$kind, Text::fold($name)])
            ?? ['kind' => $kind, 'name' => $kind === 'genre' ? Genres::withoutHyphens($name) : $name, 'path' => null];
    }

    // Dates

    /** @return array<int, array{songs: int, length: float}> by year */
    public function years(): array
    {
        if ($this->years === null) {
            $this->years = [];
            $rows = $this->db->rows(
                'SELECT year, COUNT(*) AS songs, SUM(length) AS length FROM songs
                 WHERE path IS NOT NULL AND year > 0 GROUP BY year ORDER BY year'
            );
            foreach ($rows as $row) {
                $this->years[$row['year']] = ['songs' => $row['songs'], 'length' => $row['length']];
            }
        }
        return $this->years;
    }

    /** @return array<int, int> songs by year */
    public function songYears(Scope $scope): array
    {
        return $this->db->pairs(
            "SELECT s.year, COUNT(*) FROM songs s WHERE {$scope->condition} AND s.year > 0 GROUP BY s.year",
            $scope->values
        );
    }

    /** @return array<string, array<int, int>> songs of each year, by decade */
    public function decades(): array
    {
        $decades = [];
        foreach ($this->years() as $year => $totals) {
            $decades[LibraryBuilder::decade($year)][$year] = $totals['songs'];
        }
        return $decades;
    }

    // Playlists and stations

    /** @return list<array<string, mixed>> every playlist, with the number of songs and stations */
    public function playlists(): array
    {
        return $this->db->rows(
            "SELECT p.id, p.uid, p.parent_uid, p.kind, p.name, p.path, p.own_image, COUNT(i.position) AS items
             FROM playlists p LEFT JOIN playlist_items i ON i.playlist_id = p.id
             WHERE p.path IS NOT NULL GROUP BY p.id ORDER BY p.kind <> 'folder', p.sort"
        );
    }

    /** @return array<string, mixed>|null */
    public function playlist(string $path): ?array
    {
        return $this->row(
            'SELECT p.*, COALESCE(p.own_description, p.description) AS description, COUNT(s.id) AS songs, SUM(s.length) AS length
             FROM playlists p LEFT JOIN playlist_items i ON i.playlist_id = p.id LEFT JOIN songs s ON s.id = i.song_id
             WHERE p.path = ? GROUP BY p.id',
            [$path]
        );
    }

    /** @return list<array<string, mixed>> */
    public function playlistSongs(int $playlist, Order $order, int $limit, int $offset): array
    {
        return $this->db->rows(
            str_replace('SELECT', 'SELECT ROW_NUMBER() OVER (ORDER BY i.position) AS position,', self::SONG) . ' JOIN playlist_items i ON i.song_id = s.id
             WHERE i.playlist_id = ? AND s.path IS NOT NULL ORDER BY '
            . $order->sql(self::SONG_ORDERS[$order->column]) . ' LIMIT ? OFFSET ?',
            [$playlist, $limit, $offset]
        );
    }

    /** @return list<array<string, mixed>> all the stations, from A to Z, or those of a playlist, in its order */
    public function stations(?int $playlist = null): array
    {
        return $playlist === null
            ? Text::byName($this->db->rows(self::STATION . ' WHERE s.path IS NOT NULL'))
            : $this->db->rows(
                self::STATION . ' JOIN playlist_items i ON s.id = i.station_id
                 WHERE i.playlist_id = ? AND s.path IS NOT NULL ORDER BY i.position',
                [$playlist]
            );
    }

    /** @return list<array<string, mixed>> all the stations in an order. The ones that have the same go from A to Z */
    public function stationsBy(Order $order): array
    {
        $stations = $this->stations();
        if ($order->column === 'name') {
            return $order->descending ? array_reverse($stations) : $stations;
        }
        $column = self::STATION_ORDERS[$order->column];
        usort($stations, static fn (array $a, array $b): int => ((int) $a[$column] <=> (int) $b[$column]) * ($order->descending ? -1 : 1));
        return $stations;
    }

    /** @return array<string, mixed>|null */
    public function station(string $path): ?array
    {
        return $this->row(self::STATION . ' WHERE s.path = ?', [$path]);
    }

    /** When the time of the stations started to be noted. Null: there is none yet */
    public function stationsSince(): ?int
    {
        return $this->db->value('SELECT MIN(at) FROM station_time') ?: null;
    }

    /** @return array<string, mixed>|null the station with that persistent ID in Music or, without one, with that stream */
    public function stationOnMac(string $persistentId, string $stream): ?array
    {
        return $this->row(
            "SELECT * FROM stations WHERE path IS NOT NULL AND (uid = ?1 OR (?2 <> '' AND stream = ?2))
             ORDER BY uid = ?1 DESC LIMIT 1",
            [$persistentId, $stream]
        );
    }

    /**
     * The last station that counts as played, in Music or on the website.
     *
     * @return array<string, mixed>|null with ended, when it stopped
     */
    public function lastStation(): ?array
    {
        return $this->row(
            'SELECT s.*, t.at + t.seconds AS ended FROM station_time t JOIN stations s ON s.uid = t.station
             WHERE s.path IS NOT NULL AND t.seconds >= ? ORDER BY ended DESC LIMIT 1',
            [PlayerStore::STATION_PLAY]
        );
    }

    /**
     * The stations that were played last, each one once. Before its time was noted, only Music knows when.
     *
     * @param int $limit -1: all of them
     * @return list<array<string, mixed>> with the time in value
     */
    public function lastStations(int $limit = -1): array
    {
        return $this->db->rows(
            'SELECT * FROM (SELECT s.*, MAX(COALESCE(s.last_played_at, 0), COALESCE(
                 (SELECT MAX(t.at) FROM station_time t WHERE t.station = s.uid AND t.seconds >= ?), 0)) AS value
             FROM stations s WHERE s.path IS NOT NULL) WHERE value > 0 ORDER BY value DESC, id LIMIT ?',
            [PlayerStore::STATION_PLAY, $limit]
        );
    }

    /**
     * The songs that have been played and, among them in the same order, the stations. What a station does not have,
     * such as an album, puts it after all the songs.
     *
     * @param list<array<string, mixed>> $stations the ones of lastStations()
     * @return list<array<string, mixed>>
     */
    public function played(Order $order, array $stations, int $limit, int $offset = 0): array
    {
        $scope = Scope::heard();
        [$column, $key] = match ($order->column) {
            'title' => ['s.sort', static fn (array $s): string => Text::sortKey($s['name'])],
            'plays' => ['s.plays', static fn (array $s): int => (int) $s['play_count']],
            'heard' => ['s.heard_at', static fn (array $s): int => $s['value']],
            default => ['', static fn (array $s): string => ''],
        };
        $sign = $order->descending ? -1 : 1;
        $stations = Text::byName($stations);
        usort($stations, static fn (array $a, array $b): int => ($key($a) <=> $key($b)) * $sign);
        $songs = $column === '' ? $this->count($scope)['songs'] : null;
        $here = [];
        $before = 0;
        foreach ($stations as $i => $station) {
            $place = $i + ($songs ?? $this->db->value(
                "SELECT COUNT(*) FROM songs s WHERE {$scope->condition} AND $column " . ($order->descending ? '>' : '<') . ' ?',
                [...$scope->values, $key($station)]
            ));
            if ($place < $offset) {
                $before++;
            } elseif ($place < $offset + $limit) {
                $here[$place - $offset] = $station;
            }
        }
        $rows = $this->songs($scope, $order, $limit - count($here), $offset - $before);
        foreach ($here as $place => $station) {
            array_splice($rows, $place, 0, [$station]);
        }
        return $rows;
    }

    /** @return iterable<string> addresses of every page that exists */
    public function paths(): iterable
    {
        foreach ($this->db->each("SELECT path FROM urls WHERE state = 'current' ORDER BY path") as $row) {
            yield $row['path'];
        }
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    private function byId(string $sql, array $ids): array
    {
        $rows = array_column(
            $this->db->rows("$sql IN (SELECT value FROM json_each(?))", [json_encode(array_values($ids))]),
            null,
            'id'
        );
        return array_filter(array_replace(array_fill_keys($ids, null), $rows));
    }

    /** @return array<string, string> address by service */
    private function links(string $table, string $column, int $id): array
    {
        return $this->db->pairs("SELECT service, url FROM $table WHERE $column = ? AND url IS NOT NULL", [$id]);
    }

    /**
     * @param list<scalar> $values
     * @return array<string, mixed>|null
     */
    private function row(string $sql, array $values): ?array
    {
        return $this->db->rows($sql, $values)[0] ?? null;
    }

    /** @return array<string, mixed> */
    private static function decode(?string $json): array
    {
        return $json === null ? [] : json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }
}
