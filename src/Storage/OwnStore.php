<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** What the owner writes on the pages of the website. No import changes it. */
final class OwnStore
{
    /** Every key that leads to the page of the key ?1, the names that it had before included. */
    private const SAME_PAGE = "WITH RECURSIVE same (key) AS (
         SELECT ?1 UNION SELECT u.key FROM same s JOIN urls u ON u.target = s.key AND u.state = 'merged')";

    public function __construct(private readonly Db $db)
    {
    }

    /** What identifies the page of an address, also when the address changes. */
    public function key(string $path): string
    {
        return $this->db->value("SELECT key FROM urls WHERE path = ? AND state = 'current'", [$path]) ?: "page:$path";
    }

    // Texts

    /**
     * @return list<array{id: int, side: string, after: string, versions: array<string, array{title: string, html: string}>}>
     *     texts of a page in order, with their versions by language
     */
    public function texts(string $page, bool $isDeleted = false): array
    {
        $texts = [];
        $rows = $this->db->rows(
            self::SAME_PAGE . ' SELECT t.id, t.side, t.after, v.language, v.title, v.html
             FROM texts t LEFT JOIN text_versions v ON v.text_id = t.id
             WHERE t.page IN (SELECT key FROM same) AND t.deleted_at IS ' . ($isDeleted ? 'NOT NULL' : 'NULL') . '
             ORDER BY t.position, t.id, v.language',
            [$page]
        );
        foreach ($rows as $row) {
            $texts[$row['id']] ??= array_slice($row, 0, 3) + ['versions' => []];
            if ($row['language'] !== null) {
                $texts[$row['id']]['versions'][$row['language']] = ['title' => $row['title'], 'html' => $row['html']];
            }
        }
        return array_values($texts);
    }

    public function addText(string $page, string $side, string $after, int $now): int
    {
        $this->db->run(
            'INSERT INTO texts (page, side, after, position, created_at) VALUES (?, ?, ?, -1, ?)',
            [$page, $side, $after, $now]
        );
        return (int) $this->db->value('SELECT last_insert_rowid()');
    }

    public function placeText(int $id, string $side, string $after, int $position): void
    {
        $this->db->run('UPDATE texts SET side = ?, after = ?, position = ? WHERE id = ?', [$side, $after, $position, $id]);
    }

    /** @param array{title?: string, html?: string} $values */
    public function writeText(int $id, string $language, array $values, int $now): void
    {
        $this->db->upsert(
            'text_versions',
            ['text_id' => $id, 'language' => $language] + $values + ['updated_at' => $now],
            ['text_id', 'language']
        );
        $this->db->run("DELETE FROM text_versions WHERE text_id = ? AND title = '' AND html = ''", [$id]);
        $this->index();
    }

    /** One that was never written is forgotten. The others can be restored. */
    public function deleteText(int $id, int $now): void
    {
        $this->db->run(
            'DELETE FROM texts WHERE id = ?1 AND NOT EXISTS (SELECT 1 FROM text_versions WHERE text_id = ?1)',
            [$id]
        );
        $this->db->run('UPDATE texts SET deleted_at = ? WHERE id = ?', [$now, $id]);
        $this->index();
    }

    public function restoreText(int $id): void
    {
        $this->db->run('UPDATE texts SET deleted_at = NULL WHERE id = ?', [$id]);
        $this->index();
    }

    /** So that the search finds what is on the pages now. */
    private function index(): void
    {
        (new SearchIndex($this->db))->refresh('texts');
    }
}
