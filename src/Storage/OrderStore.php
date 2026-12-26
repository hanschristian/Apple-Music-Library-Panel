<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * What the Mac is asked to change in Music: corrections of songs, and playlists (docs/corrections.md).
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

    private const SWITCHES = ['loved', 'album_loved'];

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
                 (SELECT o.state FROM orders o WHERE o.song_uid = s.uid AND o.state IN ('waiting', 'failed')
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
                    $this->write($uid, $new);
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
                if ($order['kind'] === 'song') {
                    $back = $this->stillThere($order);
                    if ($order['is_changed']) {
                        if ($back) {
                            $now_there = array_intersect_key($order['new'], $back);
                            $next = $this->add($next, 'song', $order['song_uid'], $now_there, $back, $now);
                        }
                        $this->setUndone($order, $now);
                    } else {
                        $this->setState($order['id'], 'cancelled', null, $now);
                    }
                    $this->write($order['song_uid'], $back);
                } elseif ($order['kind'] === 'playlist') {
                    if (isset($order['old']['pid'])) {
                        $next = $this->add($next, 'playlist-removal', null, $order['new'], [
                            'name' => $order['new']['name'], 'pid' => $order['old']['pid'],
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
                 SUM(kind <> 'playlist-removal' AND undone = 0 AND state <> 'cancelled') > 0 AS canUndo, MAX(undone) AS undone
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
            static fn (array $row): array => [
                'id' => $row['id'], 'kind' => $row['kind'], 'song' => $row['song_uid'],
                'values' => (object) self::decode($row['new']),
            ],
            $this->db->rows("SELECT id, kind, song_uid, new FROM orders WHERE state = 'waiting' ORDER BY id LIMIT ?", [$limit])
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
        $known = self::decode($order['old']);
        $new = self::decode($order['new']);
        $found = $order['kind'] === 'song' ? array_intersect_key($old ?? [], $new) : $old ?? [];
        // An order can fail in the middle: when it is undone, the Mac has to put back what it changed.
        $this->db->run('UPDATE orders SET old = ?, is_changed = MAX(is_changed, ?) WHERE id = ?', [
            self::json($found + $known), (int) ($problem === null || $found), $id,
        ]);
        $this->setState($id, $problem === null ? 'done' : 'failed', $problem, $now);
    }

    /** @param array<string, mixed> $order @param array<string, mixed>|null $old */
    private function reverse(array $order, ?array $old, int $now): void
    {
        $new = self::decode($order['new']);
        if ($order['kind'] === 'song') {
            $back = array_intersect_key($old ?? [], $new) + self::decode($order['old']);
            $this->add(null, 'song', $order['song_uid'], $new, $back, $now);
        } elseif ($order['kind'] === 'playlist' && isset($old['pid'])) {
            $this->add(null, 'playlist-removal', null, $new, ['name' => $new['name'], 'pid' => $old['pid']], $now);
        }
    }

    /**
     * Corrections that go before what the agent sends, because their files do not have them yet.
     *
     * @return array<string, array<string, scalar|null>> values by column, by ID (uid) of the song
     */
    public function pending(): array
    {
        $pending = [];
        $rows = $this->db->rows(
            "SELECT song_uid, new FROM orders WHERE kind = 'song' AND state IN ('waiting', 'failed') ORDER BY id"
        );
        foreach ($rows as $row) {
            $pending[$row['song_uid']] = self::columns(self::known(self::decode($row['new']))) + ($pending[$row['song_uid']] ?? []);
        }
        return $pending;
    }

    /**
     * The old values of an order whose new ones are still on the website.
     *
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    private function stillThere(array $order): array
    {
        $song = $this->db->rows('SELECT * FROM songs WHERE uid = ?', [$order['song_uid']])[0] ?? [];
        $new = self::columns($order['new']);
        return array_filter(
            $order['old'],
            static fn (string $field): bool => array_key_exists($field, $order['new'])
                && ($song[self::COLUMNS[$field]] ?? null) === $new[self::COLUMNS[$field]],
            ARRAY_FILTER_USE_KEY
        );
    }

    /** @param array<string, mixed> $values by field */
    private function write(string $uid, array $values): void
    {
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
            'SELECT o.*, s.title, s.artist_tag AS artist, s.path FROM orders o LEFT JOIN songs s ON s.uid = o.song_uid
             WHERE o.batch = ? ORDER BY o.state <> \'failed\', o.id LIMIT ?',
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
            'INSERT INTO orders (batch, kind, song_uid, old, new, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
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
