<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** What the agent of the Mac needs: what the website already has, what it lacks and what was asked for. */
final class AgentStore
{
    /** Jobs that can be asked for in the panel. */
    public const JOBS = ['sync', 'countries', 'photos', 'links', 'discogs', 'discogs-full'];

    /** Seconds after which something that was not found is looked up again. */
    private const RETRY = ['countries' => 90 * 86400, 'photos' => 90 * 86400, 'links' => 60 * 86400];

    /** Services where each song is looked up. */
    private const SONG_SERVICES = ['apple', 'youtube'];

    /** Credits of several artists, such as "A & B" or "A feat. B". */
    private const JOINT = '~\s(&|and|x|vs\.?|feat\.?|ft\.?|featuring|with)\s|,\s~iu';

    public function __construct(private readonly Db $db)
    {
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $json = $this->db->value('SELECT value FROM agent WHERE name = ?', [$name]);
        return $json === false ? $default : json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }

    public function set(string $name, mixed $value): void
    {
        $this->db->upsert('agent', ['name' => $name, 'value' => self::json($value)], ['name']);
    }

    /** Tells the agent that what it knows of the website is not true any more. */
    public function newRevision(): string
    {
        $revision = bin2hex(random_bytes(8));
        $this->set('revision', $revision);
        return $revision;
    }

    /**
     * Everything of the library that comes from the Mac.
     *
     * @return array<string, array<string, mixed>> hash of what was sent, by kind and ID. Songs also have the
     *     persistent ID, so that an agent that starts from nothing recognises them
     */
    public function manifest(): array
    {
        $songs = [];
        foreach ($this->db->each('SELECT uid, sent, persistent_id FROM songs WHERE removed_at IS NULL') as $row) {
            $songs[$row['uid']] = [$row['sent'], $row['persistent_id']];
        }
        return [
            'songs' => $songs,
            'playlists' => $this->db->pairs("SELECT uid, sent FROM playlists WHERE kind <> 'web'"),
            'stations' => $this->db->pairs(
                "SELECT uid, sent FROM stations WHERE imported IS NOT NULL AND uid NOT LIKE 'web-%'"
            ),
        ];
    }

    // Playlists of rules, which the agent keeps in Music

    /** @return list<array<string, mixed>> uid, pid, name, description, folder and songs, which are IDs (uid) in order */
    public function lists(): array
    {
        $lists = $this->db->rows(
            "SELECT p.id, p.uid, p.music_pid AS pid, p.name, p.description, f.uid AS folder
             FROM playlists p LEFT JOIN playlists f ON f.uid = p.parent_uid AND f.kind = 'folder'
             WHERE p.kind = 'web' AND p.in_music = 1 ORDER BY p.id"
        );
        foreach ($lists as $i => $list) {
            unset($lists[$i]['id']);
            $lists[$i]['songs'] = array_column($this->db->rows(
                'SELECT s.uid FROM playlist_items i JOIN songs s ON s.id = i.song_id
                 WHERE i.playlist_id = ? AND s.removed_at IS NULL ORDER BY i.position',
                [$list['id']]
            ), 'uid');
        }
        return $lists;
    }

    /** What changes when one of them does. @param list<array<string, mixed>> $lists */
    public static function mark(array $lists): string
    {
        return sha1(self::json(array_map(static fn (array $list): array => array_diff_key($list, ['pid' => 0]), $lists)));
    }

    /** @param string|null $pid persistent ID in Music */
    public function setList(string $uid, ?string $pid): void
    {
        $this->db->run("UPDATE playlists SET music_pid = ? WHERE uid = ? AND kind = 'web'", [$pid, $uid]);
    }

    // Batches

    public function addBatch(string $sync, int $part, string $kind, string $body, int $now): void
    {
        $this->db->run('DELETE FROM agent_batches WHERE added_at < ?', [$now - 86400]);
        $this->db->upsert('agent_batches', [
            'sync' => $sync, 'part' => $part, 'kind' => $kind, 'body' => $body, 'added_at' => $now,
        ], ['sync', 'part']);
    }

