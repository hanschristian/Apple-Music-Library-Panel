<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\LibraryBuilder;

/** Songs, artists, albums, terms, stations and playlists. */
final class LibraryStore
{
    /** Columns of songs that come from the Mac. */
    public const SONG_FIELDS = [
        'uid', 'persistent_id', 'title', 'artist_tag', 'album_artist_tag', 'album_tag', 'genre_tag',
        'grouping_tag', 'language_tag', 'year', 'original_year', 'track', 'track_total', 'disc', 'disc_total',
        'composer', 'lyricist', 'conductor', 'remixer', 'work', 'label', 'catalog_number', 'release_country',
        'copyright', 'isrc', 'bpm', 'musical_key', 'media', 'comments', 'lyrics', 'discogs_master',
        'discogs_release', 'length', 'bitrate', 'sample_rate', 'codec', 'size', 'has_cover', 'play_count',
        'skip_count', 'last_played_at', 'added_at', 'rating', 'loved', 'album_loved', 'compilation', 'cover_hash', 'sent',
    ];

    /** Columns of stations that can be written in the panel, besides enabled. */
    public const STATION_FIELDS = [
        'name', 'stream', 'website', 'genre', 'city', 'country', 'language', 'description',
    ];

    public function __construct(private readonly Db $db)
    {
    }

    /** @param list<array{kind: string, key: string, variant: string, canonical: string}> $aliases */
    public function replaceAliases(array $aliases): void
    {
        $this->db->run('DELETE FROM aliases');
        foreach ($aliases as $alias) {
            $this->db->upsert('aliases', [
                'kind' => $alias['kind'],
                'variant_key' => $alias['key'],
                'variant' => $alias['variant'],
                'canonical' => $alias['canonical'],
            ], ['kind', 'variant_key']);
        }
    }

    /** @return array<string, array<string, string>> canonical name by kind and comparison key */
    public function aliases(): array
    {
        $aliases = [];
        foreach ($this->db->rows('SELECT * FROM aliases') as $row) {
            $aliases[$row['kind']][$row['variant_key']] = $row['canonical'];
        }
        return $aliases;
    }

    /**
     * Saves every song of the library. The ones that are not in the list leave the library.
     *
     * @param iterable<array<string, scalar|null>> $songs
     */
    public function replaceSongs(iterable $songs, int $now): int
    {
        $this->db->run('UPDATE songs SET persistent_id = NULL, removed_at = COALESCE(removed_at, ?)', [$now]);
        $count = 0;
        foreach ($songs as $song) {
            $this->db->upsert('songs', $song + ['removed_at' => null], ['uid']);
            $count++;
        }
        return $count;
    }

    /** @param array<string, scalar|null> $song */
    public function saveSong(array $song): void
    {
        // Music can give the ID of one entry to another file.
        $this->db->run(
            'UPDATE songs SET persistent_id = NULL, sent = NULL WHERE persistent_id = ? AND uid <> ?',
            [$song['persistent_id'], $song['uid']]
        );
        $this->keepHistory($song['uid'], $song);
        $this->db->upsert('songs', $song + ['removed_at' => null], ['uid']);
    }

