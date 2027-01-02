<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\Terms;
use MusicLibrary\Sync\Text;

/**
 * What the Mac is asked to change in Music: songs, playlists, folders and radio stations (docs/corrections.md).
 *
 * A correction is seen on the website at once. It goes before what the agent sends until the agent says
 * that the file has it: from then on, the file has the last word again.
 */
final class OrderStore
{
    /** Columns of songs by the name of the field, which is the one of docs/import-format.md. */
    public const COLUMNS = [
        'title' => 'title', 'artist' => 'artist_tag', 'album_artist' => 'album_artist_tag', 'album' => 'album_tag',
        'genre' => 'genre_tag', 'grouping' => 'grouping_tag', 'language' => 'language_tag', 'year' => 'year',
        'original_year' => 'original_year', 'track' => 'track', 'track_total' => 'track_total', 'disc' => 'disc',
        'disc_total' => 'disc_total', 'composer' => 'composer', 'lyricist' => 'lyricist', 'conductor' => 'conductor',
        'remixer' => 'remixer', 'work' => 'work', 'label' => 'label', 'catalog_number' => 'catalog_number',
        'release_country' => 'release_country', 'copyright' => 'copyright', 'isrc' => 'isrc', 'bpm' => 'bpm',
        'musical_key' => 'musical_key', 'comments' => 'comments', 'lyrics' => 'lyrics', 'rating' => 'rating',
        'loved' => 'loved', 'album_loved' => 'album_loved',
    ];

    /** Fields that a song cannot be without. */
    public const REQUIRED = ['title', 'artist', 'album_artist', 'album'];

    /** The same for a playlist or a folder. */
    public const LIST_COLUMNS = ['name' => 'name', 'description' => 'description', 'folder' => 'parent_uid'];

    /** Fields of a station that go to Music. The ones that it does not have go in its comments. */
    public const STATION_FIELDS = ['name', 'genre', 'description', ...self::IN_COMMENTS];

    private const IN_COMMENTS = ['city', 'country', 'language', 'website'];

    private const SWITCHES = ['loved', 'album_loved'];

    /** Order that makes in Music a station that was added in the panel. */
    public const NEW_STATION = 'station-new';

    /** Orders that change what there was before. The others make something new. */
    private const CORRECTIONS = ['song', 'list', 'station'];

    public function __construct(private readonly Db $db)
    {
    }

    // Songs to correct

    /**
     * @param int|null $limit null: all of them
     * @return list<array<string, mixed>> id, uid and the fields of COLUMNS, with the tags as they are in the file
     */
    public function songs(Scope $scope, ?int $limit = null, int $offset = 0): array
    {
        $columns = '';
        foreach (self::COLUMNS as $field => $column) {
            $columns .= ", s.$column AS $field";
        }
        return $this->db->rows(
            "SELECT s.id, s.uid, s.path, b.path AS album_path,
                 (SELECT o.state FROM orders o WHERE o.uid = s.uid AND o.state IN ('waiting', 'failed')
                  ORDER BY o.id DESC LIMIT 1) AS state $columns
             FROM songs s JOIN albums b ON b.id = s.album_id
             JOIN artists a ON a.id = b.artist_id WHERE $scope->condition
             ORDER BY a.sort, b.year, b.sort, b.id, COALESCE(s.disc, 1), COALESCE(s.track, 999), s.sort, s.id LIMIT ? OFFSET ?",
            [...$scope->values, $limit ?? -1, $offset]
        );
    }

    /** @return iterable<array{id: int, text: string}> every song, with the texts where the panel looks for words */
    public function texts(): iterable
    {
        return $this->db->each(
            "SELECT id, title || ' ' || artist_tag || ' ' || album_artist_tag || ' ' || album_tag || ' '
                 || COALESCE(genre_tag, '') || ' ' || COALESCE(year, '') AS text
             FROM songs WHERE path IS NOT NULL"
        );
    }

    // Orders

