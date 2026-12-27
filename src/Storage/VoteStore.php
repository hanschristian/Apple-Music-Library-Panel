<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * Songs that the visitors want the owner to listen to.
 *
 * Nobody marks them as done: a vote ends when the song is played after it.
 */
final class VoteStore
{
    /** ID of the playlist of the most voted songs. The same one always, so its songs are replaced. */
    public const PLAYLIST = 'web:most-voted';

    /** Seconds that the code of a visitor is kept. */
    public const MEMORY = 2 * 86400;

    private const PLAYED = 'SELECT v.song_uid, v.created_at, s.id AS song_id, (
            SELECT MIN(p.played_at) FROM heard h JOIN plays p ON p.heard_id = h.id
            WHERE h.song_id = s.id AND p.played_at > v.created_at) AS played_at
        FROM votes v JOIN songs s ON s.uid = v.song_uid AND s.path IS NOT NULL';

    public function __construct(private readonly Db $db)
    {
    }

    public function canHave(string $song): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM songs WHERE uid = ? AND path IS NOT NULL', [$song]);
    }

    /** @return bool false when that visitor has already voted for it today */
    public function add(string $song, string $visitor, int $now): bool
    {
        $this->purge($now);
        return $this->db->run(
            'INSERT OR IGNORE INTO votes (song_uid, visitor, created_at) VALUES (?, ?, ?)',
            [$song, $visitor, $now]
        )->rowCount() > 0;
    }

    public function countOf(string $visitor): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM votes WHERE visitor = ?', [$visitor]);
    }

    /** @return list<array<string, mixed>> songs that wait, the most voted first, with their votes in value */
    public function waiting(CatalogStore $catalog, int $limit): array
    {
        return $this->songs($catalog, $this->db->rows(
            'SELECT song_id, COUNT(*) AS value FROM (' . self::PLAYED . ') WHERE played_at IS NULL
             GROUP BY song_id ORDER BY value DESC, MIN(created_at), song_id LIMIT ?',
            [$limit]
        ));
    }

    /** @return list<array<string, mixed>> songs played after their votes, the last one first, with the time of the play in value */
    public function played(CatalogStore $catalog, int $limit): array
    {
        return $this->songs($catalog, $this->db->rows(
            'SELECT song_id, MAX(played_at) AS value FROM (' . self::PLAYED . ') WHERE played_at IS NOT NULL
             GROUP BY song_id ORDER BY value DESC, song_id LIMIT ?',
            [$limit]
        ));
    }

    /** What changes with each vote, for the cache. */
    public function mark(): string
    {
        return implode('-', $this->db->rows('SELECT COUNT(*) AS total, MAX(id) AS last FROM votes')[0]);
    }

    /** @return list<array<string, mixed>> songs whose names have the words */
    public function find(string $words, CatalogStore $catalog, int $limit): array
    {
        return (new SearchStore($this->db))->find($words, $catalog, $limit)['song']['items'] ?? [];
    }

    /** Forgets the votes of a song. */
    public function remove(string $song): int
    {
        return $this->db->run('DELETE FROM votes WHERE song_uid = ?', [$song])->rowCount();
    }

    /** Forgets who voted. */
    public function purge(int $now): void
    {
        $this->db->run('UPDATE votes SET visitor = NULL WHERE visitor IS NOT NULL AND created_at < ?', [$now - self::MEMORY]);
    }

    /**
     * @param list<array{song_id: int, value: int}> $rows
     * @return list<array<string, mixed>>
     */
    private function songs(CatalogStore $catalog, array $rows): array
    {
        $songs = $catalog->songsById(array_column($rows, 'song_id'));
        return array_map(static fn (array $r): array => ['value' => $r['value']] + $songs[$r['song_id']], $rows);
    }
}
