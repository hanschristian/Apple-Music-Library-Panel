<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** What the control panel shows about the library, besides what the website shows. */
final class PanelStore
{
    /** Lists of what can be put right. Each one gives name, detail and path of its items. */
    private const ATTENTION = [
        'songs_language' => "SELECT s.title AS name, a.name AS detail, s.path FROM songs s JOIN artists a ON a.id = s.artist_id
             WHERE s.path IS NOT NULL AND NOT EXISTS (
                 SELECT 1 FROM song_terms l JOIN terms t ON t.id = l.term_id WHERE l.song_id = s.id AND t.kind = 'language')
             ORDER BY a.sort, s.sort",
        'songs_genre' => "SELECT s.title AS name, a.name AS detail, s.path FROM songs s JOIN artists a ON a.id = s.artist_id
             WHERE s.path IS NOT NULL AND NOT EXISTS (
                 SELECT 1 FROM song_terms l JOIN terms t ON t.id = l.term_id WHERE l.song_id = s.id AND t.kind = 'genre')
             ORDER BY a.sort, s.sort",
        'songs_year' => 'SELECT s.title AS name, a.name AS detail, s.path FROM songs s JOIN artists a ON a.id = s.artist_id
             WHERE s.path IS NOT NULL AND s.year IS NULL ORDER BY a.sort, s.sort',
        'artists_country' => "SELECT id, name, '' AS detail, path FROM artists
             WHERE path IS NOT NULL AND albums > 0 AND is_various = 0 AND country_id IS NULL ORDER BY sort",
        'artist_spellings' => "SELECT a.name, GROUP_CONCAT(v.name, ' · ') AS detail, a.path FROM (
                 SELECT artist_id AS id, artist_tag AS name FROM songs WHERE path IS NOT NULL
                 UNION SELECT b.artist_id, s.album_artist_tag FROM songs s JOIN albums b ON b.id = s.album_id
                 WHERE s.path IS NOT NULL) v
             JOIN artists a ON a.id = v.id GROUP BY a.id HAVING COUNT(*) > 1 ORDER BY a.sort",
        'album_spellings' => "SELECT b.title AS name, GROUP_CONCAT(v.name, ' · ') AS detail, b.path FROM (
                 SELECT DISTINCT album_id AS id, album_tag AS name FROM songs WHERE path IS NOT NULL) v
             JOIN albums b ON b.id = v.id GROUP BY b.id HAVING COUNT(*) > 1 ORDER BY b.sort",
        'streams_http' => "SELECT name, stream AS detail, path FROM stations
             WHERE enabled = 1 AND stream LIKE 'http:%' ORDER BY position",
        'plays_unmatched' => "SELECT h.title AS name, h.artist || ' · ' || COUNT(*) AS detail, NULL AS path
             FROM heard h JOIN plays p ON p.heard_id = h.id
             WHERE h.song_id IS NULL AND p.duplicate = 0 GROUP BY h.artist, h.title ORDER BY COUNT(*) DESC, h.artist",
    ];

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<string> */
    public static function attentionLists(): array
    {
        return array_keys(self::ATTENTION);
    }

    public function countAttention(string $list): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM (' . self::ATTENTION[$list] . ')');
    }

    /** @return list<array{name: string, detail: string, path: ?string}> */
    public function attention(string $list, int $limit, int $offset): array
    {
        return $this->db->rows(self::ATTENTION[$list] . ' LIMIT ? OFFSET ?', [$limit, $offset]);
    }

    /** @return list<array{name: string, detail: string, path: string}> albums, or artists with albums */
    public function withImage(string $kind): array
    {
        return $this->db->rows($kind === 'albums'
            ? 'SELECT b.title AS name, a.name AS detail, b.path FROM albums b JOIN artists a ON a.id = b.artist_id
                 WHERE b.path IS NOT NULL ORDER BY a.sort, b.sort'
            : "SELECT name, '' AS detail, path FROM artists
                 WHERE path IS NOT NULL AND albums > 0 AND is_various = 0 ORDER BY sort");
    }

    /** @return array{plays: int, matched: int} */
    public function matchedPlays(): array
    {
        return $this->db->rows(
            'SELECT COUNT(*) AS plays, COUNT(h.song_id) AS matched
             FROM plays p JOIN heard h ON h.id = p.heard_id WHERE p.duplicate = 0'
        )[0];
    }

    /** @return array<string, int> */
    public function figures(): array
    {
        return array_map(intval(...), $this->db->rows(
            "SELECT (SELECT COUNT(*) FROM songs WHERE path IS NOT NULL) AS songs,
                 (SELECT COUNT(*) FROM albums WHERE path IS NOT NULL) AS albums,
                 (SELECT COUNT(*) FROM artists WHERE path IS NOT NULL AND albums > 0) AS album_artists,
                 (SELECT COUNT(*) FROM terms WHERE kind = 'country') AS countries,
                 (SELECT COUNT(*) FROM playlists WHERE path IS NOT NULL AND kind <> 'folder') AS playlists,
                 (SELECT COUNT(*) FROM plays WHERE duplicate = 0) AS plays,
                 (SELECT COUNT(*) FROM urls WHERE state = 'current') AS pages"
        )[0]);
    }

    /** @return array<string, array<string, list<string>>> variants by kind and name */
    public function aliases(): array
    {
        $aliases = [];
        $sql = 'SELECT * FROM aliases ORDER BY kind, canonical COLLATE NOCASE, variant COLLATE NOCASE';
        foreach ($this->db->rows($sql) as $row) {
            $aliases[$row['kind']][$row['canonical']] ??= [];
            if ($row['variant'] !== $row['canonical']) {
                $aliases[$row['kind']][$row['canonical']][] = $row['variant'];
            }
        }
        return $aliases;
    }

    /** @return array<string, list<string>> members by joint credit */
    public function credits(): array
    {
        $credits = [];
        $rows = $this->db->rows(
            'SELECT j.name AS joint, m.name FROM artist_members c
             JOIN artists j ON j.id = c.joint_id JOIN artists m ON m.id = c.member_id ORDER BY j.sort, c.position'
        );
        foreach ($rows as $row) {
            $credits[$row['joint']][] = $row['name'];
        }
        return $credits;
    }

    /** @return list<array<string, mixed>> artists with a country written in the panel or in the file of the import */
    public function ownCountries(): array
    {
        return $this->db->rows(
            "SELECT id, name, path, COALESCE(own_country, country) AS country, own_country IS NOT NULL AS own FROM artists
             WHERE own_country IS NOT NULL OR country_source = 'manual' ORDER BY sort"
        );
    }

    /** @return array<string, mixed>|null */
    public function artist(string $key): ?array
    {
        return $this->db->rows('SELECT * FROM artists WHERE key = ? AND path IS NOT NULL', [$key])[0] ?? null;
    }

    /**
     * The artist of a page of a song, of an album or of an artist.
     *
     * @return array{id: int, name: string, country: ?string}|null
     */
    public function artistOf(string $path): ?array
    {
        $of = [
            'song' => 'SELECT artist_id FROM songs WHERE path = ?', 'album' => 'SELECT artist_id FROM albums WHERE path = ?',
            'artist' => 'SELECT id FROM artists WHERE path = ?',
        ][strtok($path, '/')] ?? null;
        return $of === null ? null : $this->db->rows(
            "SELECT a.id, a.name, c.name AS country FROM artists a LEFT JOIN terms c ON c.id = a.country_id
             WHERE a.is_various = 0 AND a.id = ($of)",
            [$path]
        )[0] ?? null;
    }

    public function setCountry(int $artist, ?string $country): void
    {
        $this->db->run('UPDATE artists SET own_country = ? WHERE id = ?', [$country, $artist]);
    }

    /** @return list<string> names of the terms of a kind */
    public function terms(string $kind): array
    {
        return array_column($this->db->rows('SELECT name FROM terms WHERE kind = ? ORDER BY sort', [$kind]), 'name');
    }

    /** @return list<string> names of the artists with albums */
    public function albumArtists(): array
    {
        return array_column($this->withImage('artists'), 'name');
    }

    // Playlists

    /** @return array<string, mixed>|null */
    public function playlist(string $uid): ?array
    {
        return $this->db->rows(
            'SELECT p.*, COUNT(i.position) AS items FROM playlists p LEFT JOIN playlist_items i ON i.playlist_id = p.id
             WHERE p.uid = ? GROUP BY p.id',
            [$uid]
        )[0] ?? null;
    }

    /** @param array<string, scalar|null> $values */
    public function updatePlaylist(string $uid, array $values): void
    {
        $this->update('playlists', $uid, $values);
    }

    /** @return array<string, mixed>|null */
    public function station(string $uid): ?array
    {
        return $this->db->rows('SELECT * FROM stations WHERE uid = ?', [$uid])[0] ?? null;
    }

    /** @param array<string, scalar|null> $values */
    public function updateStation(string $uid, array $values): void
    {
        $this->update('stations', $uid, $values);
    }

    /** Whether an uploaded image is still used. */
    public function usesImage(string $name): bool
    {
        return (bool) $this->db->value(
            'SELECT EXISTS (SELECT 1 FROM playlists WHERE own_image = ?1)
                 OR EXISTS (SELECT 1 FROM stations WHERE own_image = ?1)',
            [$name]
        );
    }

    /** @param array<string, scalar|null> $values */
    private function update(string $table, string $uid, array $values): void
    {
        $columns = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($values)));
        $this->db->run("UPDATE $table SET $columns WHERE uid = ?", [...array_values($values), $uid]);
    }
}
