<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** Reactions of the visitors to the songs and the albums. */
final class ReactionStore
{
    /** The only ones that there are, with their sign. */
    public const KINDS = ['love' => '❤️', 'dance' => '💃', 'moved' => '🥹', 'surprise' => '🤯'];

    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, int> how many of each kind a page has, also when it has none */
    public function of(string $page): array
    {
        $counts = $this->db->pairs(
            OwnStore::SAME_PAGE . ' SELECT kind, COUNT(*) FROM reactions WHERE page IN (SELECT key FROM same) GROUP BY kind',
            [$page]
        );
        return array_map(static fn (string $kind): int => $counts[$kind] ?? 0, array_combine(array_keys(self::KINDS), array_keys(self::KINDS)));
    }

    /** @return bool false when that visitor has already reacted like that to it today */
    public function add(string $page, string $kind, string $visitor, int $now): bool
    {
        $this->purge($now);
        return $this->db->run(
            'INSERT OR IGNORE INTO reactions (page, kind, visitor, created_at) VALUES (?, ?, ?, ?)',
            [$page, $kind, $visitor, $now]
        )->rowCount() > 0;
    }

    public function countOf(string $visitor): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM reactions WHERE visitor = ?', [$visitor]);
    }

    /** What changes with each reaction to the page of an address, for the cache. */
    public function mark(string $path): string
    {
        $key = preg_match('~^(song|album)/~', $path)
            ? $this->db->value("SELECT key FROM urls WHERE path = ? AND state = 'current'", [$path])
            : null;
        return $key ? implode('-', $this->of($key)) : '';
    }

    /** Forgets who reacted. */
    public function purge(int $now): void
    {
        $this->db->run('UPDATE reactions SET visitor = NULL WHERE visitor IS NOT NULL AND created_at < ?', [$now - VoteStore::MEMORY]);
    }
}
