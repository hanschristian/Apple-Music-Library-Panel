<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** What is in the library and is hardly heard. */
final class DiscoveryStore
{
    /** Songs that an album needs to be half heard. */
    private const ALBUM = 4;

    /** Songs that an artist needs to have many. */
    private const ARTIST = 10;

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> albums without a play, the ones that have been waiting for longer first */
    public function neverHeard(int $limit = -1, int $offset = 0, ?Scope $scope = null): array
    {
        return $this->db->rows(
            CatalogStore::ALBUM . ' WHERE b.path IS NOT NULL AND b.plays = 0' . self::among($scope)
            . ' ORDER BY b.added_at IS NULL, b.added_at, b.id LIMIT ? OFFSET ?',
            [...$scope->values ?? [], $limit, $offset]
        );
    }

    /**
     * Albums with up to half of their songs heard. Those whose heard songs are played the most go first.
     *
     * @return list<array<string, mixed>> with the column heard, a number of songs
     */
    public function halfHeard(int $limit = -1, int $offset = 0, ?Scope $scope = null): array
    {
        return $this->db->rows(
            str_replace(' FROM albums b', ', c.heard FROM albums b', CatalogStore::ALBUM)
            . ' JOIN (SELECT album_id, COUNT(*) AS total, SUM(plays > 0) AS heard FROM songs
                   WHERE path IS NOT NULL GROUP BY album_id) c ON c.album_id = b.id
             WHERE b.path IS NOT NULL AND c.total >= ' . self::ALBUM . ' AND c.heard > 0 AND c.heard * 2 <= c.total'
            . self::among($scope) . ' ORDER BY 1.0 * b.plays / c.heard DESC, b.id LIMIT ? OFFSET ?',
            [...$scope->values ?? [], $limit, $offset]
        );
    }

    /**
     * Artists with many songs that are played less than half of the usual in the library. Those that are
     * further from the plays that so many songs would have go first.
     *
     * @return list<array<string, mixed>> with the columns songs and plays
     */
    public function quietArtists(int $limit = -1, int $offset = 0, ?Scope $scope = null): array
    {
        $scope ??= Scope::all();
        return $this->db->rows(
            "WITH usual AS (SELECT AVG(plays) AS plays FROM songs WHERE path IS NOT NULL)
             SELECT a.name AS artist, a.path AS artist_path, COUNT(*) AS songs, SUM(s.plays) AS plays
             FROM artist_songs l JOIN songs s ON s.id = l.song_id JOIN artists a ON a.id = l.artist_id
             WHERE {$scope->condition} AND a.path IS NOT NULL AND a.is_various = 0
             GROUP BY a.id HAVING COUNT(*) >= " . self::ARTIST . ' AND SUM(s.plays) * 2 < COUNT(*) * (SELECT plays FROM usual)
             ORDER BY COUNT(*) * (SELECT plays FROM usual) - SUM(s.plays) DESC, a.sort, a.id LIMIT ? OFFSET ?',
            [...$scope->values, $limit, $offset]
        );
    }

    private static function among(?Scope $scope): string
    {
        return $scope === null ? '' : " AND b.id IN (SELECT s.album_id FROM songs s WHERE {$scope->condition})";
    }
}