    /**
     * Corrects songs on the website and asks the Mac to do the same.
     *
     * @param array<string, array<string, string|int|bool|null>> $changes new values by field, by ID (uid) of the song
     * @return int songs with something to change
     */
    public function correct(array $changes, int $now): int
    {
        return $this->db->transaction(function () use ($changes, $now): int {
            $batch = null;
            $count = 0;
            foreach ($changes as $uid => $new) {
                $song = $this->db->rows('SELECT * FROM songs WHERE uid = ? AND removed_at IS NULL', [$uid])[0] ?? null;
                if ($song === null) {
                    continue;
                }
                $old = [];
                foreach ($new as $field => $value) {
                    $was = $song[self::COLUMNS[$field]];
                    $was = in_array($field, self::SWITCHES, true) ? (bool) $was : $was;
                    if ($was === $value) {
                        unset($new[$field]);
                    } else {
                        $old[$field] = $was;
                    }
                }
                if ($new) {
                    $batch = $this->add($batch, 'song', $uid, $old, $new, $now);
                    $this->write('song', $uid, $new);
                    $count++;
                }
            }
            return $count;
        });
    }

    /** @param list<string> $songs IDs (uid), in order */
    public function makePlaylist(string $name, array $songs, int $now): void
    {
        $this->add(null, 'playlist', null, [], ['name' => $name, 'songs' => $songs], $now);
    }

    /**
     * Changes a playlist or a folder of Music, on the website at once and then in Music.
     *
     * @param array<string, string|null> $new values by field: name, description and folder
     */
    public function changeList(string $uid, array $new, int $now): bool
    {
        return $this->change('list', $uid, $new, $now);
    }

    /**
     * Asks the Mac to write in Music what has been changed of a station. The website already has it.
     *
     * @param array<string, mixed> $old the station
     * @param array<string, mixed> $new the same one, changed
     */
    public function changeStation(string $uid, array $old, array $new, int $now): void
    {
        $new = array_diff_assoc(array_intersect_key($new, array_flip(self::STATION_FIELDS)), $old);
        if ($new) {
            $this->add(null, 'station', $uid, array_intersect_key($old, $new), $new, $now);
        }
    }

    /** Marks a station as a favourite, or not, on the website at once and then in Music if it is there. */
    public function loveStation(string $uid, bool $isLoved, int $now): void
    {
        $station = $this->db->rows('SELECT imported, loved FROM stations WHERE uid = ?', [$uid])[0] ?? null;
        if ($station === null || (bool) $station['loved'] === $isLoved) {
            return;
        }
        if ($station['imported'] !== null) {
            $this->add(null, 'station', $uid, ['loved' => !$isLoved], ['loved' => $isLoved], $now);
        }
        $this->write('station', $uid, ['loved' => $isLoved]);
    }

    /** Asks the Mac to make in Music a station that was added in the panel. */
    public function makeStation(string $uid, string $name, int $now): void
    {
        if (!$this->isMaking($uid)) {
            $this->add(null, self::NEW_STATION, $uid, [], ['name' => $name], $now);
        }
    }

    public function isMaking(string $uid): bool
    {
        return (bool) $this->db->value(
            "SELECT EXISTS (SELECT 1 FROM orders WHERE kind = ? AND uid = ? AND state = 'waiting')",
            [self::NEW_STATION, $uid]
        );
    }

    /** @return array{code: string, message: string}|null why the Mac did not make the station the last time */
    public function makingProblem(string $uid): ?array
    {
        $last = $this->db->rows(
            'SELECT state, problem FROM orders WHERE kind = ? AND uid = ? ORDER BY id DESC LIMIT 1',
            [self::NEW_STATION, $uid]
        )[0] ?? null;
        return ($last['state'] ?? '') === 'failed' ? json_decode($last['problem'] ?? 'null', true) : null;
    }

    /** What Music gets of a new station: what the website has when the Mac asks. @return array<string, mixed> */
    private function newStation(string $uid): array
    {
        $station = $this->db->rows('SELECT * FROM stations WHERE uid = ?', [$uid])[0] ?? [];
        $fields = array_filter(
            array_intersect_key($station, array_flip([...self::STATION_FIELDS, 'stream'])),
            static fn (?string $value): bool => $value !== null && $value !== ''
        );
        return $this->forMusic($uid, $fields) + (($station['loved'] ?? 0) ? ['loved' => true] : []);
    }