    /**
     * Changes some columns of a song, before the agent sends it again.
     *
     * @param array<string, scalar|null> $values by column
     */
    public function changeSong(string $uid, array $values): void
    {
        $this->keepHistory($uid, $values);
        $columns = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($values)));
        $this->db->run("UPDATE songs SET $columns WHERE uid = ?", [...array_values($values), $uid]);
    }

    /**
     * The plays of a song are found by its name. When the name changes, the ones that it has stay with it.
     *
     * @param array<string, scalar|null> $new values by column
     */
    private function keepHistory(string $uid, array $new): void
    {
        $old = $this->db->rows('SELECT id, title, artist_tag, album_artist_tag, album_tag FROM songs WHERE uid = ?', [$uid])[0]
            ?? null;
        if ($old !== null && array_diff_assoc(array_intersect_key($new, $old), $old)) {
            foreach (['heard', 'lastfm_loved'] as $table) {
                $this->db->run("UPDATE $table SET pinned = ? WHERE song_id = ?", [$uid, $old['id']]);
            }
        }
    }

    /**
     * Albums and artists that have another name now, with all their songs: they stay the same row, with
     * their images and their data. Called before saveBuild().
     *
     * @param array<int, array<string, mixed>> $songs of LibraryBuilder, by ID
     * @return array<string, array<string, string>> new key by old key, for albums and artists
     */
    public function followNames(array $songs): array
    {
        $rows = $this->db->rows(
            'SELECT s.id, b.key AS album_key, o.key AS album_artist_key, a.key AS artist_key FROM songs s
             JOIN albums b ON b.id = s.album_id JOIN artists o ON o.id = b.artist_id JOIN artists a ON a.id = s.artist_id
             WHERE s.path IS NOT NULL'
        );
        $renamed = [];
        foreach (['albums' => ['album_key'], 'artists' => ['album_artist_key', 'artist_key']] as $table => $roles) {
            $now = $next = [];
            foreach ($songs as $song) {
                foreach ($roles as $role) {
                    $now[$song[$role]] = true;
                }
            }
            foreach ($rows as $row) {
                foreach ($roles as $role) {
                    if (!isset($now[$row[$role]])) {
                        $next[$row[$role]][$songs[$row['id']][$role] ?? ''] = true;
                    }
                }
            }
            $renamed[$table] = [];
            foreach ($next as $old => $keys) {
                $new = (string) array_key_first($keys);
                if (count($keys) > 1 || $new === '') {
                    continue;
                }
                $renamed[$table][(string) $old] = $new;
                // A row that nothing uses can have that name since before: they change places.
                $other = $this->db->rows("SELECT id, path FROM $table WHERE key = ?", [$new])[0] ?? null;
                if ($other !== null && $other['path'] === null) {
                    $this->db->run("UPDATE $table SET key = ? WHERE id = ?", ["\0", $other['id']]);
                    $this->db->run("UPDATE $table SET key = ? WHERE key = ?", [$new, (string) $old]);
                    $this->db->run("UPDATE $table SET key = ? WHERE id = ?", [(string) $old, $other['id']]);
                } elseif ($other === null) {
                    $this->db->run("UPDATE $table SET key = ? WHERE key = ?", [$new, (string) $old]);
                }
            }
        }
        return $renamed;
    }

    /** @param list<string> $uids */
    public function removeSongs(array $uids, int $now): void
    {
        foreach ($uids as $uid) {
            $this->db->run(
                'UPDATE songs SET persistent_id = NULL, sent = NULL, removed_at = COALESCE(removed_at, ?) WHERE uid = ?',
                [$now, $uid]
            );
            $this->db->run('DELETE FROM playlist_items WHERE song_id = (SELECT id FROM songs WHERE uid = ?)', [$uid]);
        }
    }

    public function isEmpty(): bool
    {
        return !$this->db->value('SELECT 1 FROM songs WHERE removed_at IS NULL LIMIT 1');
    }

    /** @return iterable<array<string, mixed>> songs in the library now, with what LibraryBuilder needs */
    public function songs(): iterable
    {
        return $this->db->each(
            'SELECT id, uid, persistent_id, title, artist_tag, album_artist_tag, album_tag, genre_tag, grouping_tag,
                 language_tag, year, original_year, track, disc, label, catalog_number, release_country, copyright,
                 has_cover, play_count, added_at, loved, album_loved, compilation
             FROM songs WHERE removed_at IS NULL ORDER BY id'
        );
    }

    /** @param array<string, scalar|null> $artist key, name, sort and any secondary data */
    public function saveArtist(array $artist): void
    {
        $this->db->upsert('artists', $artist, ['key']);
    }

    /** @param array<string, scalar|null> $album key, title, sort and any secondary data */
    public function saveAlbum(array $album): void
    {
        $this->db->upsert('albums', $album, ['key']);
    }

    /** @param array<string, list<string>> $credits artist keys by key of the joint credit */
    public function replaceCredits(array $credits): void
    {
        $this->db->run('DELETE FROM artist_members');
        foreach ($credits as $joint => $members) {
            foreach ($members as $position => $member) {
                $this->db->run(
                    'INSERT OR IGNORE INTO artist_members (joint_id, member_id, position)
                     SELECT j.id, m.id, ? FROM artists j, artists m WHERE j.key = ? AND m.key = ?',
                    [$position, (string) $joint, $member]
                );
            }
        }
    }

    /** @return array<string, array<string, string>> artist names by key, by key of the joint credit */
    public function credits(): array
    {
        $credits = [];
        $rows = $this->db->rows(
            'SELECT j.key AS joint, m.key, m.name FROM artist_members c
             JOIN artists j ON j.id = c.joint_id JOIN artists m ON m.id = c.member_id
             ORDER BY c.joint_id, c.position'
        );
        foreach ($rows as $row) {
            $credits[$row['joint']][$row['key']] = $row['name'];
        }
        return $credits;
    }

    /** @return array<string, string> address by artist key */
    public function artistPaths(): array
    {
        return $this->db->pairs('SELECT key, path FROM artists WHERE path IS NOT NULL');
    }

    /** @return array<string, string> country by artist key */
    public function countries(): array
    {
        return $this->db->pairs(
            'SELECT key, COALESCE(own_country, country) FROM artists WHERE COALESCE(own_country, country) IS NOT NULL'
        );
    }

    /**
     * What Discogs has of an album. Without the large file of Discogs less is read, and what was already
     * known of the same record stays.
     *
     * @param array<string, mixed>|null $found
     * @return array<string, mixed>|null
     */
    public function completeDiscogs(string $key, ?array $found): ?array
    {
        $json = isset($found['master_id'])
            ? $this->db->value('SELECT found FROM albums WHERE key = ?', [$key]) : null;
        $old = $json ? json_decode($json, true, 16, JSON_THROW_ON_ERROR) : [];
        return ($old['master_id'] ?? null) === ($found['master_id'] ?? null)
            ? array_filter($found ?? [], static fn (mixed $v): bool => $v !== null) + $old ?: null
            : $found;
    }

    /** Whether the import found the release of an album, which is only in the complete reading of Discogs. */
    public function hasRelease(string $key): bool
    {
        return (bool) $this->db->value(
            "SELECT 1 FROM albums WHERE key = ? AND found_status IN ('auto', 'tag') AND json_extract(found, '$.release_id') > 0",
            [$key]
        );
    }

    /** Completes a record chosen in the panel, of which only the number was known. */
    public function completeChoice(string $key, string $discogs): void
    {
        $this->db->run(
            "UPDATE albums SET discogs = json_patch(discogs, ?1) WHERE key = ?2 AND chosen = 1 AND discogs IS NOT NULL
                 AND (json_extract(discogs, '$.master_id') = json_extract(?1, '$.master_id')
                      OR json_extract(discogs, '$.release_id') = json_extract(?1, '$.release_id'))",
            [$discogs, $key]
        );
    }

    /** Shows what the import found, except on the albums with a choice of the panel. */
    public function applyDiscogs(): void
    {
        $this->db->run('UPDATE albums SET discogs_status = found_status, discogs = found WHERE chosen = 0');
    }

    /** @param array<string, scalar|null> $master */
    public function saveDiscogsMaster(array $master): void
    {
        $this->db->upsert('discogs_masters', $master, ['id']);
    }

    /** @return array<string, int> original year by album key */
    public function discogsYears(): array
    {
        $years = [];
        foreach ($this->db->pairs('SELECT key, discogs FROM albums WHERE discogs IS NOT NULL') as $key => $json) {
            $years[$key] = json_decode($json, true, 64, JSON_THROW_ON_ERROR)['original_year'] ?? null;
        }
        return array_filter($years);
    }

    /** @param array{url: ?string, score: ?float, checked_at: ?int} $link */
    public function saveSongLink(string $uid, string $service, array $link): void
    {
        $id = $this->db->value('SELECT id FROM songs WHERE uid = ?', [$uid]);
        if ($id !== false) {
            $this->db->upsert('song_links', ['song_id' => $id, 'service' => $service] + $link, ['song_id', 'service']);
        }
    }

    /** @param array{url: ?string, score: ?float, checked_at: ?int} $link */
    public function saveAlbumLink(string $key, string $service, array $link): void
    {
        $id = $this->db->value('SELECT id FROM albums WHERE key = ?', [$key]);
        if ($id !== false) {
            $row = ['album_id' => $id, 'service' => $service] + $link;
            $this->db->upsert('album_links', $row, ['album_id', 'service']);
        }
    }

    /**
     * Saves the stations of an import. The values of the panel stay, and so do its own stations.
     *
     * @param list<array<string, scalar|null>> $stations with uid
     */
    public function replaceStations(array $stations): void
    {
        $added = array_column($this->db->rows('SELECT uid FROM stations WHERE imported IS NULL'), 'uid');
        $this->deleteMissing('stations', [...array_column($stations, 'uid'), ...$added]);
        foreach ($stations as $position => $station) {
            $uid = $station['uid'];
            unset($station['uid']);
            $own = $this->db->value('SELECT own FROM stations WHERE uid = ?', [$uid]);
            $this->saveStation($uid, $station, $own ? json_decode($own, true, 8, JSON_THROW_ON_ERROR) : [], $position);
        }
        $this->db->run('UPDATE stations SET sent = NULL');
    }

    /**
     * @param array<string, scalar|null>|null $imported null when it was added in the panel
     * @param array<string, scalar|null> $own values that go before the imported ones
     */
    public function saveStation(string $uid, ?array $imported, array $own, int $position): void
    {
        $json = static fn (array $values): string => json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // Without genres is a choice of the owner, and the other fields follow the imported ones when they are empty.
        $filled = array_filter(
            $own,
            static fn (mixed $value, string $field): bool => $value !== null && ($value !== '' || $field === 'genre'),
            ARRAY_FILTER_USE_BOTH
        );
        $this->db->upsert('stations', [
            'uid' => $uid, 'imported' => $imported === null ? null : $json($imported),
            'own' => $own ? $json($own) : null, 'position' => $position,
        ] + $filled + ($imported ?? []) + array_fill_keys(self::STATION_FIELDS, null), ['uid']);
    }

    /** @param array<string, string|null> $values that go before the ones of Music, unless they are the same */
    public function changeStation(string $uid, array $values): void
    {
        $station = $this->db->rows('SELECT imported, own, position FROM stations WHERE uid = ?', [$uid])[0] ?? null;
        if ($station === null) {
            return;
        }
        $imported = json_decode($station['imported'] ?? 'null', true, 8, JSON_THROW_ON_ERROR);
        $own = json_decode($station['own'] ?? '[]', true, 8, JSON_THROW_ON_ERROR);
        $own = array_filter(
            array_replace($own, $values),
            static fn (mixed $value, string $field): bool => !in_array($value, [null, $field === 'genre' ? null : '', $imported[$field] ?? ''], true),
            ARRAY_FILTER_USE_BOTH
        );
        $this->saveStation($uid, $imported, $own, $station['position']);
    }

    /**
     * Saves what the agent knows of a station: the fields that it does not send stay.
     *
     * @param array<string, scalar|null> $values
     */
    public function updateStation(string $uid, array $values, ?string $sent): void
    {
        $old = $this->db->rows('SELECT imported, own, position, sent FROM stations WHERE uid = ?', [$uid])[0] ?? null;
        $decode = static fn (?string $json): array => json_decode($json ?? '[]', true, 8, JSON_THROW_ON_ERROR);
        $imported = $decode($old['imported'] ?? null);
        $own = $decode($old['own'] ?? null);
        if ($old !== null && $old['sent'] === null) {
            // What a package said goes before Music, as if it had been written in the panel.
            $own += array_filter(
                array_diff_assoc(array_intersect_key($imported, $values), $values),
                static fn (mixed $value): bool => $value !== null && $value !== ''
            );
        }
        $this->saveStation(
            $uid,
            $values + $imported + ['enabled' => 1],
            $own,
            $old['position'] ?? 1 + (int) $this->db->value('SELECT MAX(position) FROM stations')
        );
        $this->db->run('UPDATE stations SET sent = ? WHERE uid = ?', [$sent, $uid]);
    }

    /** @param array<string, mixed> $values loved, when Music has said it */
    public function loveStation(string $uid, array $values): void
    {
        if (isset($values['loved'])) {
            $this->db->run('UPDATE stations SET loved = ? WHERE uid = ?', [(int) $values['loved'], $uid]);
        }
    }

    /**
     * A station of the panel is in Music now, with that persistent ID. Its page, its image and its time stay, and
     * Music gets the plays that it had here.
     */
    public function moveStationToMusic(string $uid, string $pid): void
    {
        $station = $this->db->rows('SELECT * FROM stations WHERE uid = ? AND imported IS NULL', [$uid])[0] ?? null;
        if ($station === null) {
            return;
        }
        // Music can have said it before the order was answered.
        $this->db->run('DELETE FROM stations WHERE uid = ?', [$pid]);
        $this->db->run("DELETE FROM urls WHERE key = ?", [LibraryBuilder::STATION . $pid]);
        $imported = ['name' => $station['name'], 'stream' => $station['stream'], 'enabled' => 1];
        $this->db->run('UPDATE stations SET uid = ?, imported = ?, sent = NULL WHERE uid = ?', [
            $pid, json_encode($imported, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $uid,
        ]);
        $this->db->run('UPDATE urls SET key = ? WHERE key = ?', [LibraryBuilder::STATION . $pid, LibraryBuilder::STATION . $uid]);
        $this->db->run('UPDATE orders SET uid = ? WHERE uid = ?', [$pid, $uid]);
        $this->db->run(
            "INSERT INTO plays_for_music (kind, uid, at) SELECT 'station', ?, at FROM station_time WHERE station = ? AND seconds >= ? ORDER BY at",
            [$pid, $uid, PlayerStore::STATION_PLAY]
        );
        $this->db->run('UPDATE OR REPLACE station_time SET station = ? WHERE station = ?', [$pid, $uid]);
    }

    /** @param array<string, mixed> $values play_count and last_played_at, when Music has said them */
    public function countStation(string $uid, array $values): void
    {
        if (isset($values['play_count'])) {
            $values = (new PlayerStore($this->db))->complete('station', $uid, $values);
            $this->db->run(
                'UPDATE stations SET play_count = ?, music_count = ?, music_most = ?, last_played_at = ? WHERE uid = ?',
                [$values['play_count'], $values['music_count'], $values['music_most'], $values['last_played_at'], $uid]
            );
        }
    }

    /**
     * Saves for how long a station has played since a moment. What plays and is not one of the stations is left out.
     *
     * @param string $stream finds the station when its ID does not
     */
    public function addStationTime(string $uid, string $stream, int $at, int $seconds): void
    {
        $this->db->run(
            "INSERT INTO station_time (station, at, seconds)
             SELECT uid, ?3, ?4 FROM stations WHERE uid = ?1 OR (?2 <> '' AND stream = ?2) ORDER BY uid = ?1 DESC LIMIT 1
             ON CONFLICT (station, at) DO UPDATE SET seconds = MAX(seconds, excluded.seconds)",
            [$uid, $stream, $at, $seconds]
        );
    }

    /** @param list<string> $uids */
    public function removeStations(array $uids): void
    {
        foreach ($uids as $uid) {
            $this->db->run('DELETE FROM stations WHERE uid = ? AND imported IS NOT NULL', [$uid]);
        }
    }

    public function deleteStation(string $uid): void
    {
        $this->db->run('DELETE FROM stations WHERE uid = ?', [$uid]);
    }

    /** @return list<array<string, mixed>> as they arrived: the first one keeps the address of its name */
    public function stations(): array
    {
        return $this->db->rows('SELECT * FROM stations ORDER BY position');
    }

    /**
     * @param list<array<string, scalar|null>> $playlists
     * @param array<string, list<string>> $items IDs of songs and stations by playlist ID
     */
    public function replacePlaylists(array $playlists, array $items): void
    {
        // The ones written in the panel stay as they are.
        $edited = array_column($this->db->rows('SELECT uid FROM playlists WHERE edited = 1'), 'uid');
        $this->deleteMissing('playlists', [...array_column($playlists, 'uid'), ...$edited]);
        foreach ($playlists as $playlist) {
            if (!in_array($playlist['uid'], $edited, true)) {
                $this->db->upsert('playlists', $playlist, ['uid']);
            }
        }
        $this->db->run('DELETE FROM playlist_items');
        $this->addPlaylistItems($items);
    }

    /**
     * Saves only these playlists.
     *
     * @param list<array<string, scalar|null>> $playlists
     * @param array<string, list<string>> $items IDs of songs and stations by playlist ID
     */
    public function updatePlaylists(array $playlists, array $items): void
    {
        foreach ($playlists as $playlist) {
            // A description of a package that is not in Music stays, as if it had been written in the panel.
            $this->db->run(
                "UPDATE playlists SET own_description = description WHERE uid = ? AND sent IS NULL
                     AND own_description IS NULL AND description > '' AND ? = ''",
                [$playlist['uid'], $playlist['description'] ?? '']
            );
            $this->db->upsert('playlists', $playlist, ['uid']);
            $this->db->run(
                'DELETE FROM playlist_items WHERE playlist_id = (SELECT id FROM playlists WHERE uid = ?)',
                [$playlist['uid']]
            );
        }
        $this->addPlaylistItems($items);
    }

    /** @param list<string> $uids */
    public function removePlaylists(array $uids): void
    {
        foreach ($uids as $uid) {
            $this->db->run("DELETE FROM playlists WHERE uid = ? AND kind <> 'web'", [$uid]);
        }
    }

    /** @param array<string, list<string>> $items IDs of songs and stations by playlist ID */
    private function addPlaylistItems(array $items): void
    {
        if (!$items) {
            return;
        }
        $songs = $this->db->pairs('SELECT uid, id FROM songs WHERE removed_at IS NULL');
        $stations = $this->db->pairs('SELECT uid, id FROM stations');
        $ids = $this->db->pairs('SELECT uid, id FROM playlists');
        foreach ($items as $uid => $list) {
            foreach ($list as $position => $item) {
                if (isset($songs[$item]) || isset($stations[$item])) {
                    $this->addPlaylistItem($ids[$uid], $position, $songs[$item] ?? null, $stations[$item] ?? null);
                }
            }
        }
    }

    /** @param array<string, scalar|null> $values of a playlist of rules */
    public function savePlaylist(string $uid, array $values): void
    {
        $this->db->upsert('playlists', ['uid' => $uid, 'kind' => 'web', 'edited' => 1] + $values, ['uid']);
    }

    public function deletePlaylist(string $uid): void
    {
        $this->db->run('DELETE FROM playlists WHERE uid = ?', [$uid]);
    }

    /** @return iterable<array<string, mixed>> songs with what SmartPlaylist needs */
    public function songsForRules(): iterable
    {
        $terms = [];
        $sql = 'SELECT s.song_id, t.kind, t.name FROM song_terms s JOIN terms t ON t.id = s.term_id';
        foreach ($this->db->each($sql) as $row) {
            $terms[$row['song_id']][$row['kind']][] = $row['name'];
        }
        $sql = 'SELECT s.id, s.uid, s.album_id, a.name AS artist, s.sort, s.year, s.play_count, s.added_at, s.loved
             FROM songs s JOIN artists a ON a.id = s.artist_id WHERE s.path IS NOT NULL ORDER BY s.id';
        foreach ($this->db->each($sql) as $row) {
            yield $row + ['terms' => ($terms[$row['id']] ?? []) + ['genre' => [], 'grouping' => [], 'language' => []]];
        }
    }

    /** Forgets the changes of the panel, so that the next import brings everything back. The access stays. */
    public function forgetEdits(): void
    {
        foreach (
            [
                "DELETE FROM settings WHERE name LIKE 'names.own_%' OR name LIKE 'radios.%' OR name LIKE 'playlists.%'",
                'UPDATE settings SET edited = 0',
                'UPDATE artists SET own_country = NULL WHERE own_country IS NOT NULL',
                'UPDATE albums SET chosen = 0 WHERE chosen = 1',
                'DELETE FROM stations WHERE imported IS NULL',
                'UPDATE stations SET own = NULL, own_image = NULL',
                'UPDATE playlists SET own_description = NULL, own_image = NULL, edited = 0',
                "UPDATE orders SET state = 'cancelled' WHERE state IN ('waiting', 'failed')",
            ] as $sql
        ) {
            $this->db->run($sql);
        }
    }

    /** @return list<array<string, mixed>> */
    public function playlists(): array
    {
        return $this->db->rows('SELECT * FROM playlists ORDER BY id');
    }

    /**
     * Saves what LibraryBuilder worked out. Artists and albums that left the library keep their
     * secondary data, without an address.
     *
     * @param array<string, array<string, array<string, mixed>>> $terms by kind and key
     * @param array<string, array<string, mixed>> $artists by key
     * @param array<string, array<string, mixed>> $albums by key
     * @param array<int, array<string, mixed>> $songs by ID
     * @param array<int, string> $stations path by ID
     * @param array<int, array<string, mixed>> $playlists path and own songs by ID
     */
    public function saveBuild(
        array $terms,
        array $artists,
        array $albums,
        array $songs,
        array $stations,
        array $playlists
    ): void {
        $termIds = $this->saveTerms($terms);
        foreach ($artists as $artist) {
            $country = $artist['country'];
            $row = array_intersect_key($artist, array_flip(['key', 'name', 'sort', 'is_various', 'path']));
            $this->saveArtist($row + ['country_id' => $termIds['country'][$country ?? ''] ?? null]);
        }
        $artistIds = $this->db->pairs('SELECT key, id FROM artists');
        foreach ($albums as $album) {
            $album['artist_id'] = $artistIds[$album['artist_key']];
            unset($album['artist_key']);
            $this->saveAlbum($album);
        }
        $albumIds = $this->db->pairs('SELECT key, id FROM albums');
        $this->keepPaths('artists', array_map(static fn (array $a): int => $artistIds[$a['key']], $artists));
        $this->keepPaths('albums', array_map(static fn (array $a): int => $albumIds[$a['key']], $albums));
        $this->keepPaths('songs', array_keys($songs));
        $this->keepPaths('playlists', array_keys($playlists));
        $oldTerms = [];
        foreach ($this->db->each('SELECT song_id, term_id, position FROM song_terms') as $row) {
            $oldTerms[$row['song_id']][$row['term_id']] = $row['position'];
        }
        foreach ($songs as $id => $song) {
            $this->db->run(
                'UPDATE songs SET artist_id = ?1, album_id = ?2, title_key = ?3, sort = ?4, path = ?5
                 WHERE id = ?6 AND (artist_id, album_id, title_key, sort, path) IS NOT (?1, ?2, ?3, ?4, ?5)',
                [
                    $artistIds[$song['artist_key']], $albumIds[$song['album_key']],
                    $song['title_key'], $song['sort'], $song['path'], $id,
                ]
            );
            $songTerms = [];
            foreach ($song['terms'] as $kind => $names) {
                foreach ($names as $position => $name) {
                    $songTerms[$termIds[$kind][$name]] ??= $position;
                }
            }
            if ($songTerms != ($oldTerms[$id] ?? [])) {
                $this->db->run('DELETE FROM song_terms WHERE song_id = ?', [$id]);
                foreach ($songTerms as $term => $position) {
                    $this->db->run('INSERT INTO song_terms (song_id, term_id, position) VALUES (?, ?, ?)', [$id, $term, $position]);
                }
            }
            unset($oldTerms[$id]);
        }
        foreach (array_keys($oldTerms) as $id) {
            $this->db->run('DELETE FROM song_terms WHERE song_id = ?', [$id]);
        }
        $this->placeStations($stations);
        $oldItems = [];
        $rows = $this->db->each("SELECT playlist_id, position, song_id FROM playlist_items
             WHERE playlist_id IN (SELECT id FROM playlists WHERE kind = 'web') ORDER BY playlist_id, position");
        foreach ($rows as $row) {
            $oldItems[$row['playlist_id']][$row['position']] = $row['song_id'];
        }
        foreach ($playlists as $id => $playlist) {
            $this->db->run('UPDATE playlists SET path = ?1 WHERE id = ?2 AND path IS NOT ?1', [$playlist['path'], $id]);
            if (isset($playlist['songs']) && $playlist['songs'] !== ($oldItems[$id] ?? [])) {
                $this->db->run('DELETE FROM playlist_items WHERE playlist_id = ?', [$id]);
                foreach ($playlist['songs'] as $position => $song) {
                    $this->addPlaylistItem($id, $position, $song, null);
                }
            }
        }
    }

    /** @param array<int, string> $stations path by ID. The other ones have no page */
    public function placeStations(array $stations): void
    {
        $this->keepPaths('stations', array_keys($stations));
        foreach ($stations as $id => $path) {
            $this->db->run('UPDATE stations SET path = ?1 WHERE id = ?2 AND path IS NOT ?1', [$path, $id]);
        }
    }

    /** Takes the address away from what has none now. @param array<int|string, int> $ids of what still has one */
    private function keepPaths(string $table, array $ids): void
    {
        $this->db->run(
            "UPDATE $table SET path = NULL WHERE path IS NOT NULL AND id NOT IN (SELECT value FROM json_each(?))",
            [json_encode(array_values($ids), JSON_THROW_ON_ERROR)]
        );
    }

    /**
     * Works out the totals of songs, albums, artists and terms that the pages show. Only the ones that change
     * are written: on a busy server, writing takes much longer than working them out.
     */
    public function summarise(): void
    {
        $credited = 'WITH credited (artist_id, song_id, own) AS (SELECT artist_id, song_id, MAX(own) FROM (
                 SELECT b.artist_id, s.id AS song_id, 1 AS own FROM songs s JOIN albums b ON b.id = s.album_id WHERE s.path IS NOT NULL
                 UNION ALL SELECT s.artist_id, s.id, 0 FROM songs s WHERE s.path IS NOT NULL
                 UNION ALL SELECT m.member_id, s.id, 0 FROM songs s JOIN artist_members m ON m.joint_id = s.artist_id
                     WHERE s.path IS NOT NULL) GROUP BY artist_id, song_id)';
        $this->db->run("$credited DELETE FROM artist_songs WHERE (artist_id, song_id, own) NOT IN (SELECT * FROM credited)");
        $this->db->run("$credited INSERT OR IGNORE INTO artist_songs (artist_id, song_id, own) SELECT * FROM credited");
        $this->db->run(
            'WITH h AS (
                 SELECT h.song_id, COUNT(*) AS total, MAX(p.played_at) AS last
                 FROM plays p JOIN heard h ON h.id = p.heard_id
                 WHERE p.duplicate = 0 AND h.song_id IS NOT NULL GROUP BY h.song_id)
             UPDATE songs SET scrobbles = n.total, heard_at = n.last, plays = MAX(play_count, n.total)
             FROM (SELECT s.id, COALESCE(h.total, 0) AS total,
                     NULLIF(MAX(COALESCE(h.last, 0), COALESCE(s.last_played_at, 0)), 0) AS last
                 FROM songs s LEFT JOIN h ON h.song_id = s.id) AS n
             WHERE n.id = songs.id AND (songs.scrobbles, songs.heard_at, songs.plays)
                 IS NOT (n.total, n.last, MAX(play_count, n.total))'
        );
        $count = 'COUNT(s.id) AS songs, COALESCE(SUM(s.plays), 0) AS plays, MAX(s.heard_at) AS heard_at';
        $totals = [
            'albums' => ['length', "SELECT x.id, $count, COALESCE(SUM(s.length), 0) AS length
                 FROM albums x LEFT JOIN songs s ON s.album_id = x.id AND s.path IS NOT NULL GROUP BY x.id"],
            'artists' => ['albums', "SELECT x.id, $count,
                     (SELECT COUNT(*) FROM albums b WHERE b.artist_id = x.id AND b.path IS NOT NULL) AS albums
                 FROM artists x LEFT JOIN artist_songs l ON l.artist_id = x.id LEFT JOIN songs s ON s.id = l.song_id GROUP BY x.id"],
            'terms' => ['length', "SELECT x.id, $count, COALESCE(SUM(s.length), 0) AS length
                 FROM terms x LEFT JOIN song_terms l ON l.term_id = x.id
                 LEFT JOIN songs s ON s.id = l.song_id AND s.path IS NOT NULL GROUP BY x.id"],
        ];
        foreach ($totals as $table => [$last, $sql]) {
            $this->db->run(
                "UPDATE $table SET songs = n.songs, plays = n.plays, heard_at = n.heard_at, $last = n.$last FROM ($sql) AS n
                 WHERE n.id = $table.id AND ($table.songs, $table.plays, $table.heard_at, $table.$last)
                     IS NOT (n.songs, n.plays, n.heard_at, n.$last)"
            );
        }
    }

    /** @return array<string, int> totals of the library, for reports and tests */
    public function totals(): array
    {
        $totals = [];
        foreach (['songs', 'albums', 'artists', 'playlists', 'stations'] as $table) {
            $totals[$table] = (int) $this->db->value("SELECT COUNT(*) FROM $table WHERE path IS NOT NULL");
        }
        foreach ($this->db->pairs('SELECT kind, COUNT(*) FROM terms GROUP BY kind') as $kind => $count) {
            $totals[$kind] = $count;
        }
        $totals['plays'] = (int) $this->db->value('SELECT COUNT(*) FROM plays WHERE duplicate = 0');
        $totals['plays_matched'] = (int) $this->db->value(
            'SELECT COUNT(*) FROM plays p JOIN heard h ON h.id = p.heard_id
             WHERE p.duplicate = 0 AND h.song_id IS NOT NULL'
        );
        return $totals;
    }

    /**
     * @param array<string, array<string, array<string, mixed>>> $terms
     * @return array<string, array<string, int>> term ID by kind and any of its spellings
     */
    private function saveTerms(array $terms): array
    {
        $ids = [];
        $known = $this->db->pairs("SELECT kind || ':' || key, id FROM terms");
        foreach ($terms as $kind => $list) {
            foreach ($list as $key => $term) {
                $spellings = $term['spellings'];
                unset($term['spellings'], $known["$kind:$key"]);
                $this->db->upsert('terms', $term, ['kind', 'key']);
                $id = (int) $this->db->value('SELECT id FROM terms WHERE kind = ? AND key = ?', [$kind, (string) $key]);
                foreach ($spellings as $name) {
                    $ids[$kind][$name] = $id;
                }
            }
        }
        foreach ($known as $id) {
            $this->db->run('DELETE FROM terms WHERE id = ?', [$id]);
        }
        return $ids;
    }

    private function addPlaylistItem(int $playlist, int $position, ?int $song, ?int $station): void
    {
        $this->db->run(
            'INSERT INTO playlist_items (playlist_id, position, song_id, station_id) VALUES (?, ?, ?, ?)',
            [$playlist, $position, $song, $station]
        );
    }

    /** @param list<string> $uids */
    private function deleteMissing(string $table, array $uids): void
    {
        foreach (array_diff(array_column($this->db->rows("SELECT uid FROM $table"), 'uid'), $uids) as $uid) {
            $this->db->run("DELETE FROM $table WHERE uid = ?", [$uid]);
        }
    }
}
