<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\Text;

/** Songs that the visitors recommend to the owner. They can be in the library or not. */
final class RecommendationStore extends ModeratedStore
{
    protected const TABLE = 'recommendations';

    public static function key(string $artist, string $title): string
    {
        return Text::artistKey($artist) . "\x1f" . (Text::words($title) ?: Text::fold($title));
    }

    /** Whether somebody recommended the same song before. */
    public function isThere(string $artist, string $title): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM recommendations WHERE key = ?', [self::key($artist, $title)]);
    }

    /** @return list<array<string, mixed>> the last ones first, each one with its song of the library in song, or null */
    public function listed(string $list, CatalogStore $catalog, int $limit, int $offset = 0): array
    {
        $rows = $this->db->rows(
            'SELECT * FROM recommendations WHERE state IN (SELECT value FROM json_each(?)) ORDER BY id DESC LIMIT ? OFFSET ?',
            [json_encode(self::LISTS[$list]), $limit, $offset]
        );
        $ids = array_map(fn (array $row): ?int => $this->inLibrary($row['key']), $rows);
        $songs = $catalog->songsById(array_values(array_filter($ids)));
        return array_map(static fn (array $row, ?int $id): array => $row + ['song' => $songs[$id ?? 0] ?? null], $rows, $ids);
    }

    private function inLibrary(string $key): ?int
    {
        [$artist, $title] = explode("\x1f", $key);
        $songs = $this->db->pairs(
            'SELECT s.id, s.title FROM songs s JOIN artists a ON a.id = s.artist_id WHERE a.key = ? AND s.path IS NOT NULL ORDER BY s.plays DESC, s.id',
            [$artist]
        );
        foreach ($songs as $id => $name) {
            if ((Text::words($name) ?: Text::fold($name)) === $title) {
                return $id;
            }
        }
        return null;
    }
}
