<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** Who can listen to the songs of the Mac, who is doing it, and which ones the Mac has to send. */
final class ListenStore
{
    /** Seconds after which nobody waits for a song any more. */
    private const PATIENCE = 60;

    public function __construct(private readonly Db $db)
    {
    }

    // Listeners

    /** @return list<array{id: int, name: string, key: string, created_at: int, seen_at: ?int}> */
    public function listeners(): array
    {
        return $this->db->rows('SELECT * FROM listeners ORDER BY name COLLATE NOCASE, id');
    }

    /** @return array{id: int, name: string, key: string, created_at: int, seen_at: ?int}|null */
    public function listener(int $id): ?array
    {
        return $this->db->rows('SELECT * FROM listeners WHERE id = ?', [$id])[0] ?? null;
    }

    public function add(string $name, int $now): void
    {
        $this->db->run('INSERT INTO listeners (name, key, created_at) VALUES (?, ?, ?)', [$name, self::key(), $now]);
    }

    /** The old code of a listener stops working. */
    public function renew(int $id): void
    {
        $this->db->run('UPDATE listeners SET key = ? WHERE id = ?', [self::key(), $id]);
    }

    public function remove(int $id): void
    {
        $this->db->run('DELETE FROM listeners WHERE id = ?', [$id]);
        $this->db->run('DELETE FROM listening WHERE who = ?', [(string) $id]);
    }

    public function seen(int $id, int $now): void
    {
        $this->db->run('UPDATE listeners SET seen_at = ? WHERE id = ?', [$now, $id]);
    }

    // Places

    /** How many other people are listening. */
    public function others(string $who, int $now): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM listening WHERE who <> ? AND until > ?', [$who, $now]);
    }

    /**
     * Gives a place to someone, or keeps the one they have. In one statement, so that two people cannot take the last one.
     *
     * @param int|null $limit of people at the same time. Null: this person always has a place
     */
    public function takePlace(string $who, int $until, ?int $limit, int $now): bool
    {
        return $this->db->run(
            'INSERT INTO listening (who, until)
             SELECT ?1, ?2 WHERE ?3 IS NULL OR (SELECT COUNT(*) FROM listening WHERE who <> ?1 AND until > ?4) < CAST(?3 AS INTEGER)
             ON CONFLICT (who) DO UPDATE SET until = excluded.until',
            [$who, $until, $limit, $now]
        )->rowCount() > 0;
    }

    // Songs to send

    public function ask(string $uid, int $now): void
    {
        $this->db->run('DELETE FROM song_requests WHERE asked_at < ?', [$now - self::PATIENCE]);
        $this->db->upsert('song_requests', ['song_uid' => $uid, 'asked_at' => $now, 'problem' => null], ['song_uid']);
    }

    /** @param string|null $problem null: it was sent */
    public function answer(string $uid, ?string $problem): void
    {
        $problem === null
            ? $this->db->run('DELETE FROM song_requests WHERE song_uid = ?', [$uid])
            : $this->db->run('UPDATE song_requests SET problem = ? WHERE song_uid = ?', [$problem, $uid]);
    }

    public function problem(string $uid): ?string
    {
        return $this->db->value('SELECT problem FROM song_requests WHERE song_uid = ?', [$uid]) ?: null;
    }

    /** @return list<array{id: string, persistent_id: ?string}> */
    public function requests(int $now): array
    {
        return $this->db->rows(
            'SELECT s.uid AS id, s.persistent_id FROM song_requests r JOIN songs s ON s.uid = r.song_uid
             WHERE r.problem IS NULL AND r.asked_at >= ? ORDER BY r.asked_at',
            [$now - self::PATIENCE]
        );
    }

    private static function key(): string
    {
        return bin2hex(random_bytes(16));
    }
}