    /** @return array<string, list<int>> numbers of the batches by kind */
    public function batches(string $sync): array
    {
        $parts = [];
        foreach ($this->db->rows('SELECT part, kind FROM agent_batches WHERE sync = ? ORDER BY part', [$sync]) as $row) {
            $parts[$row['kind']][] = $row['part'];
        }
        return $parts;
    }

    public function batch(string $sync, int $part): string
    {
        return (string) $this->db->value('SELECT body FROM agent_batches WHERE sync = ? AND part = ?', [$sync, $part]);
    }

    public function forgetBatches(string $sync): void
    {
        $this->db->run('DELETE FROM agent_batches WHERE sync = ?', [$sync]);
    }

    // Jobs

    public function ask(string $kind, int $now): void
    {
        $this->report($kind, 'waiting', [], $now);
    }

    /** @param array<string, mixed> $detail */
    public function report(string $kind, string $state, array $detail, int $now): void
    {
        $this->db->upsert('agent_jobs', [
            'kind' => $kind, 'state' => $state, 'detail' => self::json((object) $detail), 'updated_at' => $now,
        ], ['kind']);
    }

    /** @return array<string, array{state: string, detail: array<string, mixed>, updated_at: int}> by kind */
    public function jobs(): array
    {
        $jobs = [];
        foreach ($this->db->rows('SELECT * FROM agent_jobs') as $row) {
            $jobs[$row['kind']] = [
                'state' => $row['state'], 'updated_at' => $row['updated_at'],
                'detail' => json_decode($row['detail'], true, 16, JSON_THROW_ON_ERROR),
            ];
        }
        return $jobs;
    }

    /** Lets the agent look again for what it did not find. */
    public function lookAgain(string $task): void
    {
        $sql = match ($task) {
            'countries' => ['UPDATE artists SET country_checked_at = NULL WHERE country IS NULL'],
            'photos' => ['UPDATE artists SET photo_checked_at = NULL WHERE photo IS NULL'],
            'links' => ['DELETE FROM song_links WHERE url IS NULL', 'DELETE FROM album_links WHERE url IS NULL'],
            default => [],
        };
        foreach ($sql as $change) {
            $this->db->run($change);
        }
    }

    // What the website lacks

    /** @return list<array<string, mixed>> albums whose cover is not the one inside their files */
    public function missingCovers(int $limit): array
    {
        return $this->db->rows(
            'SELECT b.id AS album, s.uid AS song, s.cover_hash AS hash
             FROM albums b JOIN songs s ON s.id = b.cover_song_id
             WHERE b.path IS NOT NULL AND s.cover_hash IS NOT NULL AND s.cover_hash IS NOT b.cover_hash
             ORDER BY b.added_at DESC, b.id LIMIT ?',
            [$limit]
        );
    }

