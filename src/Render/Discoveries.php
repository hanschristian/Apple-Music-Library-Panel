<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\DiscoveryStore;
use MusicLibrary\Storage\Scope;

/** The lists of what is hardly heard. Each one is a block, with its first items, and a page with all of them. */
final class Discoveries
{
    /** Names, also in the texts and in the blocks, with the items of a page. */
    public const LISTS = ['half_heard' => 50, 'never_heard' => 48, 'quiet_artists' => 100];

    public static function path(string $list): string
    {
        return 'discover/' . strtr($list, '_', '-') . '/';
    }

    /** The list of an address, or null when it is another page. */
    public static function find(string $path): ?string
    {
        foreach (array_keys(self::LISTS) as $list) {
            if ($path === self::path($list)) {
                return $list;
            }
        }
        return null;
    }

    /** @return list<array<string, mixed>> */
    public static function items(DiscoveryStore $store, string $list, int $limit = -1, int $offset = 0, ?Scope $scope = null): array
    {
        return match ($list) {
            'half_heard' => $store->halfHeard($limit, $offset, $scope),
            'never_heard' => $store->neverHeard($limit, $offset, $scope),
            'quiet_artists' => $store->quietArtists($limit, $offset, $scope),
        };
    }
}
