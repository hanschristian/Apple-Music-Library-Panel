<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\I18n\Names;
use MusicLibrary\Sync\Text;

/** The suggestions of the search: any part of the names, without case, accents or punctuation. */
final class SearchStore
{
    /** Kinds in the order of the suggestions. */
    private const KINDS = ['song', 'album', 'artist', 'genre', 'grouping', 'language', 'country', 'playlist'];

    private const MAX_WORDS = 8;

    public function __construct(private readonly Db $db)
    {
    }

    /** Makes the index follow the library. */
    public function fill(): void
    {
        $old = [];
        foreach ($this->db->each('SELECT rowid, * FROM search') as $row) {
            $old["{$row['kind']}:{$row['item_id']}"] = [$row['text'], (int) $row['popularity'], $row['rowid']];
        }
        foreach ($this->texts() as [$kind, $id, $text, $popularity]) {
            $text = Text::words($text);
            [$oldText, $oldPopularity, $row] = $old["$kind:$id"] ?? [null, null, null];
            unset($old["$kind:$id"]);
            if ($oldText === $text && $oldPopularity === $popularity) {
                continue;
            }
            if ($row !== null) {
                $this->db->run('DELETE FROM search WHERE rowid = ?', [$row]);
            }
            $this->db->run(
                'INSERT INTO search (rowid, text, kind, item_id, popularity) VALUES (?, ?, ?, ?, ?)',
                [$row, $text, $kind, $id, $popularity]
            );
        }
        foreach ($old as [, , $row]) {
            $this->db->run('DELETE FROM search WHERE rowid = ?', [$row]);
        }
    }

    /** @return iterable<array{0: string, 1: int, 2: string, 3: int}> kind, ID, names and popularity of each thing */
    private function texts(): iterable
    {
        $sources = [
            'song' => 'SELECT s.id, s.title, a.name AS artist, s.plays AS popularity FROM songs s
                 JOIN artists a ON a.id = s.artist_id WHERE s.path IS NOT NULL',
            'album' => 'SELECT b.id, b.title, a.name AS artist, b.plays AS popularity FROM albums b
                 JOIN artists a ON a.id = b.artist_id WHERE b.path IS NOT NULL',
            'artist' => "SELECT id, name AS title, '' AS artist, plays AS popularity FROM artists
                 WHERE path IS NOT NULL",
            'playlist' => "SELECT p.id, p.name AS title, '' AS artist, COUNT(i.position) AS popularity FROM playlists p
                 LEFT JOIN playlist_items i ON i.playlist_id = p.id
                 WHERE p.path IS NOT NULL AND p.kind <> 'folder' GROUP BY p.id",
        ];
        foreach ($sources as $kind => $sql) {
            foreach ($this->db->rows($sql) as $row) {
                yield [$kind, $row['id'], $row['title'] . ' ' . $row['artist'], (int) $row['popularity']];
            }
        }
        foreach ($this->db->rows('SELECT id, kind, name, songs FROM terms') as $row) {
            // Countries and languages are found by their name in every language of the interface.
            $names = in_array($row['kind'], ['country', 'language'], true)
                ? Names::everywhere($row['kind'], $row['name'])
                : [$row['name']];
            yield [$row['kind'], $row['id'], implode(' ', $names), $row['songs']];
        }
    }

    /**
     * @param int $limit of each kind
     * @return array<string, array{total: int, items: list<array<string, mixed>>}> the kinds with results
     */
    public function find(string $text, CatalogStore $catalog, int $limit): array
    {
        $query = Text::words($text);
        if ($query === '') {
            return [];
        }
        $words = self::split($query);
        $rows = $this->matches($query);
        $scores = [];
        foreach ($rows as $row) {
            $scores[$row['kind']][$row['item_id']] = self::score($row['text'], $query, $words, (int) $row['popularity']);
        }
        $found = [];
        foreach (self::KINDS as $kind) {
            if (isset($scores[$kind])) {
                arsort($scores[$kind]);
                $ids = array_slice(array_keys($scores[$kind]), 0, $limit);
                $found[$kind] = ['total' => count($scores[$kind]), 'items' => $this->items($kind, $ids, $catalog)];
            }
        }
        return $found;
    }

    /**
     * @param string $query written as Text::words() does
     * @return list<array{text: string, kind: string, item_id: int, popularity: int}>
     */
    public function matches(string $query): array
    {
        $words = self::split($query);
        return $this->db->rows(
            'SELECT text, kind, item_id, popularity FROM search WHERE ' . self::condition($words),
            self::values($words)
        );
    }

    /** @return list<string> */
    private static function split(string $query): array
    {
        return array_slice(array_values(array_unique(explode(' ', $query))), 0, self::MAX_WORDS);
    }

    /** @param list<string> $words */
    private static function condition(array $words): string
    {
        return implode(' AND ', array_fill(0, count($words), 'text LIKE ?'));
    }

    /**
     * Only letters, numbers and spaces are left in the words, so none is a wildcard.
     *
     * @param list<string> $words
     * @return list<string>
     */
    private static function values(array $words): array
    {
        return array_map(static fn (string $word): string => "%$word%", $words);
    }

    /** @param list<string> $words */
    private static function score(string $text, string $query, array $words, int $popularity): float
    {
        $score = match (true) {
            $text === $query => 1000,
            str_starts_with($text, $query) => 400,
            str_contains(" $text", " $query") => 150,
            default => 0,
        };
        foreach ($words as $word) {
            $score += str_contains(" $text", " $word") ? 40 : 0;
        }
        return $score + log(1 + $popularity) * 8 - strlen($text) * 0.05;
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function items(string $kind, array $ids, CatalogStore $catalog): array
    {
        $rows = match ($kind) {
            'song' => $catalog->songsById($ids),
            'album' => $catalog->albumsById($ids),
            default => array_column($this->db->rows(
                match ($kind) {
                    'artist' => 'SELECT a.id, a.name AS artist, a.path AS artist_path, a.albums, c.kind, c.name, c.path
                         FROM artists a LEFT JOIN terms c ON c.id = a.country_id',
                    'playlist' => 'SELECT a.id, a.name, a.path, a.kind, a.own_image, (
                             SELECT COUNT(*) FROM playlist_items i WHERE i.playlist_id = a.id) AS songs
                         FROM playlists a',
                    'radio' => 'SELECT a.* FROM stations a',
                    'page' => 'SELECT a.id, a.path
                         FROM (SELECT id, NULL AS path FROM own_pages
                             UNION ALL SELECT -id, SUBSTR(page, 6) FROM texts WHERE page LIKE \'page:%\') a',
                    'year', 'decade' => 'SELECT a.item_id AS id, a.item_id AS date, a.popularity AS songs
                         FROM (SELECT * FROM search_entries WHERE kind = \'' . $kind . '\') a',
                    default => 'SELECT a.id, a.kind, a.name, a.path, a.songs FROM terms a',
                } . (in_array($kind, ['year', 'decade'], true) ? ' WHERE a.item_id' : ' WHERE a.id') . ' IN (SELECT value FROM json_each(?))',
                [json_encode($ids)]
            ), null, 'id'),
        };
        return array_values(array_filter(array_map(static fn (int $id): ?array => $rows[$id] ?? null, $ids)));
    }
}
