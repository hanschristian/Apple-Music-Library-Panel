<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** The songs that a list is about: a condition over the table songs, called s. */
final class Scope
{
    /** @param list<int> $values */
    private function __construct(public readonly string $condition, public readonly array $values = [])
    {
    }

    public static function all(): self
    {
        return new self('s.path IS NOT NULL');
    }

    public static function term(int $id): self
    {
        return new self('s.path IS NOT NULL AND s.id IN (SELECT song_id FROM song_terms WHERE term_id = ?)', [$id]);
    }

    public static function artist(int $id): self
    {
        return new self('s.path IS NOT NULL AND s.id IN (SELECT song_id FROM artist_songs WHERE artist_id = ?)', [$id]);
    }

    public static function years(int $first, int $last): self
    {
        return new self('s.path IS NOT NULL AND s.year BETWEEN ? AND ?', [$first, $last]);
    }
}
