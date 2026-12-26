<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Which blocks each kind of page has, in which column and in which order.
 *
 * Setting blocks.<page>: {"left": [...], "right": [...]}, where each block is {"block": name, "limit": 10}.
 * A page without blocks on the left has one column. The personal texts of a page go among its blocks.
 *
 * A page whose blocks have not been changed on the website still has the ones of the earlier settings:
 * home_layout (list of blocks), layouts.<page>.left, layouts.<page>.right, nowplaying.pages,
 * nowplaying.home_position and nowplaying.position.
 */
final class Layout
{
    private const FULL = 'full';

    /** Consecutive blocks of these sizes share a row. The value is its CSS class. */
    private const ROWS = ['half' => 'duo', 'third' => 'trio'];

    private const TOPS = [
        'top_albums' => ['half', 10], 'top_songs' => ['half', 10],
        'last_albums' => ['half', 10], 'last_songs' => ['half', 10],
    ];

    /** Blocks that are not of full width, or that have a limit. */
    private const SIZES = [
        'home' => [
            'recent_added' => [self::FULL, 12], 'top_songs' => ['half', 10], 'recent_played' => ['half', 10],
            'top_albums' => ['third', 5], 'top_artists' => ['third', 5], 'top_genres' => ['third', 5],
            'listening_year' => ['half', 0], 'on_this_day' => ['half', 6], 'rediscover' => [self::FULL, 6],
            'decades' => ['half', 0], 'radios' => ['half', 5], 'loved_recent' => ['half', 6],
            'top_countries' => ['half', 8], 'random_album' => ['half', 0],
        ],
        'album' => ['more_by' => [self::FULL, 12]],
        'artist' => ['top_songs' => ['half', 10], 'last_songs' => ['half', 10]],
        'song' => ['related' => [self::FULL, 8]],
        'term' => self::TOPS,
        'decade' => self::TOPS,
        'year' => self::TOPS,
        'artists' => ['top_artists' => ['half', 10], 'last_artists' => ['half', 10]],
        'albums' => ['top_albums' => ['half', 10], 'last_albums' => ['half', 10]],
        'songs' => ['top_songs' => ['half', 10], 'last_songs' => ['half', 10]],
        'genres' => ['top_genres' => ['half', 10], 'last_genres' => ['half', 10]],
        'combine' => [
            'top_songs' => ['half', 10], 'top_albums' => ['half', 10], 'last_songs' => ['half', 10],
            'last_albums' => ['half', 10], 'top_artists' => ['half', 10], 'plays_year' => ['half', 0],
        ],
        'charts' => ['periods' => [self::FULL, 25], 'recent_played' => [self::FULL, 15]],
        'personal' => ['charts' => [self::FULL, 5], 'loved' => [self::FULL, 10]],
        'stats' => [
            'genres' => ['half', 10], 'decades' => ['half', 10], 'languages' => ['half', 10], 'countries' => ['half', 10],
            'added_year' => ['half', 10], 'added_month' => ['half', 10], 'listen_year' => ['half', 10],
        ],
    ];

