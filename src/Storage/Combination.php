<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * Up to four genres, a decade, a country, a language and a grouping that songs have at the same time. Any of them can be missing.
 *
 * In the addresses, each one is the last part of the path of its page: combine/?genre=house&genre2=soul&decade=1990s.
 */
final class Combination
{
    /** Name of each place in the addresses, and the kind of thing that goes there. */
    public const SLOTS = [
        'genre' => 'genre', 'genre2' => 'genre', 'genre3' => 'genre', 'genre4' => 'genre',
        'decade' => 'decade', 'country' => 'country', 'language' => 'language', 'grouping' => 'grouping',
    ];

    /** @param array<string, array<string, mixed>> $chosen by slot: slug, kind, name and path, and id when it is a term */
    private function __construct(public readonly array $chosen, private readonly bool $isClean)
    {
    }

    /**
     * What is not in the library or is repeated is left out, and the genres take the first slots. "add" has one
     * more, such as country:japan, that takes the place of the last one of its kind when there is no other.
     *
     * @param array<string, mixed> $query
     */
    public static function from(array $query, CatalogStore $catalog): self
    {
        $asked = array_intersect_key($query, self::SLOTS);
        $add = is_string($query['add'] ?? null) ? explode(':', $query['add'], 2) : [];
        if (isset($add[1]) && $slots = array_keys(self::SLOTS, $add[0], true)) {
            $asked[self::firstFree($add[0], array_filter($asked)) ?? end($slots)] = $add[1];
        }
        $chosen = [];
        foreach (self::SLOTS as $slot => $kind) {
            $slug = $asked[$slot] ?? '';
            $item = is_string($slug) && $slug !== '' ? self::find($kind, $slug, $catalog) : null;
            if ($item !== null && !in_array($item['path'], array_column($chosen, 'path'), true)) {
                $chosen[self::firstFree($kind, $chosen)] = ['slug' => $slug, 'kind' => $kind] + $item;
            }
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
        return self::firstFree($kind, $this->chosen);
    }

    /** @return list<string> slots of its form: what is chosen and, of each kind, one more. A grouping is only there when it is chosen */
    public function fields(): array
    {
        return array_keys(array_filter(
            self::SLOTS,
            fn (string $kind, string $slot): bool => isset($this->chosen[$slot]) || ($kind !== 'grouping' && $slot === $this->free($kind)),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /** @return array<string, mixed>|null */
    private static function find(string $kind, string $slug, CatalogStore $catalog): ?array
    {
        if ($kind === 'decade') {
            return isset($catalog->decades()[$slug]) ? ['name' => $slug, 'path' => "date/$slug/"] : null;
        }
        $term = $catalog->term("$kind/$slug/");
        return $term && $term['kind'] === $kind ? $term : null;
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
            // The 1960s are 1961 to 1970.
            $scopes[] = $item['kind'] === 'decade'
                ? Scope::years((int) $item['slug'] + 1, (int) $item['slug'] + 10)
                : Scope::term($item['id']);
        }
        return Scope::both(...$scopes);
    }
}
