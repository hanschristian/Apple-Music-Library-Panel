<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** The songs that a list is about: a condition over the table songs, called s. */
final class Scope
{
    /** @param list<int|string> $values */
    private function __construct(public readonly string $condition, public readonly array $values = [])
    {
    }

    public static function all(): self
    {
        return new self('s.path IS NOT NULL');
    }

    /** Only the songs that are in all of them. */
    public static function both(self ...$scopes): self
    {
        return new self(
            implode(' AND ', array_map(static fn (self $s): string => $s->condition, $scopes)),
            array_merge(...array_map(static fn (self $s): array => $s->values, $scopes))
        );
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

    public static function playlist(int $id): self
    {
        return new self('s.path IS NOT NULL AND s.id IN (SELECT song_id FROM playlist_items WHERE playlist_id = ?)', [$id]);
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
}
