<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** The published comments. The search finds the page where they are. */
final class CommentSource implements SearchSource
{
    private const PUBLISHED = "FROM comments c LEFT JOIN comments o ON o.id = c.parent_id
        WHERE c.state = 'published' AND (o.id IS NULL OR o.state = 'published')";

    public function entries(Db $db): iterable
    {
        $library = TextSource::onLibrary($db, 'SELECT c.id, c.page ' . self::PUBLISHED, 'v.name, v.text', 'JOIN comments v ON v.id = p.id');
        foreach ($library as $row) {
            if (!in_array($row['kind'], [...CommentStore::PAGES, 'grouping'], true)) {
                continue;
            }
            yield new SearchEntry($row['kind'], $row['item'], text: "{$row['name']}: {$row['text']}");
        }
        $others = $db->each(
            "SELECT c.name, c.text, p.id FROM comments c JOIN own_pages p ON c.page = 'own:' || p.id AND p.published = 1 AND p.deleted_at IS NULL
             WHERE c.id IN (SELECT c.id " . self::PUBLISHED . ") ORDER BY c.id"
        );
        foreach ($others as $row) {
            yield new SearchEntry('page', $row['id'], text: "{$row['name']}: {$row['text']}");
        }
    }
}