    /**
     * Asks the Mac to write in Music all that the website has of some stations. Nothing changes on the website.
     *
     * @param list<array<string, mixed>> $stations
     */
    public function copyStations(array $stations, int $now): void
    {
        $this->db->transaction(function () use ($stations, $now): void {
            $batch = null;
            foreach ($stations as $station) {
                $new = array_filter(
                    array_intersect_key($station, array_flip(self::STATION_FIELDS)),
                    static fn (?string $value): bool => $value !== null && $value !== ''
                );
                $batch = $this->add($batch, 'station', $station['uid'], [], $new, $now);
            }
        });
    }

    /**
     * What Music gets of a station: the genres as in the songs, and in the comments what it has no field for.
     *
     * @param array<string, string|null> $new fields that change
     * @return array<string, string|null>
     */
    private function forMusic(string $uid, array $new): array
    {
        $values = array_diff_key($new, array_flip(self::IN_COMMENTS));
        if (isset($values['genre'])) {
            $genres = Terms::values($values['genre']);
            usort($genres, static fn (string $a, string $b): int => strcmp(Text::sortKey($a), Text::sortKey($b)));
            $values['genre'] = implode('/ ', $genres);
        }
        if (count($values) < count($new)) {
            $station = $this->values('station', $uid) ?: $new;
            $lines = [
                implode(', ', array_filter([$station['city'] ?? null, $station['country'] ?? null])),
                $station['language'] ?? null, $station['website'] ?? null,
            ];
            $values['comment'] = implode("\n", array_filter($lines));
        }
        return $values;
    }

    /** @param string|null $folder ID of the one that it is inside of */
    public function makeFolder(string $name, ?string $folder, int $now): void
    {
        $this->add(null, 'folder', null, [], ['name' => $name, 'folder' => $folder], $now);
    }

