<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\CommentStore;

/**
 * Which blocks each kind of page has, and in which place.
 *
 * Setting blocks.<page>: {"rows": [{"size": "half", "columns": [[...], [...]]}]}, where each block is
 * {"block": name, "limit": 10, "half": true, "without": ["year"]}: the last ones are the columns that its table does not show. The size of a row says how many columns it has: see SIZES.
 * In a wide column, two blocks in a row with "half" share the width. The personal texts of a page go
 * among its blocks.
 *
 * Until 0.16.0 the setting was {"left": [...], "right": [...]}, and it is still read. A page whose blocks
 * have not been changed since 0.11.0 has the ones of the earlier settings: home_layout (list of blocks), layouts.<page>.left, layouts.<page>.right, nowplaying.pages,
 * nowplaying.home_position and nowplaying.position.
 */
final class Layout
{
    public const FULL = 'full';

    /** Columns of each kind of row. In left and right, that column is narrow and the other one wide. */
    public const ROWS = [self::FULL => 1, 'half' => 2, 'left' => 2, 'right' => 2, 'third' => 3];

    private const MOST_ROWS = 60;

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
            'top_countries' => ['half', 8], 'random_album' => ['half', 0], 'plays_year' => ['half', 0],
            'half_heard' => ['half', 10], 'quiet_artists' => ['half', 10], 'never_heard' => [self::FULL, 6],
            'genres_by_year' => [self::FULL, 12], 'artists_by_year' => [self::FULL, 15],
            'votes' => ['half', 5],
        ],
        'discover' => ['half_heard' => ['half', 10], 'quiet_artists' => ['half', 10], 'never_heard' => [self::FULL, 12]],
        'history' => ['genres_by_year' => [self::FULL, 12], 'artists_by_year' => [self::FULL, 15]],
        'history_year' => [
            'year_artists' => ['half', 10], 'year_genres' => ['half', 10], 'year_albums' => ['half', 10],
            'year_songs' => ['half', 10], 'first_heard' => [self::FULL, 20],
        ],
        'votes' => ['ranking' => [self::FULL, 50], 'listened' => [self::FULL, 10]],
        'recommend' => ['accepted' => [self::FULL, 50]],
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

    /** Narrow column on the left and wide one on the right of each page. Without the first one, each block has its row. */
    public const DEFAULTS = [
        'album' => [['cover', 'last_played', 'listen', 'release', 'credits'], ['header', 'tracklist', 'notes', 'more_by']],
        'artist' => [
            ['photo', 'last_played', 'listen', 'about'],
            ['header', 'top_songs', 'last_songs', 'albums', 'appears_on', 'songs'],
        ],
        'song' => [['cover', 'vote', 'details'], ['header', 'listen', 'lyrics', 'related', 'versions']],
        'genre' => [[], [
            'header', 'last_played', 'radios', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs',
        ]],
        'language' => [[], ['header', 'last_played', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs']],
        'country' => [[], [
            'header', 'last_played', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'artists', 'albums', 'songs',
        ]],
        'decade' => [[], ['header', 'last_played', 'years', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'songs']],
        'year' => [[], ['header', 'last_played', 'albums', 'songs']],
        'playlist' => [[], ['header', 'last_played', 'listen', 'songs']],
        'artists' => [[], ['header', 'top_artists', 'last_artists', 'table']],
        'albums' => [[], ['header', 'top_albums', 'last_albums', 'gallery']],
        'compilations' => [[], ['header', 'gallery']],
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
        'discover' => [[], ['header', 'half_heard', 'quiet_artists', 'never_heard']],
        'discovery' => [[], ['header', 'list']],
        'history' => [[], ['header', 'genres_by_year', 'artists_by_year', 'year_list']],
        'history_year' => [[], ['header', 'months', 'year_artists', 'year_genres', 'year_albums', 'year_songs', 'first_heard']],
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
        'votes' => [[], ['header', 'ranking', 'listened']],
        'recommend' => [[], ['header', 'accepted']],
    ];

    /** Blocks at the end of the wide column that go below both columns. */
    private const BELOW = ['artist' => ['appears_on', 'songs'], 'album' => ['more_by']];

    public const HOME = [
        'header', 'nowplaying', 'recent_added', 'top_songs', 'recent_played', 'top_albums', 'top_artists', 'top_genres',
        'listening_year', 'on_this_day', 'rediscover', 'decades', 'radios', 'loved_recent', 'top_countries',
        'random_album', 'votes',
    ];

    /** Blocks of the home page that any other page can have. In SCOPED they are about the songs of the page. */
    public const GENERAL = [
        'nowplaying', 'recent_added', 'recent_played', 'top_artists', 'top_genres', 'top_countries', 'listening_year',
        'on_this_day', 'rediscover', 'decades', 'radios', 'loved_recent', 'random_album', 'plays_year',
        'half_heard', 'never_heard', 'quiet_artists', 'genres_by_year', 'artists_by_year',
    ];

    /** Pages about some songs of the library, and the general blocks that say nothing there. */
    private const SCOPED = [
        'album' => [
            'recent_added', 'random_album', 'decades', 'half_heard', 'never_heard', 'quiet_artists', 'genres_by_year', 'artists_by_year',
        ],
        'artist' => ['top_artists', 'quiet_artists', 'artists_by_year'], 'song' => ['top_artists', 'quiet_artists', 'artists_by_year'],
        'genre' => [], 'language' => [], 'country' => ['top_countries'], 'decade' => ['decades'], 'year' => ['decades'],
        'playlist' => [], 'folder' => [], 'loved' => ['loved_recent'], 'combine' => [],
    ];

    /** Blocks that only the pages in SCOPED can have. */
    private const OF_SONGS = ['last_played', 'top_albums', 'top_songs', 'last_albums', 'last_songs'];

    /** Blocks that are not the same the next day. */
    private const DAILY = ['listening_year', 'on_this_day', 'rediscover', 'random_album'];

    /** Pages that share the blocks of another one. */
    private const BLOCKS = [
        'genre' => 'term', 'grouping' => 'term', 'language' => 'term', 'country' => 'term',
        'artists' => 'listing', 'albums' => 'listing', 'compilations' => 'listing', 'songs' => 'listing', 'genres' => 'listing',
        'terms' => 'listing',
    ];

    /** Blocks on every page of a list. The others are only on the first one. */
    private const EVERY_PAGE = ['header', 'songs', 'table', 'gallery', 'list', 'cover', 'photo', 'listen', 'plays'];

    /** @param array<string, mixed> $settings */
    public function __construct(private readonly array $settings)
    {
    }

    /** Whether a page is about some songs of the library: $page['scope'] says which. */
    public static function isScoped(string $page): bool
    {
        return isset(self::SCOPED[self::type($page)]);
    }

    /** Name of the file in templates/blocks/ with the blocks of a page. */
    public static function blocks(string $page): string
    {
        return self::BLOCKS[$page] ?? $page;
    }

    /**
     * @param list<array<string, mixed>> $texts of the page, from OwnStore::texts()
     * @return list<array{size: string, columns: list<list<array<string, mixed>>>}>
     */
    public function rows(string $page, bool $firstPage = true, array $texts = []): array
    {
        $rows = $this->arrangement($page);
        if ($firstPage) {
            return self::withTexts($rows, $texts);
        }
        $every = static fn (array $b): bool => in_array($b['block'], self::EVERY_PAGE, true);
        foreach ($rows as &$row) {
            $row['columns'] = array_map(static fn (array $c): array => array_values(array_filter($c, $every)), $row['columns']);
        }
        return $rows;
    }

    public function has(string $page, string $block): bool
    {
        return in_array($block, $this->names($page), true);
    }

    /** @return list<string> the blocks that a page has, in order */
    public function names(string $page): array
    {
        return array_column(self::inside($this->arrangement($page)), 'block');
    }

    /** @param list<array{size: string, columns: list<list<array<string, mixed>>>}> $rows @return list<array<string, mixed>> their blocks */
    public static function inside(array $rows): array
    {
        return array_merge(...array_map(static fn (array $row): array => array_merge(...$row['columns']), $rows), ...[[]]);
    }

    /** Whether some page has a block that is not the same the next day, besides the home page. */
    public function changesDaily(): bool
    {
        foreach ($this->settings as $name => $value) {
            $page = str_starts_with($name, 'blocks.') && $value !== null ? substr($name, strlen('blocks.')) : '';
            if (isset(self::DEFAULTS[$page]) && array_intersect(self::DAILY, $this->names($page))) {
                return true;
            }
        }
        return false;
    }

    /** @return list<string> the blocks that belong to a kind of page */
    public static function own(string $page): array
    {
        $page = self::type($page);
        return $page === 'home' ? self::HOME : array_merge(...self::DEFAULTS[$page]);
    }

    /** Whether the comments of the visitors are at the end of the page. */
    public static function hasComments(string $page): bool
    {
        return in_array(self::type($page), CommentStore::PAGES, true);
    }

    /** @return list<string> every block that a page can have */
    public static function catalogue(string $page): array
    {
        $page = self::type($page);
        $isScoped = isset(self::SCOPED[$page]);
        return array_values(array_unique([
            ...self::own($page), ...($isScoped ? self::OF_SONGS : []), ...array_diff(self::GENERAL, self::SCOPED[$page] ?? []),
        ]));
    }

    /** @return list<string> columns of the table of a block that can be hidden, or nothing */
    public static function columns(string $page, string $block): array
    {
        $page = self::type($page);
        return match (true) {
            $block === 'quiet_artists' => ['songs', 'plays'],
            "$page.$block" === 'album.tracklist' => ['artist', 'plays', 'time'],
            "$page.$block" === 'loved.songs' => ['artist', 'album', 'source'],
            "$page.$block" === 'artists.table' => ['country', 'albums', 'songs', 'plays'],
            in_array("$page.$block", ['albums.gallery', 'compilations.gallery'], true) => ['artist', 'year', 'genres'],
            "$page.$block" === 'year.songs' => ['artist', 'album', 'time', 'plays'],
            $block === 'songs' || "$page.$block" === 'songs.table' => ['artist', 'album', 'year', 'time', 'plays'],
            default => [],
        };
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
     * The rows of a kind of page, without the texts. Those that have no blocks are there too.
     *
     * @return list<array{size: string, columns: list<list<array<string, mixed>>>}> each block has a limit when it is a list
     */
    public function arrangement(string $page): array
    {
        $page = self::type($page);
        $saved = $this->settings["blocks.$page"] ?? null;
        $known = array_flip(self::catalogue($page));
        $rows = [];
        foreach (array_slice($saved['rows'] ?? $this->earlierRows($page, $saved), 0, self::MOST_ROWS) as $row) {
            $size = isset(self::ROWS[$row['size'] ?? '']) ? $row['size'] : self::FULL;
            $columns = [];
            foreach ($row['columns'] ?? [] as $items) {
                $blocks = [];
                foreach ($items as $item) {
                    if (!isset($known[$item['block']])) {
                        continue;
                    }
                    unset($known[$item['block']]);
                    $limit = self::size($page, $item['block'])[1];
                    $blocks[] = ['block' => $item['block']] + ($limit ? ['limit' => $item['limit'] ?? $limit] : [])
                        + (empty($item['half']) ? [] : ['half' => true])
                        + (empty($item['without']) ? [] : ['without' => array_values(array_intersect(self::columns($page, $item['block']), $item['without']))]);
                }
                $columns[] = $blocks;
            }
            // A row whose blocks are no longer in the program goes with them.
            if (array_filter($columns) || !array_filter($row['columns'] ?? [])) {
                $rows[] = ['size' => $size, 'columns' => self::fit($columns, $size)];
            }
        }
        return $rows;
    }

    /**
     * Columns for a kind of row. The blocks of the ones that it does not have go to the last one.
     *
     * @param list<list<array<string, mixed>>> $columns
     * @return list<list<array<string, mixed>>>
     */
    public static function fit(array $columns, string $size): array
    {
        $total = self::ROWS[$size];
        $rest = array_splice($columns, $total);
        $columns = array_pad($columns, $total, []);
        array_push($columns[$total - 1], ...array_merge(...$rest, ...[[]]));
        return $columns;
    }

    /** Whether two blocks can share the width of a column. */
    public static function isWide(string $size, int $column): bool
    {
        return $size === self::FULL || ($size === 'left' && $column === 1) || ($size === 'right' && $column === 0);
    }

    /**
     * Puts the texts of a page among its blocks. The place of a text is "after" a block, first in the "column-<n>"
     * of the row of a block, or in a "row" of its own under the one of a block. One whose block has gone has a row under the first one.
     *
     * @param list<array{size: string, columns: list<list<array<string, mixed>>>}> $rows
     * @param list<array<string, mixed>> $texts
     * @return list<array{size: string, columns: list<list<array<string, mixed>>>, own?: bool}> own: it only has texts
     */
    public static function withTexts(array $rows, array $texts): array
    {
        $rowOf = [];
        foreach ($rows as $number => $row) {
            foreach (array_merge(...$row['columns']) as $block) {
                $rowOf[$block['block']] = $number;
            }
        }
        $places = [];
        foreach ($texts as $text) {
            $row = $text['after'] === '' ? -1 : $rowOf[$text['after']] ?? null;
            $place = $row === null || $row === -1 ? 'row' : $text['place'];
            $places[$row ?? 0][$place . ($place === 'after' ? " {$text['after']}" : '')][] = ['block' => "text-{$text['id']}", 'text' => $text];
        }
        $own = static fn (int $row): array => array_map(
            static fn (array $text): array => ['size' => self::FULL, 'columns' => [[$text]], 'own' => true],
            $places[$row]['row'] ?? []
        );
        $all = $own(-1);
        foreach ($rows as $number => $row) {
            foreach ($row['columns'] as $n => $blocks) {
                $column = $places[$number]["column-$n"] ?? [];
                foreach ($blocks as $block) {
                    array_push($column, $block, ...$places[$number]["after {$block['block']}"] ?? []);
                }
                $row['columns'][$n] = $column;
            }
            array_push($all, $row, ...$own($number));
        }
        return $all;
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
            ?? (in_array($block, self::own($page), true) ? null : self::TOPS[$block] ?? self::SIZES['home'][$block] ?? null)
            ?? [self::FULL, 0];
    }

    /**
     * Rows of a page that has a left and a right column.
     *
     * @param array{left?: list<array<string, mixed>>, right?: list<array<string, mixed>>}|null $columns
     * @return list<array{size: string, columns: list<list<array<string, mixed>>>}>
     */
    private function earlierRows(string $page, ?array $columns): array
    {
        $isDefault = $columns === null && !isset($this->settings["layouts.$page.left"]) && !isset($this->settings["layouts.$page.right"]);
        $columns ??= $this->earlierColumns($page);
        [$left, $right] = array_map(static fn (array $items): array => array_values(array_filter(
            array_map(static fn (string|array $i): array => is_string($i) ? ['block' => $i] : $i, $items),
            static fn (array $i): bool => $i['enabled'] ?? true
        )), [$columns['left'] ?? [], $columns['right'] ?? []]);
        $below = $left && $isDefault ? self::BELOW[$page] ?? [] : [];
        $isBelow = static fn (array $item): bool => in_array($item['block'], $below, true);
        $groups = [];
        $last = null;
        foreach ($right as $item) {
            $size = $isBelow($item) ? self::FULL : self::size($page, $item['block'])[0];
            if ($size === self::FULL || $size !== $last) {
                $groups[] = ['size' => $size, 'items' => []];
            }
            $groups[count($groups) - 1]['items'][] = $item;
            $last = $size;
        }
        $rows = $wide = [];
        foreach ($groups as ['size' => $size, 'items' => $items]) {
            $isOne = count($items) === 1;
            if ($left && !$isBelow($items[0])) {
                array_push($wide, ...array_map(static fn (array $i): array => $i + ($isOne ? [] : ['half' => true]), $items));
                continue;
            }
            $size = $isOne ? self::FULL : $size;
            $spread = array_fill(0, self::ROWS[$size], []);
            foreach ($items as $n => $item) {
                $spread[$n % count($spread)][] = $item;
            }
            $rows[] = ['size' => $size, 'columns' => $spread];
        }
        return $left ? [['size' => 'left', 'columns' => [$left, $wide]], ...$rows] : $rows;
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
}
