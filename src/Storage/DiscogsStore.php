<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\Text;

/** Matches between the albums of the library and the records of Discogs. */
final class DiscogsStore
{
    /** Albums of each list: to review, without a match, and chosen in the panel. */
    private const LISTS = [
        'review' => "b.discogs_status = 'review'",
        'none' => "(b.discogs_status = 'none' AND b.chosen = 0 OR b.discogs_status IS NULL)",
        'chosen' => 'b.chosen = 1',
    ];

    /** What only tells one edition of a record from another one, as in agent/discogs.py. */
    private const EDITION = '/\s*[(\[](?![^)\]]*\b(?:live|remix|rmx|mix)\b)[^)\]]*\b(?:edition|remaster(?:ed)?|deluxe|bonus|expanded'
        . '|reissue|soundtrack|motion picture|banda sonora|bande originale|colonna sonora)\b[^)\]]*[)\]]/iu';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, int> albums in each list, and the ones matched without help */
    public function counts(): array
    {
        $sums = ["SUM(b.discogs_status IN ('auto', 'tag', 'manual') AND b.chosen = 0) AS matched"];
        foreach (self::LISTS as $name => $condition) {
            $sums[] = "SUM($condition) AS $name";
        }
        return array_map(
            intval(...),
            $this->db->rows('SELECT ' . implode(', ', $sums) . ' FROM albums b WHERE b.path IS NOT NULL')[0]
        );
    }

    /** @return list<array<string, mixed>> with the candidates, which are records of Discogs */
    public function albums(string $list, int $limit, int $offset): array
    {
        $rows = $this->db->rows(
            'SELECT b.id, b.title, b.year, b.path, b.songs, b.discogs_status, b.discogs, a.name AS artist,
                 a.path AS artist_path
             FROM albums b JOIN artists a ON a.id = b.artist_id
             WHERE b.path IS NOT NULL AND ' . self::LISTS[$list] . ' ORDER BY a.sort, b.year, b.sort LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['discogs'] = json_decode($row['discogs'] ?? '{}', true, 64, JSON_THROW_ON_ERROR) ?? [];
            $rows[$i]['candidates'] = array_map(
                fn (int $id): array => $this->master($id) ?? ['id' => $id, 'title' => null],
                $rows[$i]['discogs']['candidates'] ?? []
            );
        }
        return $rows;
    }

    /**
     * Of several records with the title of an album, it is the oldest one, which is the original. Only the albums whose
     * candidates have another title are left to review, or the ones of several artists there, of another year
     * or with a title of one or two words, because Singles says little.
     */
    public function chooseOldest(): void
    {
        $rows = $this->db->rows(
            "SELECT b.id, b.title, b.year, b.found, a.is_various FROM albums b JOIN artists a ON a.id = b.artist_id
             WHERE b.chosen = 0 AND b.found_status = 'review' AND b.found IS NOT NULL"
        );
        foreach ($rows as $album) {
            $title = self::titleKey($album['title']);
            $same = array_filter(
                array_map($this->master(...), json_decode($album['found'], true, 64, JSON_THROW_ON_ERROR)['candidates'] ?? []),
                static fn (?array $m): bool => $m !== null && self::titleKey($m['title']) === $title
                    && ($m['artist'] !== 'Various' || $album['is_various']
                        || substr_count($title, ' ') > 1 && $m['year'] && $album['year'] && abs($m['year'] - $album['year']) < 2)
            );
            if (!$same) {
                continue;
            }
            usort($same, static fn (array $a, array $b): int => [$a['year'] ?: 9999, $a['id']] <=> [$b['year'] ?: 9999, $b['id']]);
            $found = json_encode(self::data($same[0]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $this->db->run(
                "UPDATE albums SET found_status = 'auto', discogs_status = 'auto', found = ?1, discogs = ?1 WHERE id = ?2",
                [$found, $album['id']]
            );
            $this->updateYear($album['id']);
        }
    }

    private static function titleKey(string $title): string
    {
        $plain = (string) preg_replace(self::EDITION, '', $title);
        return Text::words(str_replace('&', ' and ', $plain)) ?: Text::words($title);
    }

    /** @param array<string, mixed> $master @return array<string, mixed> what an album keeps of it */
    private static function data(array $master): array
    {
        return [
            'master_id' => $master['id'], 'original_year' => $master['year'],
            'genres' => json_decode($master['genres'], true), 'styles' => json_decode($master['styles'], true),
        ];
    }

    /** @return array<string, mixed>|null */
    public function master(int $id): ?array
    {
        return $this->db->rows('SELECT * FROM discogs_masters WHERE id = ?', [$id])[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function album(int $id): ?array
    {
        return $this->db->rows('SELECT * FROM albums WHERE id = ? AND path IS NOT NULL', [$id])[0] ?? null;
    }

    /** @param string $kind master or release */
    public function choose(int $album, string $kind, int $id): void
    {
        $master = $kind === 'master' ? $this->master($id) : null;
        $this->save($album, 'manual', [
            'master_id' => $kind === 'master' ? $id : null,
            'release_id' => $kind === 'release' ? $id : null,
        ] + ($master === null ? [] : self::data($master)));
    }

    public function chooseNone(int $album): void
    {
        $this->save($album, 'none', null);
    }

    /** Goes back to what the import found. */
    public function undo(int $album): void
    {
        $this->db->run(
            'UPDATE albums SET chosen = 0, discogs_status = found_status, discogs = found WHERE id = ?',
            [$album]
        );
        $this->updateYear($album);
    }

    /** @param array<string, mixed>|null $data */
    private function save(int $album, string $status, ?array $data): void
    {
        $this->db->run('UPDATE albums SET chosen = 1, discogs_status = ?, discogs = ? WHERE id = ?', [
            $status, $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $album,
        ]);
        $this->updateYear($album);
    }

    /** The tags of the files go before Discogs. */
    private function updateYear(int $album): void
    {
        $this->db->run(
            "UPDATE albums SET original_year = COALESCE(
                 (SELECT original_year FROM songs WHERE album_id = albums.id AND original_year > 0 AND path IS NOT NULL
                  ORDER BY COALESCE(NULLIF(disc, 0), 1), track LIMIT 1),
                 json_extract(discogs, '$.original_year')) WHERE id = ?",
            [$album]
        );
    }
}
