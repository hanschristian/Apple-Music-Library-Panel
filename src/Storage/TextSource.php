<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * What the owner writes on the pages of the library, in OwnStore. The search finds the page.
 *
 * The texts on the pages that are not of something in the library, such as the home page, are in OwnPageSource.
 */
final class TextSource implements SearchSource
{
    public function entries(Db $db): iterable
    {
        $rows = self::onLibrary(
            $db,
            'SELECT id, page FROM texts WHERE deleted_at IS NULL',
            'v.language, v.title, v.html',
            'JOIN text_versions v ON v.text_id = p.id'
        );
        foreach ($rows as $row) {
            yield new SearchEntry(
                $row['kind'],
                $row['item'],
                text: trim("{$row['title']}\n" . self::plain($row['html'])),
                language: $row['language']
            );
        }
    }

    /**
     * What is on the pages of the library, with the kind and the ID (item) of what each page is about.
     *
     * @param string $placed query that gives the ID of each thing and the key of its page
     * @param string $columns of the things
     * @param string $join of their table, by p.id
     * @return iterable<array<string, mixed>>
     */
    public static function onLibrary(Db $db, string $placed, string $columns, string $join): iterable
    {
        // A page that has another name now has a new key, so each one is followed to the last.
        return $db->each(
            "WITH RECURSIVE places (id, key) AS (
                 $placed
                 UNION SELECT p.id, u.target FROM places p JOIN urls u ON u.key = p.key AND u.state = 'merged'
             )
             SELECT $columns,
                 CASE WHEN d.path LIKE 'date/%' THEN SUBSTR(d.key, 1, INSTR(d.key, ':') - 1)
                     ELSE COALESCE(t.kind, SUBSTR(d.key, 1, INSTR(d.key, ':') - 1)) END AS kind,
                 COALESCE(s.id, b.id, a.id, l.id, r.id, t.id, CAST(SUBSTR(d.key, INSTR(d.key, ':') + 1) AS INTEGER)) AS item
             FROM places p $join
             JOIN urls d ON d.key = p.key AND d.state = 'current'
             LEFT JOIN songs s ON s.path = d.path LEFT JOIN albums b ON b.path = d.path
             LEFT JOIN artists a ON a.path = d.path LEFT JOIN playlists l ON l.path = d.path AND l.kind <> 'folder'
             LEFT JOIN stations r ON r.path = d.path LEFT JOIN terms t ON t.path = d.path
             WHERE l.id IS NOT NULL OR d.key NOT LIKE 'playlist:%'
             ORDER BY p.id"
        );
    }

    /** Words of a text with format. */
    public static function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5);
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