    /** Left and right column of each page. */
    public const DEFAULTS = [
        'album' => [['cover', 'listen', 'release', 'credits'], ['header', 'tracklist', 'notes', 'more_by']],
        'artist' => [
            ['photo', 'listen', 'about'],
            ['header', 'top_songs', 'last_songs', 'albums', 'appears_on', 'songs'],
        ],
        'song' => [['cover', 'details'], ['header', 'listen', 'lyrics', 'related', 'versions']],
        'genre' => [[], [
            'header', 'radios', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs',
        ]],
        'language' => [[], ['header', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs']],
        'country' => [[], [
            'header', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'artists', 'albums', 'songs',
        ]],
        'decade' => [[], ['header', 'years', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'songs']],
        'year' => [[], ['header', 'albums', 'songs']],
        'playlist' => [[], ['header', 'listen', 'songs']],
        'artists' => [[], ['header', 'top_artists', 'last_artists', 'table']],
        'albums' => [[], ['header', 'top_albums', 'last_albums', 'gallery']],
        'songs' => [[], ['header', 'top_songs', 'last_songs', 'table']],
        'genres' => [[], ['header', 'top_genres', 'last_genres', 'list']],
        'combine' => [[], [
            'header', 'breakdown', 'top_artists', 'plays_year', 'top_albums', 'top_songs', 'songs',
        ]],
        'charts' => [[], ['header', 'periods', 'recent_played']],
        'personal' => [[], ['header', 'charts', 'loved']],
        'terms' => [[], ['header', 'list']],
        'dates' => [[], ['header', 'decades']],
        'explore' => [[], ['header', 'sections']],
        'stats' => [[], [
            'header', 'genres', 'decades', 'languages', 'countries', 'added_year', 'added_month', 'listen_year',
        ]],
        'loved' => [[], ['header', 'albums', 'songs']],
        'recent' => [[], ['header', 'plays']],
        'radios' => [[], ['header', 'stations']],
        'statistic' => [[], ['header', 'values']],
        'radio' => [[], ['header', 'details']],
        'playlists' => [[], ['header', 'tree']],
        'folder' => [[], ['header', 'playlists']],
        'credits' => [[], ['header', 'photos']],
        'own' => [[], ['header', 'content']],
    ];

    public const HOME = [
        'header', 'nowplaying', 'recent_added', 'top_songs', 'recent_played', 'top_albums', 'top_artists', 'top_genres',
        'listening_year', 'on_this_day', 'rediscover', 'decades', 'radios', 'loved_recent', 'top_countries',
        'random_album',
    ];

    /** Blocks that a page can have, although it does not have them by default. */
    private const EXTRA = [
        'year' => ['top_albums', 'top_songs', 'last_albums', 'last_songs'],
        'combine' => ['last_albums', 'last_songs'],
    ];

    /** Blocks of the home page, about the whole library, that any other page can have. */
    public const GENERAL = [
        'nowplaying', 'recent_added', 'recent_played', 'top_artists', 'top_genres', 'top_countries', 'listening_year',
        'on_this_day', 'rediscover', 'decades', 'radios', 'loved_recent', 'random_album',
    ];

    /** Blocks that are not the same the next day. */
    private const DAILY = ['listening_year', 'on_this_day', 'rediscover', 'random_album'];

    /** Pages that share the blocks of another one. */
    private const BLOCKS = [
        'genre' => 'term', 'grouping' => 'term', 'language' => 'term', 'country' => 'term',
        'artists' => 'listing', 'albums' => 'listing', 'songs' => 'listing', 'genres' => 'listing',
        'terms' => 'listing',
    ];

    /** Blocks on every page of a list. The others are only on the first one. */
    private const EVERY_PAGE = ['header', 'songs', 'table', 'gallery', 'list', 'cover', 'photo', 'listen', 'plays'];

    /** @param array<string, mixed> $settings */
    public function __construct(private readonly array $settings)
    {
    }

    /** Name of the file in templates/blocks/ with the blocks of a page. */
    public static function blocks(string $page): string
    {
        return self::BLOCKS[$page] ?? $page;
    }

    /**
     * @param list<array<string, mixed>> $texts of the page, from OwnStore::texts()
     * @return array{left: list<array{class: ?string, blocks: list<array<string, mixed>>}>,
     *     right: list<array{class: ?string, blocks: list<array<string, mixed>>}>}
     */
    public function rows(string $page, bool $firstPage = true, array $texts = []): array
    {
        $columns = $this->columns($page);
        if ($firstPage) {
            $columns = self::withTexts($columns, $texts, $page === 'home');
        } else {
            $every = static fn (array $b): bool => in_array($b['block'], self::EVERY_PAGE, true);
            $columns = array_map(static fn (array $blocks): array => array_filter($blocks, $every), $columns);
        }
        return array_map(fn (array $blocks): array => self::group(array_map(
            static fn (array $b): array => $b + ['size' => self::size($page, $b['block'])[0]],
            $blocks
        )), $columns);
    }

    public function has(string $page, string $block): bool
    {
        return in_array($block, array_column(array_merge(...array_values($this->columns($page))), 'block'), true);
    }

    /** Whether some page has a block that is not the same the next day, besides the home page. */
    public function changesDaily(): bool
    {
        foreach ($this->settings as $name => $value) {
            if (str_starts_with($name, 'blocks.') && is_array($value)
                && array_intersect(self::DAILY, array_column(array_merge(...array_values($value)), 'block'))) {
                return true;
            }
        }
        return false;
    }

    /** @return list<string> the blocks that belong to a kind of page */
    public static function own(string $page): array
    {
        $page = self::type($page);
        return $page === 'home' ? self::HOME : [...array_merge(...self::DEFAULTS[$page]), ...self::EXTRA[$page] ?? []];
    }

    /** @return list<string> every block that a page can have */
    public static function catalogue(string $page): array
    {
        return array_values(array_unique([...self::own($page), ...self::GENERAL]));
    }

    /** Kind of page whose blocks are arranged together: groupings have the layout of genres. */
    public static function type(string $page): string
    {
        return $page === 'grouping' ? 'genre' : $page;
    }

    /** Name in the languages of a block of a kind of page. The same name can be another thing on another page. */
    public static function label(string $page, string $block): string
    {
        return $page === 'stats' && $block !== 'header' && in_array($block, self::own($page), true)
            ? "modules.stats.charts.$block.title"
            : "panel.blocks.$block";
    }

    /**
     * The blocks of each column, in order.
     *
     * @return array{left: list<array<string, mixed>>, right: list<array<string, mixed>>} each block has a limit when it is a list
     */
    public function columns(string $page): array
    {
        $page = self::type($page);
        $columns = $this->settings["blocks.$page"] ?? $this->earlierColumns($page);
        $known = self::catalogue($page);
        return array_map(static function (array $items) use ($page, $known): array {
            $blocks = [];
            foreach ($items as $item) {
                $item = is_string($item) ? ['block' => $item] : $item;
                if (($item['enabled'] ?? true) && in_array($item['block'], $known, true)) {
                    $limit = self::size($page, $item['block'])[1];
                    $blocks[] = ['block' => $item['block']] + ($limit ? ['limit' => $item['limit'] ?? $limit] : []);
                }
            }
            return $blocks;
        }, ['left' => $columns['left'] ?? [], 'right' => $columns['right'] ?? []]);
    }

    /**
     * Puts the texts of a page in its columns. One whose place has gone is the last one of its column.
     *
     * @param array{left: list<array<string, mixed>>, right: list<array<string, mixed>>} $columns
     * @param list<array<string, mixed>> $texts
     * @return array{left: list<array<string, mixed>>, right: list<array<string, mixed>>}
     */
    public static function withTexts(array $columns, array $texts, bool $isOneColumn = false): array
    {
        $places = ['left' => [], 'right' => []];
        $sides = array_fill_keys(array_column($columns['left'], 'block'), 'left')
            + array_fill_keys(array_column($columns['right'], 'block'), 'right');
        foreach ($texts as $text) {
            // A text follows its block to the other column.
            $side = $isOneColumn ? 'right' : $sides[$text['after']] ?? $text['side'];
            $known = $text['after'] === '' || isset($sides[$text['after']]);
            $places[$side][$known ? $text['after'] : ' '][] = ['block' => "text-{$text['id']}", 'text' => $text];
        }
        foreach ($columns as $side => $blocks) {
            $column = $places[$side][''] ?? [];
            foreach ($blocks as $block) {
                array_push($column, $block, ...$places[$side][$block['block']] ?? []);
            }
            $columns[$side] = [...$column, ...$places[$side][' '] ?? []];
        }
        return $columns;
    }

    /** Order of the lists of a page, and what they show. */
    public function option(string $page, string $name, string $default): string
    {
        return (string) ($this->settings["layouts.$page.$name"] ?? $default);
    }

    /** @return array{0: string, 1: int} width of a block, and items that it shows when the settings do not say it. 0: it is not a list */
    private static function size(string $page, string $block): array
    {
        return self::SIZES[$page][$block] ?? self::SIZES[self::blocks($page)][$block]
            ?? (in_array($block, self::own($page), true) ? null : self::SIZES['home'][$block] ?? null) ?? [self::FULL, 0];
    }

    /** @return array{left: list<string|array<string, mixed>>, right: list<string|array<string, mixed>>} */
    private function earlierColumns(string $page): array
    {
        $playing = in_array($page, $this->settings['nowplaying.pages'] ?? ['home'], true) ? ['nowplaying'] : [];
        $name = static fn (string|array $item): string => is_string($item) ? $item : $item['block'];
        if ($page === 'home') {
            $blocks = $this->settings['home_layout'] ?? self::HOME;
            $isOn = static fn (string|array $b): bool => is_string($b) || ($b['enabled'] ?? true);
            $on = array_values(array_filter($blocks, $isOn));
            $others = array_values(array_filter($on, static fn (string|array $b): bool => $name($b) !== 'nowplaying'));
            $at = match ($this->settings['nowplaying.home_position'] ?? 'after_header') {
                'top' => 0,
                'bottom' => count($others),
                default => $others && $name($others[0]) === 'header' ? 1 : 0,
            };
            array_splice($others, $at, 0, count($on) > count($others) ? $playing : []);
            return ['left' => [], 'right' => $others];
        }
        $left = $this->settings["layouts.$page.left"] ?? self::DEFAULTS[$page][0];
        $right = $this->settings["layouts.$page.right"] ?? self::DEFAULTS[$page][1];
        $position = $this->settings['nowplaying.position'] ?? 'left_top';
        if ($left && $position === 'left_bottom') {
            $left = [...$left, ...$playing];
        } elseif ($left && $position !== 'right_top') {
            array_splice($left, (int) in_array($name($left[0]), ['cover', 'photo'], true), 0, $playing);
        } else {
            array_splice($right, (int) ($right && $name($right[0]) === 'header'), 0, $playing);
        }
        return ['left' => $left, 'right' => $right];
    }

    /**
     * @param array<array<string, mixed>> $blocks
     * @return list<array{class: ?string, blocks: list<array<string, mixed>>}>
     */
    private static function group(array $blocks): array
    {
        $rows = [];
        $last = null;
        foreach ($blocks as $block) {
            if ($block['size'] !== self::FULL && $block['size'] === $last) {
                $rows[count($rows) - 1]['blocks'][] = $block;
            } else {
                $rows[] = ['class' => self::ROWS[$block['size']] ?? null, 'blocks' => [$block]];
            }
            $last = $block['size'];
        }
        return $rows;
    }
}