    /**
     * Artists without a country or a photo that have not been looked up lately, the most played first.
     *
     * @param string $task countries or photos
     * @return list<array{name: string, mbid: ?string, albums: list<string>}>
     */
    public function missingArtists(string $task, int $limit, int $now): array
    {
        $isCountry = $task === 'countries';
        $rows = $this->db->rows(
            'SELECT a.id, a.name, a.albums, a.musicbrainz_id AS mbid FROM artists a
             WHERE a.path IS NOT NULL AND a.is_various = 0
                 AND NOT EXISTS (SELECT 1 FROM artist_members m WHERE m.joint_id = a.id)
                 AND ' . ($isCountry
                    ? 'a.country IS NULL AND a.own_country IS NULL AND COALESCE(a.country_checked_at, 0) < CAST(? AS INTEGER)'
                    : 'a.photo IS NULL AND COALESCE(a.photo_checked_at, 0) < CAST(? AS INTEGER)') . '
             ORDER BY a.albums > 0 DESC, a.plays DESC, a.id',
            [$now - self::RETRY[$task]]
        );
        $artists = [];
        foreach ($rows as $row) {
            if (count($artists) === $limit) {
                break;
            }
            // A joint credit is looked up only when it has albums, as some are the name of a group.
            if ($row['albums'] > 0 || !preg_match(self::JOINT, $row['name'])) {
                $artists[] = [
                    'name' => $row['name'], 'mbid' => $row['mbid'],
                    'albums' => array_column($this->db->rows(
                        'SELECT DISTINCT b.title FROM artist_songs l JOIN songs s ON s.id = l.song_id
                         JOIN albums b ON b.id = s.album_id WHERE l.artist_id = ? AND s.path IS NOT NULL LIMIT 40',
                        [$row['id']]
                    ), 'title'),
                ];
            }
        }
        return $artists;
    }

    /**
     * @param list<string> $services
     * @return list<array<string, mixed>> songs, with the services where they have not been looked up
     */
    public function missingLinks(int $limit, int $now, array $services = self::SONG_SERVICES): array
    {
        $missing = [];
        foreach ($services as $service) {
            $missing[] = "CASE WHEN NOT EXISTS (
                 SELECT 1 FROM song_links l WHERE l.song_id = s.id AND l.service = '$service'
                     AND (l.url IS NOT NULL OR COALESCE(l.checked_at, 0) >= $now - " . self::RETRY['links'] . ")
             ) THEN '$service ' ELSE '' END";
        }
        $rows = $this->db->rows(
            'SELECT * FROM (
                 SELECT s.uid AS song, s.title, s.artist_tag AS artist, s.album_tag AS album, s.length,
                     ' . implode(' || ', $missing) . " AS services
                 FROM songs s WHERE s.path IS NOT NULL ORDER BY s.plays DESC, s.id)
             WHERE services <> '' LIMIT ?",
            [$limit]
        );
        return array_map(
            static fn (array $row): array => ['services' => explode(' ', trim($row['services']))] + $row,
            $rows
        );
    }

    /** @return list<array<string, mixed>> albums that have not been looked up in Spotify */
    public function missingAlbumLinks(int $limit, int $now): array
    {
        return $this->db->rows(
            "SELECT a.name AS artist, b.title, a.is_various AS various,
                 (SELECT s.discogs_release FROM songs s WHERE s.album_id = b.id AND s.discogs_release > '' LIMIT 1) AS release
             FROM albums b JOIN artists a ON a.id = b.artist_id
             WHERE b.path IS NOT NULL AND NOT EXISTS (
                 SELECT 1 FROM album_links l WHERE l.album_id = b.id AND l.service = 'spotify'
                     AND (l.url IS NOT NULL OR COALESCE(l.checked_at, 0) >= CAST(? AS INTEGER)))
             ORDER BY b.plays DESC, b.id LIMIT ?",
            [$now - self::RETRY['links'], $limit]
        );
    }

    /** @return list<array<string, mixed>> every album, with the records of Discogs written in its files */
    public function albumsForDiscogs(): array
    {
        $first = static fn (string $field): string => "(SELECT s.$field FROM songs s
             WHERE s.album_id = b.id AND s.path IS NOT NULL AND s.$field > '' ORDER BY s.id LIMIT 1) AS $field";
        return $this->db->rows(
            "SELECT a.name AS artist, b.title, a.is_various AS various, {$first('discogs_master')},
                 {$first('discogs_release')},
                 CASE WHEN b.chosen THEN json_extract(b.discogs, '$.master_id') END AS chosen_master,
                 CASE WHEN b.chosen THEN json_extract(b.discogs, '$.release_id') END AS chosen_release
             FROM albums b JOIN artists a ON a.id = b.artist_id
             WHERE b.path IS NOT NULL ORDER BY b.id"
        );
    }

    // Images

    /** @return array{path: string, hash: ?string}|null */
    public function album(int $id): ?array
    {
        return $this->db->rows(
            'SELECT path, cover_hash AS hash FROM albums WHERE id = ? AND path IS NOT NULL',
            [$id]
        )[0] ?? null;
    }

    public function setCover(int $album, ?string $hash): void
    {
        $this->db->run('UPDATE albums SET cover_hash = ? WHERE id = ?', [$hash, $album]);
    }

    /** @return list<array<string, mixed>> playlists and folders whose image is not the one that they have in Music */
    public function missingPlaylistCovers(int $limit): array
    {
        return $this->db->rows(
            'SELECT uid AS playlist, music_cover AS hash FROM playlists
             WHERE path IS NOT NULL AND music_cover IS NOT NULL AND music_cover IS NOT cover_hash ORDER BY id LIMIT ?',
            [$limit]
        );
    }

    public function playlistPath(string $uid): ?string
    {
        return $this->db->value('SELECT path FROM playlists WHERE uid = ?', [$uid]) ?: null;
    }

    public function setPlaylistCover(string $uid, ?string $hash): void
    {
        $this->db->run('UPDATE playlists SET cover_hash = ?, mosaic = NULL WHERE uid = ?', [$hash, $uid]);
    }

    /** @return array<string, string> paths of the playlists that had an image in Music and have none now, by ID (uid) */
    public function lostPlaylistCovers(): array
    {
        return $this->db->pairs(
            'SELECT uid, path FROM playlists WHERE path IS NOT NULL AND music_cover IS NULL AND cover_hash IS NOT NULL'
        );
    }

    /** Makes the agent send the image of an album or an artist again. */
    public function askImage(string $path): void
    {
        $this->db->run('UPDATE albums SET cover_hash = NULL WHERE path = ?', [$path]);
        $this->db->run('UPDATE artists SET photo = NULL, photo_checked_at = NULL WHERE path = ?', [$path]);
    }

    /** @return array<int, string> paths of the albums that had a cover and have none in their files now, by ID */
    public function lostCovers(): array
    {
        return $this->db->pairs(
            'SELECT id, path FROM albums WHERE path IS NOT NULL AND cover_song_id IS NULL AND cover_hash IS NOT NULL'
        );
    }

    /** Address of the page of an artist, by its key. */
    public function artistPath(string $key): ?string
    {
        return $this->db->value('SELECT path FROM artists WHERE key = ?', [$key]) ?: null;
    }

    /**
     * @param string $table artists, albums or playlists
     * @return array<int, string> paths of what has images, by ID
     */
    public function places(string $table): array
    {
        return $this->db->pairs("SELECT id, path FROM $table WHERE path IS NOT NULL");
    }

    /** @return list<array{id: int, path: string, mosaic: ?string, parts: list<string>}> paths of the first albums */
    public function playlistMosaics(int $size): array
    {
        $playlists = $this->db->rows(
            "SELECT id, path, mosaic FROM playlists WHERE path IS NOT NULL AND kind <> 'folder' AND music_cover IS NULL"
        );
        foreach ($playlists as $i => $playlist) {
            $playlists[$i]['parts'] = array_column($this->db->rows(
                "SELECT b.path || '|' || b.cover_hash AS part FROM playlist_items i JOIN songs s ON s.id = i.song_id
                 JOIN albums b ON b.id = s.album_id
                 WHERE i.playlist_id = ? AND s.path IS NOT NULL AND b.cover_song_id IS NOT NULL AND b.cover_hash IS NOT NULL
                 GROUP BY b.id ORDER BY MIN(i.position) LIMIT ?",
                [$playlist['id'], $size]
            ), 'part');
        }
        return $playlists;
    }

    /** @return list<array{id: int, path: string, mosaic: ?string, parts: list<string>}> joint credits */
    public function artistMosaics(int $size): array
    {
        $artists = $this->db->rows(
            'SELECT id, path, mosaic FROM artists a WHERE path IS NOT NULL AND photo IS NULL
                 AND EXISTS (SELECT 1 FROM artist_members m WHERE m.joint_id = a.id)'
        );
        foreach ($artists as $i => $artist) {
            $artists[$i]['parts'] = array_column($this->db->rows(
                "SELECT a.path || '|' || COALESCE(a.photo_checked_at, 0) AS part
                 FROM artist_members m JOIN artists a ON a.id = m.member_id
                 WHERE m.joint_id = ? AND a.photo IS NOT NULL AND a.path IS NOT NULL ORDER BY m.position LIMIT ?",
                [$artist['id'], $size]
            ), 'part');
        }
        return $artists;
    }

    public function setMosaic(string $table, int $id, string $mosaic): void
    {
        $this->db->run("UPDATE $table SET mosaic = ? WHERE id = ?", [$mosaic, $id]);
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
