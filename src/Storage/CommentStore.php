<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** Comments of the visitors on any page, and the answers. Only the published ones are on the website. */
final class CommentStore
{
    /** States of each list of the panel. */
    public const LISTS = ['waiting' => ['waiting'], 'published' => ['published'], 'removed' => ['spam', 'deleted']];

    /** Seconds after which what was removed is deleted. */
    private const BIN = 30 * 86400;

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> the published ones of a page, the oldest first, with their answers in replies */
    public function of(string $page): array
    {
        $comments = [];
        $rows = $this->db->rows(
            OwnStore::SAME_PAGE . " SELECT id, parent_id, name, text, is_owner, created_at FROM comments
             WHERE page IN (SELECT key FROM same) AND state = 'published' ORDER BY parent_id IS NOT NULL, id",
            [$page]
        );
        foreach ($rows as $row) {
            if ($row['parent_id'] === null) {
                $comments[$row['id']] = $row + ['replies' => []];
            } elseif (isset($comments[$row['parent_id']])) {
                $comments[$row['parent_id']]['replies'][] = $row;
            }
        }
        return array_values($comments);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->rows('SELECT * FROM comments WHERE id = ?', [$id])[0] ?? null;
    }

    /** @param array<string, scalar|null> $comment page, parent_id, name, text, is_owner, state, reason and visitor */
    public function add(array $comment, int $now): int
    {
        $this->purge($now);
        $this->db->upsert('comments', $comment + ['created_at' => $now, 'changed_at' => $now], ['id']);
        $id = (int) $this->db->value('SELECT last_insert_rowid()');
        if ($comment['state'] === 'published') {
            $this->index();
        }
        return $id;
    }

    public function setState(int $id, string $state, int $now): void
    {
        $this->db->run('UPDATE comments SET state = ?, reason = NULL, changed_at = ? WHERE id = ?', [$state, $now, $id]);
        $this->index();
    }

    /** Deletes for good what was removed. */
    public function emptyBin(): void
    {
        $this->db->run("DELETE FROM comments WHERE state IN ('spam', 'deleted')");
    }

    /** Deletes what was removed long ago, and forgets who wrote the others. */
    public function purge(int $now): void
    {
        $this->db->run("DELETE FROM comments WHERE state IN ('spam', 'deleted') AND changed_at < ?", [$now - self::BIN]);
        $this->db->run(
            'UPDATE comments SET visitor = NULL WHERE visitor IS NOT NULL AND created_at < ?',
            [$now - VoteStore::MEMORY]
        );
    }

    // To stop the spam

    /** Comments since a moment: of a visitor, or of everybody but the published ones. */
    public function countSince(int $time, ?string $visitor = null): int
    {
        return (int) ($visitor === null
            ? $this->db->value("SELECT COUNT(*) FROM comments WHERE created_at > ? AND state <> 'published'", [$time])
            : $this->db->value('SELECT COUNT(*) FROM comments WHERE created_at > ? AND visitor = ?', [$time, $visitor]));
    }

    /** Whether the same text is on the same page already. */
    public function isThere(string $page, string $text): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM comments WHERE page = ? AND text = ?', [$page, $text]);
    }

    /** Whether the same text, or another one of the same visitor, was taken for spam. */
    public function isKnownSpam(string $text, string $visitor): bool
    {
        return (bool) $this->db->value(
            "SELECT 1 FROM comments WHERE state = 'spam' AND (text = ? OR visitor = ?)",
            [$text, $visitor]
        );
    }

    // For the panel

    /** @return array{waiting: int, published: int, removed: int} */
    public function counts(): array
    {
        $states = $this->db->pairs('SELECT state, COUNT(*) FROM comments GROUP BY state');
        return array_map(
            static fn (array $list): int => (int) array_sum(array_intersect_key($states, array_flip($list))),
            self::LISTS
        );
    }

    /** @return list<array<string, mixed>> the last ones first, with the path and the title of their page, and the comment that they answer */
    public function listed(string $list, int $limit, int $offset): array
    {
        $rows = $this->db->rows(
            'SELECT c.*, p.name AS to_name, p.text AS to_text FROM comments c LEFT JOIN comments p ON p.id = c.parent_id
             WHERE c.state IN (SELECT value FROM json_each(?)) ORDER BY c.id DESC LIMIT ? OFFSET ?',
            [json_encode(self::LISTS[$list]), $limit, $offset]
        );
        return array_map(fn (array $row): array => $row + $this->place($row['page']), $rows);
    }

    /** @return array{path: ?string, title: ?string} where a page is now. Without a title, it is a general page */
    public function place(string $page): array
    {
        if (str_starts_with($page, 'page:')) {
            return ['path' => substr($page, 5), 'title' => null];
        }
        if (str_starts_with($page, 'own:')) {
            return ['path' => $this->db->value('SELECT path FROM own_pages WHERE id = ? AND deleted_at IS NULL', [substr($page, 4)]) ?: null, 'title' => null];
        }
        return $this->db->rows(
            "WITH RECURSIVE at (key) AS (
                 SELECT ? UNION SELECT u.target FROM at a JOIN urls u ON u.key = a.key AND u.state = 'merged')
             SELECT u.path, u.title FROM at a JOIN urls u ON u.key = a.key AND u.state = 'current' LIMIT 1",
            [$page]
        )[0] ?? ['path' => null, 'title' => null];
    }

    /** So that the search finds what is on the pages now. */
    private function index(): void
    {
        (new SearchIndex($this->db))->refresh('comments');
    }
}
