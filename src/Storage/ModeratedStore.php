<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** What the visitors write, which is on the website when the owner publishes it. */
abstract class ModeratedStore
{
    /** Table, with the columns id, text, state, reason, visitor, created_at and changed_at. */
    protected const TABLE = '';

    /** States of each list of the panel. */
    public const LISTS = ['waiting' => ['waiting'], 'published' => ['published'], 'removed' => ['spam', 'deleted']];

    /** Seconds after which what was removed is deleted. */
    private const BIN = 30 * 86400;

    private readonly string $table;

    public function __construct(protected readonly Db $db)
    {
        $this->table = static::TABLE;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->rows("SELECT * FROM {$this->table} WHERE id = ?", [$id])[0] ?? null;
    }

    /** @param array<string, scalar|null> $row every column but the ID and the dates */
    public function add(array $row, int $now): int
    {
        $this->purge($now);
        $this->db->upsert($this->table, $row + ['created_at' => $now, 'changed_at' => $now], ['id']);
        $id = (int) $this->db->value('SELECT last_insert_rowid()');
        if ($row['state'] === 'published') {
            $this->index();
        }
        return $id;
    }

    public function setState(int $id, string $state, int $now): void
    {
        $this->db->run("UPDATE {$this->table} SET state = ?, reason = NULL, changed_at = ? WHERE id = ?", [$state, $now, $id]);
        $this->index();
    }

    /** Deletes for good what was removed. */
    public function emptyBin(): void
    {
        $this->db->run("DELETE FROM {$this->table} WHERE state IN ('spam', 'deleted')");
    }

    /** Deletes what was removed long ago, and forgets who wrote the others. */
    public function purge(int $now): void
    {
        $this->db->run("DELETE FROM {$this->table} WHERE state IN ('spam', 'deleted') AND changed_at < ?", [$now - self::BIN]);
        $this->db->run(
            "UPDATE {$this->table} SET visitor = NULL WHERE visitor IS NOT NULL AND created_at < ?",
            [$now - VoteStore::MEMORY]
        );
    }

    /** How many since a moment: of a visitor, or of everybody but the published ones. */
    public function countSince(int $time, ?string $visitor = null): int
    {
        return (int) ($visitor === null
            ? $this->db->value("SELECT COUNT(*) FROM {$this->table} WHERE created_at > ? AND state <> 'published'", [$time])
            : $this->db->value("SELECT COUNT(*) FROM {$this->table} WHERE created_at > ? AND visitor = ?", [$time, $visitor]));
    }

    /** Whether the same text, or another one of the same visitor, was taken for spam. */
    public function isKnownSpam(string $text, string $visitor): bool
    {
        return (bool) $this->db->value(
            "SELECT 1 FROM {$this->table} WHERE state = 'spam' AND (text = ? AND text <> '' OR visitor = ?)",
            [$text, $visitor]
        );
    }

    /** @return array{waiting: int, published: int, removed: int} */
    public function counts(): array
    {
        $states = $this->db->pairs("SELECT state, COUNT(*) FROM {$this->table} GROUP BY state");
        return array_map(
            static fn (array $list): int => (int) array_sum(array_intersect_key($states, array_flip($list))),
            self::LISTS
        );
    }

    /** After what is published changes. */
    protected function index(): void
    {
    }
}
