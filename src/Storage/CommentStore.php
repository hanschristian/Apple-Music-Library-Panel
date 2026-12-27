<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** Comments of the visitors, and the answers. Only the published ones are on the website. */
final class CommentStore extends ModeratedStore
{
    protected const TABLE = 'comments';

    /** Kinds of page that have comments. Those of a grouping are like those of a genre. */
    public const PAGES = ['artist', 'album', 'song', 'genre', 'playlist', 'own'];

    /** @return list<array<string, mixed>> the published ones of a page, the oldest first, with their answers in replies */
    public function of(string $page): array
    {
        $comments = [];
        $rows = $this->db->rows(
            OwnStore::SAME_PAGE . " SELECT id, parent_id, name, url, text, is_owner, created_at FROM comments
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

    /** Whether the same text is on the same page already. */
    public function isThere(string $page, string $text): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM comments WHERE page = ? AND text = ?', [$page, $text]);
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
    protected function index(): void
    {
        (new SearchIndex($this->db))->refresh('comments');
    }
}
