<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** The songs that a list is about: a condition over the table songs, called s. Or the albums, over the table albums, called b. */
final class Scope
{
    /**
     * @param list<int|string> $values
     * @param string $songs table where its songs are read: one of YearStore::heard() has only the plays of a year
     * @param array{int, int}|null $span first second of that year, and of the next one
     */
    private function __construct(
        public readonly string $condition,
        public readonly array $values = [],
        private readonly string $songs = 'songs',
        public readonly ?array $span = null,
    ) {
    }

    /** A query over the table songs, with the one of the scope in its place. */
    public function read(string $sql): string
    {
        return str_replace('FROM songs s', "FROM $this->songs s", $sql);
    }

    /** Condition for the plays, called p, when only the ones of a year count. */
    public function during(): string
    {
        return $this->span === null ? '' : " AND p.played_at >= {$this->span[0]} AND p.played_at < {$this->span[1]}";
    }

    public static function all(): self
    {
        return new self('s.path IS NOT NULL');
    }

    /** Only the songs that are in all of them. */
    public static function both(self ...$scopes): self
    {
        $heard = array_values(array_filter($scopes, static fn (self $s): bool => $s->span !== null))[0] ?? null;
        return new self(
            implode(' AND ', array_map(static fn (self $s): string => $s->condition, $scopes)),
            array_merge(...array_map(static fn (self $s): array => $s->values, $scopes)),
            $heard->songs ?? 'songs',
            $heard?->span
        );
    }

    /** @param string $table with the songs that were played in a year @param array{int, int} $span of that year */
    public static function heardIn(string $table, array $span): self
    {
        return new self("s.path IS NOT NULL AND s.id IN (SELECT id FROM $table)", [], $table, $span);
    }

    public static function term(int $id): self
    {
        return new self('s.path IS NOT NULL AND s.id IN (SELECT song_id FROM song_terms WHERE term_id = ?)', [$id]);
    }

    public static function artist(int $id): self
    {
        return new self('s.path IS NOT NULL AND s.id IN (SELECT song_id FROM artist_songs WHERE artist_id = ?)', [$id]);
    }

    public static function album(int $id): self
    {
        return new self('s.path IS NOT NULL AND s.album_id = ?', [$id]);
    }

    /** The songs of a playlist, or of all the ones inside a folder. */
    public static function playlist(int $id): self
    {
        return new self('s.path IS NOT NULL AND s.id IN (
            WITH RECURSIVE inside (id, uid) AS (
                SELECT id, uid FROM playlists WHERE id = ?
                UNION SELECT p.id, p.uid FROM playlists p JOIN inside f ON p.parent_uid = f.uid
            )
            SELECT song_id FROM playlist_items WHERE song_id IS NOT NULL AND playlist_id IN (SELECT id FROM inside))', [$id]);
    }

    public static function heard(): self
    {
        return new self('s.path IS NOT NULL AND s.heard_at > 0');
    }

    public static function loved(): self
    {
        return new self('s.path IS NOT NULL AND (s.loved = 1 OR s.id IN (SELECT song_id FROM lastfm_loved WHERE song_id IS NOT NULL))');
    }

    /** @param list<int> $ids */
    public static function songs(array $ids): self
    {
        return new self('s.path IS NOT NULL AND s.id IN (SELECT value FROM json_each(?))', [json_encode($ids)]);
    }

    /** Songs whose file has nothing in a field. @param string $column of the table songs, never from a visitor */
    public static function without(string $column): self
    {
        return new self("s.path IS NOT NULL AND COALESCE(s.$column, '') = ''");
    }

    public static function years(int $first, int $last): self
    {
        return new self('s.path IS NOT NULL AND s.year BETWEEN ? AND ?', [$first, $last]);
    }

    // Albums

    public static function allAlbums(): self
    {
        return new self('b.path IS NOT NULL');
    }

    public static function compilations(): self
    {
        return new self('b.path IS NOT NULL AND b.compilation = 1');
    }

    public static function lovedAlbums(): self
    {
        return new self('b.path IS NOT NULL AND b.loved = 1');
    }

    public static function albumsBy(int $artist): self
    {
        return new self('b.path IS NOT NULL AND b.artist_id = ?', [$artist]);
    }

    /** The albums with a song in a scope. */
    public static function albumsWith(self $songs): self
    {
        return new self("b.path IS NOT NULL AND b.id IN (SELECT s.album_id FROM songs s WHERE $songs->condition)", $songs->values);
    }

    // Artists. Various Artists is not one

    public static function allArtists(): self
    {
        return new self('a.path IS NOT NULL AND a.is_various = 0');
    }

    /** @param int $country ID of its term */
    public static function artistsFrom(int $country): self
    {
        return new self('a.path IS NOT NULL AND a.is_various = 0 AND a.country_id = ?', [$country]);
    }

    /** The artists of the songs of a scope, and those of their albums. */
    public static function artistsWith(self $songs): self
    {
        return new self(
            "a.path IS NOT NULL AND a.is_various = 0 AND a.id IN (
                 SELECT s.artist_id FROM songs s WHERE $songs->condition
                 UNION SELECT b.artist_id FROM songs s JOIN albums b ON b.id = s.album_id WHERE $songs->condition)",
            [...$songs->values, ...$songs->values]
        );
    }
}
