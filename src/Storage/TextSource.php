<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * What the owner writes on the pages of the library, in OwnStore. The search finds the page.
 *
 * The texts on the pages that are not of something in the library, such as the home page, are left out:
 * the results have no kind for them.
 */
final class TextSource implements SearchSource
{
    public function entries(Db $db): iterable
    {
        // A page that has another name now has a new key, so each one is followed to the last.
        $rows = $db->each(
            "WITH RECURSIVE places (id, key) AS (
                 SELECT id, page FROM texts WHERE deleted_at IS NULL
                 UNION SELECT p.id, u.target FROM places p JOIN urls u ON u.key = p.key AND u.state = 'merged'
             )
             SELECT v.language, v.title, v.html,
                 CASE WHEN d.path LIKE 'date/%' THEN SUBSTR(d.key, 1, INSTR(d.key, ':') - 1)
                     ELSE COALESCE(t.kind, SUBSTR(d.key, 1, INSTR(d.key, ':') - 1)) END AS kind,
                 COALESCE(s.id, b.id, a.id, l.id, r.id, t.id, CAST(SUBSTR(d.key, INSTR(d.key, ':') + 1) AS INTEGER)) AS item
             FROM places p JOIN text_versions v ON v.text_id = p.id
             JOIN urls d ON d.key = p.key AND d.state = 'current'
             LEFT JOIN songs s ON s.path = d.path LEFT JOIN albums b ON b.path = d.path
             LEFT JOIN artists a ON a.path = d.path LEFT JOIN playlists l ON l.path = d.path AND l.kind <> 'folder'
             LEFT JOIN stations r ON r.path = d.path LEFT JOIN terms t ON t.path = d.path
             WHERE l.id IS NOT NULL OR d.key NOT LIKE 'playlist:%'
             ORDER BY p.id, v.language"
        );
        foreach ($rows as $row) {
            $text = html_entity_decode(strip_tags(str_replace('<', ' <', $row['html'])), ENT_QUOTES | ENT_HTML5);
            yield new SearchEntry(
                $row['kind'],
                $row['item'],
                text: trim("{$row['title']}\n" . preg_replace('/\s+/u', ' ', trim($text))),
                language: $row['language']
            );
        }
    }
}
