<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** The published comments. The search finds the page where they are. */
final class CommentSource implements SearchSource
{
    /**
     * A general page without texts of the owner has as ID its first comment, below this number: see
     * OwnPageSource and SearchStore::items().
     */
    public const FIRST = -1000000000;

    private const PUBLISHED = "FROM comments c LEFT JOIN comments o ON o.id = c.parent_id
        WHERE c.state = 'published' AND (o.id IS NULL OR o.state = 'published')";

    public function entries(Db $db): iterable
    {
        $library = TextSource::onLibrary($db, 'SELECT c.id, c.page ' . self::PUBLISHED, 'v.name, v.text', 'JOIN comments v ON v.id = p.id');
        foreach ($library as $row) {
            yield new SearchEntry($row['kind'], $row['item'], text: "{$row['name']}: {$row['text']}");
        }
        $others = $db->each(
            "SELECT c.name, c.text, COALESCE(p.id,
                 (SELECT -MIN(t.id) FROM texts t WHERE t.page = c.page AND t.deleted_at IS NULL),
                 (SELECT " . self::FIRST . " - MIN(f.id) FROM comments f WHERE f.page = c.page)) AS id
             FROM comments c LEFT JOIN own_pages p ON c.page = 'own:' || p.id AND p.published = 1 AND p.deleted_at IS NULL
             WHERE c.id IN (SELECT c.id " . self::PUBLISHED . ") AND (p.id IS NOT NULL OR c.page LIKE 'page:%') ORDER BY c.id"
        );
        foreach ($others as $row) {
            yield new SearchEntry('page', $row['id'], text: "{$row['name']}: {$row['text']}");
        }
    }
}
