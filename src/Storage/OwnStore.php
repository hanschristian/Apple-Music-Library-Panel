<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** What the owner writes on the pages of the website. No import changes it. */
final class OwnStore
{
    /** Every key that leads to the page of the key ?1, the names that it had before included. */
    public const SAME_PAGE = "WITH RECURSIVE same (key) AS (
         SELECT ?1 UNION SELECT u.key FROM same s JOIN urls u ON u.target = s.key AND u.state = 'merged')";

    public function __construct(private readonly Db $db)
    {
    }

    /** What identifies the page of an address, also when the address changes. */
    public function key(string $path): string
    {
        return $this->db->value("SELECT key FROM urls WHERE path = ? AND state = 'current'", [$path]) ?: "page:$path";
    }

    // Images

    /** @return array<string, string> files of the images of the owner by the path of their page, whatever its name was */
    public function images(): array
    {
        return $this->db->pairs(
            "WITH RECURSIVE at (key, file, step) AS (
                 SELECT page, file, 0 FROM own_images
                 UNION SELECT u.target, a.file, a.step + 1 FROM at a JOIN urls u ON u.key = a.key
                 WHERE u.state = 'merged' AND a.step < 20)
             SELECT u.path, a.file FROM at a JOIN urls u ON u.key = a.key AND u.state = 'current' ORDER BY a.step DESC"
        );
    }

    /**
     * @param string|null $file null: the original one comes back
     * @return list<string> files that nothing uses any more
     */
    public function setImage(string $page, ?string $file, int $now): array
    {
        $same = self::SAME_PAGE . ' SELECT key FROM same';
        $old = array_column($this->db->rows("SELECT DISTINCT file FROM own_images WHERE page IN ($same)", [$page]), 'file');
        $this->db->run("DELETE FROM own_images WHERE page IN ($same)", [$page]);
        if ($file !== null) {
            $this->db->run('INSERT INTO own_images (page, file, created_at) VALUES (?, ?, ?)', [$page, $file, $now]);
        }
        return array_values(array_filter(
            $old,
            fn (string $name): bool => !$this->db->value('SELECT 1 FROM own_images WHERE file = ?', [$name])
        ));
    }

    // Backgrounds

    /** @return array<string, array<string, mixed>> images behind a page and behind its header, by place */
    public function backgrounds(string $page): array
    {
        return array_column($this->db->rows(
            self::SAME_PAGE . ' SELECT * FROM backgrounds WHERE page IN (SELECT key FROM same) ORDER BY page = ?1',
            [$page]
        ), null, 'place');
    }

    /** @return list<array<string, mixed>> the ones of every page, with its path */
    public function allBackgrounds(): array
    {
        return $this->db->rows(
            "WITH RECURSIVE at (page, key, step) AS (
                 SELECT DISTINCT page, page, 0 FROM backgrounds
                 UNION SELECT a.page, u.target, a.step + 1 FROM at a JOIN urls u ON u.key = a.key
                 WHERE u.state = 'merged' AND a.step < 20)
             SELECT b.*, COALESCE(u.path, substr(b.page, 6)) AS path FROM backgrounds b
             LEFT JOIN at a ON a.page = b.page AND EXISTS (SELECT 1 FROM urls c WHERE c.key = a.key AND c.state = 'current')
             LEFT JOIN urls u ON u.key = a.key AND u.state = 'current'
             WHERE u.path IS NOT NULL OR b.page LIKE 'page:%' ORDER BY path, b.place DESC"
        );
    }

    /**
     * @param array{file: string, author: string, license: string, source: string}|null $image null: none
     * @return string|null file that nothing uses any more
     */
    public function setBackground(string $page, string $place, ?array $image, int $now): ?string
    {
        $old = $this->backgrounds($page)[$place]['file'] ?? null;
        $this->db->run(
            self::SAME_PAGE . ' DELETE FROM backgrounds WHERE page IN (SELECT key FROM same) AND place = ?2',
            [$page, $place]
        );
        if ($image !== null) {
            $this->db->run(
                'INSERT INTO backgrounds (page, place, file, author, license, source, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$page, $place, $image['file'], $image['author'], $image['license'], $image['source'], $now]
            );
        }
        $isUsed = $old === null || $this->db->value('SELECT 1 FROM backgrounds WHERE file = ?', [$old]);
        return $isUsed ? null : $old;
    }

    // Texts

    /**
     * @return list<array{id: int, place: string, after: string, versions: array<string, array{title: string, html: string}>}>
     *     texts of a page in order, with their versions by language
     */
    public function texts(string $page, bool $isDeleted = false): array
    {
        $texts = [];
        $rows = $this->db->rows(
            self::SAME_PAGE . ' SELECT t.id, t.place, t.after, v.language, v.title, v.html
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

    public function addText(string $page, int $now): int
    {
        $this->db->run('INSERT INTO texts (page, position, created_at) VALUES (?, -1, ?)', [$page, $now]);
        return (int) $this->db->value('SELECT last_insert_rowid()');
    }

    /** @param string $place row, after or column-<n>, next to the block $after: see Layout::withTexts() */
    public function placeText(int $id, string $place, string $after, int $position): void
    {
        $this->db->run('UPDATE texts SET place = ?, after = ?, position = ? WHERE id = ?', [$place, $after, $position, $id]);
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
        foreach (['texts', 'pages', 'comments'] as $source) {
            (new SearchIndex($this->db))->refresh($source);
        }
    }

    // Pages

    /** @return array<int, array{id: int, path: string, published: bool, versions: array<string, array{title: string, html: string}>}> by ID */
    public function pages(bool $isDeleted = false): array
    {
        $pages = [];
        $rows = $this->db->rows(
            'SELECT p.id, p.path, p.published, v.language, v.title, v.html
             FROM own_pages p LEFT JOIN own_page_versions v ON v.page_id = p.id
             WHERE p.deleted_at IS ' . ($isDeleted ? 'NOT NULL' : 'NULL') . ' ORDER BY p.id, v.language'
        );
        foreach ($rows as $row) {
            $pages[$row['id']] ??= [
                'id' => $row['id'], 'path' => $row['path'], 'published' => (bool) $row['published'], 'versions' => [],
            ];
            if ($row['language'] !== null) {
                $pages[$row['id']]['versions'][$row['language']] = ['title' => $row['title'], 'html' => $row['html']];
            }
        }
        return $pages;
    }

    public function addPage(string $path, int $now): int
    {
        $this->db->run('INSERT INTO own_pages (path, created_at) VALUES (?, ?)', [$path, $now]);
        $id = (int) $this->db->value('SELECT last_insert_rowid()');
        $this->db->run('DELETE FROM own_page_moves WHERE path = ?', [$path]);
        return $id;
    }

    /** @param array<string, int|string|null> $values path, published or deleted_at. The earlier address leads to the new one */
    public function setPage(int $id, array $values): void
    {
        $this->db->transaction(function () use ($id, $values): void {
            $before = $this->db->value('SELECT path FROM own_pages WHERE id = ?', [$id]);
            $columns = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($values)));
            $this->db->run("UPDATE own_pages SET $columns WHERE id = ?", [...array_values($values), $id]);
            $path = $values['path'] ?? $before;
            $this->db->run('DELETE FROM own_page_moves WHERE path = ?', [$path]);
            if ($path !== $before) {
                $this->db->upsert('own_page_moves', ['path' => $before, 'page_id' => $id], ['path']);
            }
        });
        $this->index();
    }

    /** @param array{title?: string, html?: string} $values */
    public function writePage(int $id, string $language, array $values, int $now): void
    {
        $this->db->upsert(
            'own_page_versions',
            ['page_id' => $id, 'language' => $language] + $values + ['updated_at' => $now],
            ['page_id', 'language']
        );
        $this->db->run("DELETE FROM own_page_versions WHERE page_id = ? AND title = '' AND html = ''", [$id]);
        $this->index();
    }

    /** Address that a page of the owner has now, by one that it had before. */
    public function movedPage(string $path): ?string
    {
        return $this->db->value(
            'SELECT p.path FROM own_page_moves m JOIN own_pages p ON p.id = m.page_id
             WHERE m.path = ? AND p.deleted_at IS NULL AND p.published = 1',
            [$path]
        ) ?: null;
    }

    /** Whether the pages of the library are inside an address. */
    public function isLibraryFolder(string $path): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM urls WHERE path >= ? AND path < ? LIMIT 1', [$path, "$path\u{10FFFF}"]);
    }
}