    /** @param array<string, string|null> $new */
    private function change(string $kind, string $uid, array $new, int $now): bool
    {
        $old = array_intersect_key($this->values($kind, $uid), $new);
        $new = array_filter($new, static fn (?string $v, string $k): bool => ($old[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        if (!$new) {
            return false;
        }
        $this->add(null, $kind, $uid, array_intersect_key($old, $new), $new, $now);
        $this->write($kind, $uid, $new);
        return true;
    }

    /**
     * Puts back what a batch changed. What the Mac has not done yet is only forgotten. A field that has been
     * corrected again since then stays.
     *
     * @return int things that change
     */
    public function undo(int $batch, int $now): int
    {
        return $this->db->transaction(function () use ($batch, $now): int {
            $count = 0;
            $next = null;
            foreach ($this->orders($batch) as $order) {
                if ($order['undone'] || $order['state'] === 'cancelled') {
                    continue;
                }
                if (in_array($order['kind'], self::CORRECTIONS, true)) {
                    $back = $this->stillThere($order);
                    if ($order['is_changed']) {
                        if ($back) {
                            $now_there = array_intersect_key($order['new'], $back);
                            $next = $this->add($next, $order['kind'], $order['uid'], $now_there, $back, $now);
                        }
                        $this->setUndone($order, $now);
                    } else {
                        $this->setState($order['id'], 'cancelled', null, $now);
                    }
                    $this->write($order['kind'], $order['uid'], $back);
                } elseif ($order['kind'] === self::NEW_STATION) {
                    // What is in Music already is deleted there.
                    if ($order['state'] === 'done') {
                        continue;
                    }
                    $this->setState($order['id'], 'cancelled', null, $now);
                } elseif ($order['kind'] !== 'playlist-removal') {
                    if (isset($order['old']['pid'])) {
                        $next = $this->add($next, 'playlist-removal', null, $order['new'], [
                            'name' => $order['new']['name'], 'pid' => $order['old']['pid'], 'kind' => $order['kind'],
                        ], $now);
                        $this->setUndone($order, $now);
                    } else {
                        $this->setState($order['id'], 'cancelled', null, $now);
                    }
                } else {
                    continue;
                }
                $count++;
            }
            return $count;
        });
    }

    /** Asks again for what could not be done. */
    public function retry(int $batch, int $now): int
    {
        return $this->db->run(
            "UPDATE orders SET state = 'waiting', problem = NULL, updated_at = ? WHERE batch = ? AND state = 'failed'",
            [$now, $batch]
        )->rowCount();
    }

    /** @return array<string, int> how many orders wait and how many have failed */
    public function counts(): array
    {
        return array_replace(
            ['waiting' => 0, 'failed' => 0],
            $this->db->pairs("SELECT state, COUNT(*) FROM orders WHERE state IN ('waiting', 'failed') GROUP BY state")
        );
    }

    public function countBatches(): int
    {
        return (int) $this->db->value('SELECT COUNT(DISTINCT batch) FROM orders');
    }

    /**
     * @param int $songs most orders of each batch
     * @return list<array<string, mixed>> the last batches first: id, kind, at, total, states, canUndo and orders
     */
    public function batches(int $limit, int $offset, int $songs): array
    {
        $rows = $this->db->rows(
            "SELECT batch AS id, MIN(kind) AS kind, MIN(created_at) AS at, COUNT(*) AS total,
                 SUM(state = 'waiting') AS waiting, SUM(state = 'done') AS done, SUM(state = 'failed') AS failed,
                 SUM(state = 'cancelled') AS cancelled,
                 SUM(kind <> 'playlist-removal' AND undone = 0 AND state <> 'cancelled' AND NOT (kind = 'station-new' AND state = 'done')) > 0 AS canUndo, MAX(undone) AS undone
             FROM orders GROUP BY batch ORDER BY batch DESC LIMIT ? OFFSET ?",
            [$limit, $offset]
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['orders'] = $this->orders($row['id'], $songs);
        }
        return $rows;
    }

    // For the agent

    /** @return list<array<string, mixed>> the oldest orders that wait, as docs/agent.md says */
    public function waiting(int $limit): array
    {
        return array_map(
            fn (array $row): array => [
                'id' => $row['id'], 'kind' => $row['kind'], 'uid' => $row['uid'],
                'values' => (object) match ($row['kind']) {
                    'station' => $this->forMusic($row['uid'], self::decode($row['new'])),
                    self::NEW_STATION => $this->newStation($row['uid']),
                    default => self::decode($row['new']),
                },
            ],
            $this->db->rows("SELECT id, kind, uid, new FROM orders WHERE state = 'waiting' ORDER BY id LIMIT ?", [$limit])
        );
    }

    /**
     * What the agent has done.
     *
     * @param array<string, mixed>|null $old what the file or Music had before
     * @param array{code: string, message: string}|null $problem null when it is done; with $old, something changed
     */
    public function answer(int $id, ?array $old, ?array $problem, int $now): void
    {
        $order = $this->db->rows("SELECT * FROM orders WHERE id = ? AND state = 'waiting'", [$id])[0] ?? null;
        if ($order === null) {
            // It was cancelled while the Mac was writing it: the old values are asked for again.
            $order = $this->db->rows("SELECT * FROM orders WHERE id = ? AND state = 'cancelled'", [$id])[0] ?? null;
            if ($order !== null && ($problem === null || $old)) {
                $this->reverse($order, $old, $now);
            }
            return;
        }
        if ($order['kind'] === self::NEW_STATION && $problem === null) {
            $this->joinStation($order['uid'], $old);
        }
        $known = self::decode($order['old']);
        $new = self::decode($order['new']);
        $found = in_array($order['kind'], self::CORRECTIONS, true) ? array_intersect_key($old ?? [], $new) : $old ?? [];
        // An order can fail in the middle: when it is undone, the Mac has to put back what it changed.
        $this->db->run('UPDATE orders SET old = ?, is_changed = MAX(is_changed, ?) WHERE id = ?', [
            // The website goes before Music in the stations: it is what an order is undone to.
            self::json($order['kind'] === 'station' ? $known : $found + $known), (int) ($problem === null || $found || ($order['kind'] === 'station' && $old)), $id,
        ]);
        $this->setState($id, $problem === null ? 'done' : 'failed', $problem, $now);
    }

    /** @param array<string, mixed>|null $made pid, the persistent ID that Music gave it */
    private function joinStation(string $uid, ?array $made): void
    {
        if (preg_match('/^[0-9A-F]{16}$/', (string) ($made['pid'] ?? ''))) {
            (new LibraryStore($this->db))->moveStationToMusic($uid, $made['pid']);
        }
    }

    /** @param array<string, mixed> $order @param array<string, mixed>|null $old */
    private function reverse(array $order, ?array $old, int $now): void
    {
        if ($order['kind'] === self::NEW_STATION) {
            // Music has it all the same.
            $this->joinStation($order['uid'], $old);
            return;
        }
        $new = self::decode($order['new']);
        if (in_array($order['kind'], self::CORRECTIONS, true)) {
            $back = ($order['kind'] === 'station' ? [] : array_intersect_key($old ?? [], $new)) + self::decode($order['old']);
            if (!$back) {
                return;
            }
            $this->add(null, $order['kind'], $order['uid'], $new, $back, $now);
        } elseif ($order['kind'] !== 'playlist-removal' && isset($old['pid'])) {
            $this->add(null, 'playlist-removal', null, $new, [
                'name' => $new['name'], 'pid' => $old['pid'], 'kind' => $order['kind'],
            ], $now);
        }
    }

    /**
     * Corrections that go before what the agent sends, because their files or Music do not have them yet.
     *
     * @param string $kind song or list
     * @return array<string, array<string, scalar|null>> values by column, by ID (uid)
     */
    public function pending(string $kind): array
    {
        $pending = [];
        $rows = $this->db->rows(
            "SELECT uid, new FROM orders WHERE kind = ? AND state IN ('waiting', 'failed') ORDER BY id",
            [$kind]
        );
        foreach ($rows as $row) {
            $new = self::decode($row['new']);
            $values = $kind === 'song' ? self::columns(self::known($new)) : self::listColumns($new);
            $pending[$row['uid']] = $values + ($pending[$row['uid']] ?? []);
        }
        return $pending;
    }

    /** Whether Music does not know yet that a station is a favourite, or that it is not. */
    public function isLoving(string $uid): bool
    {
        return (bool) $this->db->value(
            "SELECT EXISTS (SELECT 1 FROM orders WHERE kind = 'station' AND uid = ? AND state IN ('waiting', 'failed')
                 AND json_type(new, '$.loved') IS NOT NULL)",
            [$uid]
        );
    }

    /**
     * The old values of an order whose new ones are still on the website.
     *
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    private function stillThere(array $order): array
    {
        $values = $this->values($order['kind'], $order['uid']);
        return array_filter(
            $order['old'],
            static fn (string $field): bool => array_key_exists($field, $order['new'])
                && ($values[$field] ?? null) === $order['new'][$field],
            ARRAY_FILTER_USE_KEY
        );
    }

    /** @return array<string, mixed> what the website shows now, by field */
    private function values(string $kind, string $uid): array
    {
        $table = ['song' => 'songs', 'list' => 'playlists', 'station' => 'stations'][$kind];
        $columns = match ($kind) {
            'song' => self::COLUMNS,
            'list' => self::LIST_COLUMNS,
            default => array_combine([...self::STATION_FIELDS, 'loved'], [...self::STATION_FIELDS, 'loved']),
        };
        $row = $this->db->rows("SELECT * FROM $table WHERE uid = ?", [$uid])[0] ?? [];
        $values = $row ? array_map(static fn (string $column): mixed => $row[$column], $columns) : [];
        foreach (array_intersect(self::SWITCHES, array_keys($values)) as $field) {
            $values[$field] = (bool) $values[$field];
        }
        return $values;
    }

    /** @param array<string, mixed> $values by field */
    private function write(string $kind, string $uid, array $values): void
    {
        if ($kind === 'list') {
            foreach (self::listColumns($values) as $column => $value) {
                $this->db->run("UPDATE playlists SET $column = ? WHERE uid = ?", [$value, $uid]);
            }
            return;
        }
        if ($kind === 'station') {
            $library = new LibraryStore($this->db);
            $library->loveStation($uid, $values);
            unset($values['loved']);
            if ($values) {
                $library->changeStation($uid, $values);
            }
            return;
        }
        if (array_key_exists('album_artist', $values) && $values['album_artist'] === null) {
            $values['album_artist'] = $values['artist'] ?? $this->db->value('SELECT artist_tag FROM songs WHERE uid = ?', [$uid]);
        }
        $values = self::known($values);
        if ($values) {
            (new LibraryStore($this->db))->changeSong($uid, self::columns($values));
        }
    }

    /**
     * A file can be without a field that the website always has: then the website keeps the one that it shows.
     *
     * @param array<string, mixed> $values by field
     * @return array<string, mixed>
     */
    private static function known(array $values): array
    {
        return array_filter(
            $values,
            static fn (mixed $value, string $field): bool => $value !== null || !in_array($field, self::REQUIRED, true),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /** @return list<array<string, mixed>> with old, new and problem decoded, and the name of the song */
    private function orders(int $batch, int $limit = -1): array
    {
        $orders = $this->db->rows(
            "SELECT o.*, COALESCE(s.title, p.name, r.name) AS title, s.artist_tag AS artist,
                 COALESCE(s.path, p.path, r.path) AS path
             FROM orders o LEFT JOIN songs s ON o.kind = 'song' AND s.uid = o.uid
             LEFT JOIN playlists p ON o.kind = 'list' AND p.uid = o.uid
             LEFT JOIN stations r ON o.kind IN ('station', 'station-new') AND r.uid = o.uid
             WHERE o.batch = ? ORDER BY o.state <> 'failed', o.id LIMIT ?",
            [$batch, $limit]
        );
        foreach ($orders as $i => $order) {
            foreach (['old', 'new', 'problem'] as $name) {
                $orders[$i][$name] = $order[$name] === null ? null : self::decode($order[$name]);
            }
        }
        return $orders;
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @return int the batch
     */
    private function add(?int $batch, string $kind, ?string $uid, array $old, array $new, int $now): int
    {
        $this->db->run(
            'INSERT INTO orders (batch, kind, uid, old, new, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$batch ?? 0, $kind, $uid, self::json($old), self::json($new), $now, $now]
        );
        if ($batch === null) {
            $batch = (int) $this->db->value('SELECT last_insert_rowid()');
            $this->db->run('UPDATE orders SET batch = id WHERE id = ?', [$batch]);
        }
        return $batch;
    }

    /** @param array<string, mixed> $order what failed is not asked for any more */
    private function setUndone(array $order, int $now): void
    {
        $this->db->run('UPDATE orders SET undone = 1 WHERE id = ?', [$order['id']]);
        if ($order['state'] !== 'done') {
            $this->setState($order['id'], 'cancelled', null, $now);
        }
    }

    /** @param array<string, string>|null $problem */
    private function setState(int $id, string $state, ?array $problem, int $now): void
    {
        $this->db->run(
            'UPDATE orders SET state = ?, problem = ?, updated_at = ? WHERE id = ?',
            [$state, $problem === null ? null : self::json($problem), $now, $id]
        );
    }

    /** @param array<string, mixed> $values @return array<string, scalar|null> */
    private static function columns(array $values): array
    {
        $columns = [];
        foreach ($values as $field => $value) {
            $columns[self::COLUMNS[$field]] = in_array($field, self::SWITCHES, true) ? (int) $value : $value;
        }
        return $columns;
    }

    /** @param array<string, string|null> $values by field @return array<string, string|null> */
    private static function listColumns(array $values): array
    {
        $columns = [];
        foreach ($values as $field => $value) {
            $columns[self::LIST_COLUMNS[$field]] = $value;
        }
        return isset($columns['name']) ? $columns + ['sort' => Text::sortKey($columns['name'])] : $columns;
    }

    /** @return array<string, mixed> */
    private static function decode(string $json): array
    {
        return json_decode($json, true, 16, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $values */
    private static function json(array $values): string
    {
        return json_encode((object) $values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
