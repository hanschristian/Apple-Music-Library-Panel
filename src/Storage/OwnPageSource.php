<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * The published pages of the owner, with the texts that have been added to them, and the texts on the general pages,
 * such as the home page. A general page has as ID its first text, with a minus sign.
 */
final class OwnPageSource implements SearchSource
{
    public function entries(Db $db): iterable
    {
        // A page that is only in one language is shown in it to everybody.
        $pages = $db->each(
            'SELECT p.id, v.title, v.html,
                 CASE WHEN (SELECT COUNT(*) FROM own_page_versions o WHERE o.page_id = p.id) > 1 THEN v.language ELSE \'\' END AS language
             FROM own_pages p JOIN own_page_versions v ON v.page_id = p.id
             WHERE p.published = 1 AND p.deleted_at IS NULL ORDER BY p.id, v.language'
        );
        foreach ($pages as $page) {
            yield new SearchEntry('page', $page['id'], [$page['title']], text: TextSource::plain($page['html']), language: $page['language']);
        }
        $texts = $db->each(
            "SELECT COALESCE(p.id, (SELECT -MIN(f.id) FROM texts f WHERE f.page = t.page)) AS id, v.title, v.html, v.language
             FROM texts t JOIN text_versions v ON v.text_id = t.id
             LEFT JOIN own_pages p ON t.page = 'own:' || p.id AND p.published = 1 AND p.deleted_at IS NULL
             WHERE t.deleted_at IS NULL AND (p.id IS NOT NULL OR t.page LIKE 'page:%') ORDER BY t.id, v.language"
        );
        foreach ($texts as $text) {
            yield new SearchEntry(
                'page',
                $text['id'],
                text: trim("{$text['title']}\n" . TextSource::plain($text['html'])),
                language: $text['language']
            );
        }
    }
}
