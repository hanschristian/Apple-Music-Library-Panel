<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\LibraryBuilder;

/**
 * What songs have at the same time: up to four genres, a decade or a year, a country, a language, a grouping, an artist, an
 * album, a playlist, being loved, and the year in which they were played. Any of them can be missing.
 *
 * In the addresses, each one is the last part of the path of its page: combine/?genre=house&genre2=soul&decade=1990s.
 * With "heard", such as combine/?genre=house&heard=2026, only the plays of that year count.
 */
final class Combination
{
    /** Name of each place in the addresses, and the kind of thing that goes there. */
    public const SLOTS = [
        'genre' => 'genre', 'genre2' => 'genre', 'genre3' => 'genre', 'genre4' => 'genre',
        'decade' => 'decade', 'year' => 'year', 'country' => 'country', 'language' => 'language', 'grouping' => 'grouping',
        'artist' => 'artist', 'album' => 'album', 'playlist' => 'playlist', 'loved' => 'loved', 'heard' => 'heard',
    ];

    /** Kinds that are terms of the songs. */
    private const TERMS = ['genre', 'country', 'language', 'grouping'];

    /** Kinds that only come from the pages: their form has them when they are chosen. */
    private const FROM_PAGES = ['year', 'grouping', 'artist', 'album', 'playlist', 'loved'];

    /** What "loved" has in the addresses. */
    private const LOVED = '1';

    /** @param array<string, array<string, mixed>> $chosen by slot: slug, kind, name, path and scope, and id when it has one */
    private function __construct(public readonly array $chosen, private readonly bool $isClean)
    {
    }

    /**
     * What is not in the library or is repeated is left out, and the genres take the first slots. "add" has one
     * more, such as country:japan, that takes the place of the last one of its kind when there is no other. A year
     * leaves out the decade.
     *
     * @param array<string, mixed> $query
     */
    public static function from(array $query, CatalogStore $catalog, YearStore $years): self
    {
        $asked = array_intersect_key($query, self::SLOTS);
        $add = is_string($query['add'] ?? null) ? explode(':', $query['add'], 2) : [];
        if (isset($add[1]) && $slots = array_keys(self::SLOTS, $add[0], true)) {
            $asked[self::firstFree($add[0], array_filter($asked)) ?? end($slots)] = $add[1];
        }
        $chosen = [];
        foreach (self::SLOTS as $slot => $kind) {
            $slug = $asked[$slot] ?? '';
            $item = is_string($slug) && $slug !== '' ? self::find($kind, $slug, $catalog, $years) : null;
            if ($item !== null && !in_array($item['path'], array_column($chosen, 'path'), true)) {
                $chosen[self::firstFree($kind, $chosen)] = ['slug' => $slug, 'kind' => $kind] + $item;
            }
        }
        if (isset($chosen['year'])) {
            unset($chosen['decade']);
        }
        $slugs = array_map(static fn (array $c): string => $c['slug'], $chosen);
        ksort($asked);
        ksort($slugs);
        return new self($chosen, !isset($query['add']) && $asked === $slugs);
    }

    /** @param array<string, mixed> $taken by slot */
    private static function firstFree(string $kind, array $taken): ?string
    {
        return array_key_first(array_diff_key(array_intersect(self::SLOTS, [$kind]), $taken));
    }

    /** The slot where one more of a kind goes, or null when there is no room. */
    public function free(string $kind): ?string
    {
        return $kind === 'decade' && isset($this->chosen['year']) ? null : self::firstFree($kind, $this->chosen);
    }

    /** What the addresses say of something, from the path of its page. */
    public static function slug(string $kind, string $path): string
    {
        return match ($kind) {
            'loved' => self::LOVED,
            'artist', 'album', 'playlist' => rtrim(explode('/', $path, 2)[1] ?? '', '/'),
            default => basename($path),
        };
    }

    /** @return list<string> slots of its form: what is chosen and, of each kind, one more, except FROM_PAGES */
    public function fields(): array
    {
        return array_keys(array_filter(
            self::SLOTS,
            fn (string $kind, string $slot): bool => isset($this->chosen[$slot]) || (!in_array($kind, self::FROM_PAGES, true) && $slot === $this->free($kind)),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /** @return array<string, mixed>|null */
    private static function find(string $kind, string $slug, CatalogStore $catalog, YearStore $years): ?array
    {
        if ($kind === 'decade') {
            // The 1960s are 1961 to 1970.
            return isset($catalog->decades()[$slug]) ? [
                'name' => $slug, 'path' => "date/$slug/", 'scope' => Scope::years((int) $slug + 1, (int) $slug + 10),
            ] : null;
        }
        if ($kind === 'year') {
            return isset($catalog->years()[$slug]) ? [
                'name' => $slug, 'path' => 'date/' . LibraryBuilder::decade((int) $slug) . "/$slug/", 'scope' => Scope::years((int) $slug, (int) $slug),
            ] : null;
        }
        if ($kind === 'heard') {
            return isset($years->years()[$slug])
                ? ['name' => $slug, 'path' => "history/$slug/", 'scope' => $years->heard((int) $slug)] : null;
        }
        if ($kind === 'loved') {
            return $slug === self::LOVED ? ['name' => '', 'path' => 'loved/', 'scope' => Scope::loved()] : null;
        }
        $path = "$kind/$slug/";
        $item = in_array($kind, self::TERMS, true) ? $catalog->term($path) : $catalog->named($kind, $path);
        return !$item || ($item['kind'] ?? $kind) !== $kind ? null : ['scope' => match ($kind) {
            'artist' => Scope::artist($item['id']),
            'album' => Scope::album($item['id']),
            'playlist' => Scope::playlist($item['id']),
            default => Scope::term($item['id']),
        }] + $item;
    }

    /** @return list<int> IDs of the terms that are chosen */
    public function terms(): array
    {
        return array_values(array_column(
            array_filter($this->chosen, static fn (array $c): bool => in_array($c['kind'], self::TERMS, true)),
            'id'
        ));
    }

    /** Whether the address says only what was found. If not, there is a better one: query(). */
    public function isClean(): bool
    {
        return $this->isClean;
    }

    public function query(): string
    {
        return http_build_query($this->slugs(), '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array<string, string> what its address has, by slot */
    public function slugs(): array
    {
        return array_map(static fn (array $c): string => $c['slug'], $this->chosen);
    }

    /** The songs that have everything, or null when nothing is chosen. */
    public function scope(): ?Scope
    {
        return $this->chosen ? $this->without('') : null;
    }

    /** The songs that have everything else: what can be chosen in a slot. */
    public function without(string $slot): Scope
    {
        $scopes = [Scope::all()];
        foreach (array_diff_key($this->chosen, [$slot => 0]) as $item) {
            $scopes[] = $item['scope'];
        }
        return Scope::both(...$scopes);
    }
}
