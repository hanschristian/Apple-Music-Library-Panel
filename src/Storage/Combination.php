<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * A genre, a decade, a country and a language that songs have at the same time. Any of them can be missing.
 *
 * In the addresses, each one is the last part of the path of its page: combine/?genre=house&decade=1990s.
 */
final class Combination
{
    public const KINDS = ['genre', 'decade', 'country', 'language'];

    /** @param array<string, array<string, mixed>> $chosen by kind: slug, name and path, and id when it is a term */
    private function __construct(public readonly array $chosen, private readonly bool $isClean)
    {
    }

    /**
     * What is not in the library is left out. "add" has one more, such as country:japan, that takes the
     * place of the one of its kind.
     *
     * @param array<string, mixed> $query
     */
    public static function from(array $query, CatalogStore $catalog): self
    {
        $asked = array_intersect_key($query, array_flip(self::KINDS));
        $add = is_string($query['add'] ?? null) ? explode(':', $query['add'], 2) : [];
        if (isset($add[1]) && in_array($add[0], self::KINDS, true)) {
            $asked[$add[0]] = $add[1];
        }
        $chosen = [];
        foreach (self::KINDS as $kind) {
            $slug = $asked[$kind] ?? '';
            $item = is_string($slug) && $slug !== '' ? self::find($kind, $slug, $catalog) : null;
            if ($item !== null) {
                $chosen[$kind] = ['slug' => $slug] + $item;
            }
        }
        return new self($chosen, !isset($query['add']) && count($chosen) === count($asked));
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
        return http_build_query(array_map(static fn (array $c): string => $c['slug'], $this->chosen), '', '&', PHP_QUERY_RFC3986);
    }

    /** The songs that have everything, or null when nothing is chosen. */
    public function scope(): ?Scope
    {
        return $this->chosen ? $this->without('') : null;
    }

    /** The songs that have everything else: what can be chosen of a kind. */
    public function without(string $kind): Scope
    {
        $scopes = [Scope::all()];
        foreach (array_diff_key($this->chosen, [$kind => 0]) as $name => $item) {
            // The 1960s are 1961 to 1970.
            $scopes[] = $name === 'decade'
                ? Scope::years((int) $item['slug'] + 1, (int) $item['slug'] + 10)
                : Scope::term($item['id']);
        }
        return Scope::both(...$scopes);
    }
}
