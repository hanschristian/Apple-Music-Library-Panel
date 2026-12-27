<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** The last comparisons with accounts of Last.fm, without the names of the accounts. */
final class ComparisonStore
{
    /** Seconds that an answer of Last.fm is used again, and that anything is kept. */
    private const FRESH = 600;
    private const KEPT = 3600;

    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, int>|null plays by artist, when that account was asked for a moment ago */
    public function recent(string $account, int $now): ?array
    {
        $artists = $this->db->value(
            'SELECT artists FROM comparisons WHERE account = ? AND created_at > ? AND artists IS NOT NULL ORDER BY id DESC LIMIT 1',
            [$account, $now - self::FRESH]
        );
        return $artists ? json_decode($artists, true) : null;
    }

    /** @param array<string, int>|null $artists null when there was no answer, or it is kept already */
    public function add(string $visitor, string $account, ?array $artists, int $now): void
    {
        $this->purge($now);
        $this->db->run('INSERT INTO comparisons (visitor, account, artists, created_at) VALUES (?, ?, ?, ?)', [
            $visitor, $account, $artists === null ? null : json_encode($artists, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT), $now,
        ]);
    }

    /** How many in the last hour: of a visitor, or of everybody. */
    public function count(int $now, ?string $visitor = null): int
    {
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM comparisons WHERE created_at > ?' . ($visitor === null ? '' : ' AND visitor = ?'),
            [$now - self::KEPT, ...($visitor === null ? [] : [$visitor])]
        );
    }

    public function purge(int $now): void
    {
        $this->db->run('DELETE FROM comparisons WHERE created_at <= ?', [$now - self::KEPT]);
    }
}
