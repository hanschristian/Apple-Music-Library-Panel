<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

final class HistoryStore
{
    /** Seconds between a play noted on the Mac and the same play in Last.fm. */
    private const WINDOW = 900;

    /** @var array<string, int> */
    private array $heard = [];

    public function __construct(private readonly Db $db)
    {
    }

    /**
     * Adds a play. The same one is never added twice.
     *
     * @param string $source lastfm, or music for what was played on the Mac or with the player of the website
     * @param int|null $song its row, when it is known. If not, match() looks for it
     * @return bool whether it is new
     */
    public function addPlay(
        int $playedAt,
        string $artist,
        string $title,
        string $album,
        string $source,
        string $songUid = '',
        ?int $song = null,
    ): bool {
        $heard = [$artist, $title, $album, $songUid];
        $id = $this->heard[implode("\x1f", $heard)] ??= $this->heardId($heard);
        if ($song !== null) {
            $this->db->run('UPDATE heard SET song_id = ?1 WHERE id = ?2 AND song_id IS NOT ?1', [$song, $id]);
        }
        return $this->db->run(
            'INSERT OR IGNORE INTO plays (played_at, heard_id, source) VALUES (?, ?, ?)',
            [$playedAt, $id, $source]
        )->rowCount() > 0;
    }

    public function addLoved(string $key, string $artist, string $title, ?int $lovedAt): void
    {
        $this->db->run(
            'INSERT OR IGNORE INTO lastfm_loved (key, artist, title, loved_at) VALUES (?, ?, ?, ?)',
            [$key, $artist, $title, $lovedAt]
        );
    }

    /**
     * Matches every play and loved song to the library again.
     *
     * @param callable(string, string, string): ?int $find
     */
    public function match(callable $find): void
    {
        $songs = $this->db->pairs('SELECT uid, id FROM songs WHERE removed_at IS NULL');
        $this->heard = $changes = [];
        foreach ($this->db->each('SELECT * FROM heard') as $row) {
            $id = $songs[$row['song_uid']] ?? $songs[$row['pinned'] ?? ''] ?? $find($row['artist'], $row['title'], $row['album']);
            if ($id !== $row['song_id']) {
                $changes[$row['id']] = $id;
            }
        }
        foreach ($changes as $heard => $id) {
            $this->db->run('UPDATE heard SET song_id = ? WHERE id = ?', [$id, $heard]);
        }
        foreach ($this->db->rows('SELECT id, artist, title, pinned, song_id FROM lastfm_loved') as $row) {
            $id = $songs[$row['pinned'] ?? ''] ?? $find($row['artist'], $row['title'], '');
            if ($id !== $row['song_id']) {
                $this->db->run('UPDATE lastfm_loved SET song_id = ? WHERE id = ?', [$id, $row['id']]);
            }
        }
        $this->markDuplicates();
    }

    /** A play noted on the Mac is set aside when Last.fm has it too, even if that export arrives later. */
    private function markDuplicates(): void
    {
        $times = $duplicates = [];
        $rows = $this->db->rows(
            "SELECT p.id, p.played_at, p.source, h.song_id
             FROM plays p JOIN heard h ON h.id = p.heard_id
             WHERE h.song_id IN (
                 SELECT h2.song_id FROM plays p2 JOIN heard h2 ON h2.id = p2.heard_id WHERE p2.source = 'music')
             ORDER BY p.source, p.played_at"
        );
        foreach ($rows as $row) {
            $same = array_filter(
                $row['source'] === 'music' ? $times[$row['song_id']] ?? [] : [],
                static fn (int $time): bool => abs($time - $row['played_at']) <= self::WINDOW
            );
            if ($same) {
                $duplicates[] = $row['id'];
            } else {
                $times[$row['song_id']][] = $row['played_at'];
            }
        }
        $before = array_column($this->db->rows('SELECT id FROM plays WHERE duplicate = 1'), 'id');
        foreach ([array_diff($before, $duplicates), array_diff($duplicates, $before)] as $value => $ids) {
            foreach ($ids as $id) {
                $this->db->run('UPDATE plays SET duplicate = ? WHERE id = ?', [$value, $id]);
            }
        }
    }

    /** @param list<string> $heard */
    private function heardId(array $heard): int
    {
        $this->db->run('INSERT OR IGNORE INTO heard (artist, title, album, song_uid) VALUES (?, ?, ?, ?)', $heard);
        return (int) $this->db->value(
            'SELECT id FROM heard WHERE artist = ? AND title = ? AND album = ? AND song_uid = ?',
            $heard
        );
    }
}
