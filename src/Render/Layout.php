<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Which blocks each kind of page has, in which column and in which order.
 *
 * Settings: home_layout (list of blocks), layouts.<page>.left and layouts.<page>.right (lists of
 * blocks), and nowplaying.pages, nowplaying.home_position and nowplaying.position. Each block is
 * {"block": name, "enabled": true, "limit": 10}. A page without blocks on the left has one column.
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
        'charts' => ['periods' => [self::FULL, 25], 'recent_played' => [self::FULL, 15]],
        'personal' => ['charts' => [self::FULL, 5], 'loved' => [self::FULL, 10]],
    ];

    /** Left and right column of each page. */
    public const DEFAULTS = [
        'album' => [['cover', 'listen', 'release', 'credits'], ['header', 'tracklist', 'notes', 'more_by']],
        'artist' => [
            ['photo', 'listen', 'about'],
            ['header', 'top_songs', 'last_songs', 'albums', 'appears_on', 'songs'],
        ],
        'song' => [['cover', 'listen', 'details'], ['header', 'lyrics', 'related', 'versions']],
        'genre' => [[], [
            'header', 'radios', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs',
        ]],
        'language' => [[], ['header', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs']],
        'country' => [[], [
            'header', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'artists', 'albums', 'songs',
        ]],
        'decade' => [[], ['header', 'years', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'songs']],
        'year' => [[], ['header', 'albums', 'songs']],
        'playlist' => [[], ['header', 'songs']],
        'artists' => [[], ['header', 'top_artists', 'last_artists', 'table']],
        'albums' => [[], ['header', 'top_albums', 'last_albums', 'gallery']],
        'songs' => [[], ['header', 'top_songs', 'last_songs', 'table']],
        'genres' => [[], ['header', 'top_genres', 'last_genres', 'list']],
        'charts' => [[], ['header', 'periods', 'recent_played']],
        'personal' => [[], ['header', 'charts', 'loved']],
    ];

    public const HOME = [
        'header', 'nowplaying', 'recent_added', 'top_songs', 'recent_played', 'top_albums', 'top_artists', 'top_genres',
        'listening_year', 'on_this_day', 'rediscover', 'decades', 'radios', 'loved_recent', 'top_countries',
        'random_album',
    ];

    /** Blocks that a page can have, although it does not have them by default. */
    private const EXTRA = ['year' => ['top_albums', 'top_songs', 'last_albums', 'last_songs']];

    /** Pages that can show the song that plays. */
    public const PLAYING = [
        'home', 'album', 'song', 'artist', 'genre', 'decade', 'year', 'language', 'country', 'playlist', 'charts',
        'personal',
    ];

    /** Pages that share the blocks of another one. */
    private const BLOCKS = [
        'genre' => 'term', 'grouping' => 'term', 'language' => 'term', 'country' => 'term',
        'artists' => 'listing', 'albums' => 'listing', 'songs' => 'listing', 'genres' => 'listing',
    ];

    /** Blocks on every page of a list. The others are only on the first one. */
    private const EVERY_PAGE = ['header', 'songs', 'table', 'gallery', 'list', 'cover', 'photo', 'listen'];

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
     * @return array{left: list<array{class: ?string, blocks: list<array<string, mixed>>}>,
     *     right: list<array{class: ?string, blocks: list<array<string, mixed>>}>}
     */
    public function rows(string $page, bool $firstPage = true): array
    {
        [$left, $right] = $page === 'home' ? [[], $this->home()] : $this->columns($page);
        if (!$firstPage) {
            $every = static fn (array $b): bool => in_array($b['block'], self::EVERY_PAGE, true);
            [$left, $right] = [array_filter($left, $every), array_filter($right, $every)];
        }
        return ['left' => self::group($left), 'right' => self::group($right)];
    }

    public function has(string $page, string $block): bool
    {
        $blocks = $page === 'home' ? $this->home() : array_merge(...$this->columns($page));
        return in_array($block, array_column($blocks, 'block'), true);
    }

    /** @return list<string> every block that a page can have */
    public static function catalogue(string $page): array
    {
        return $page === 'home'
            ? self::HOME
            : array_values(array_unique([...array_merge(...self::DEFAULTS[$page]), ...self::EXTRA[$page] ?? []]));
    }

    /** Items that a block shows when the settings do not say it. 0: it is not a list. */
    public static function limit(string $page, string $block): int
    {
        return (self::SIZES[$page][$block] ?? self::SIZES[self::blocks($page)][$block] ?? [self::FULL, 0])[1];
    }

    /**
     * The blocks that are on a page, to change them in the panel. The home page only has the right
     * column, with the blocks that are switched off too.
     *
     * @return array{left: list<array<string, mixed>>, right: list<array<string, mixed>>}
     */
    public function editable(string $page): array
    {
        $known = self::catalogue($page);
        $columns = [];
        foreach (['left' => 0, 'right' => 1] as $column => $i) {
            $items = $page === 'home'
                ? ($i ? $this->settings['home_layout'] ?? self::HOME : [])
                : $this->settings["layouts.$page.$column"] ?? self::DEFAULTS[$page][$i];
            $columns[$column] = [];
            foreach ($items as $item) {
                $item = (is_string($item) ? ['block' => $item] : $item) + ['enabled' => true];
                if (in_array($item['block'], $known, true) && ($page === 'home' || $item['enabled'])) {
                    $limit = self::limit($page, $item['block']);
                    $columns[$column][] = $item + ($limit ? ['limit' => $limit] : []);
                }
            }
        }
        if ($page === 'home') {
            foreach (array_diff($known, array_column($columns['right'], 'block')) as $block) {
                $limit = self::limit($page, $block);
                $columns['right'][] = ['block' => $block, 'enabled' => false] + ($limit ? ['limit' => $limit] : []);
            }
        }
        return $columns;
    }

    /** Order of the lists of a page, and what they show. */
    public function option(string $page, string $name, string $default): string
    {
        return (string) ($this->settings["layouts.$page.$name"] ?? $default);
    }

    /** @return list<array<string, mixed>> */
    private function home(): array
    {
        $blocks = $this->entries('home', $this->settings['home_layout'] ?? self::HOME);
        $playing = array_filter($blocks, static fn (array $b): bool => $b['block'] === 'nowplaying');
        $others = array_values(array_diff_key($blocks, $playing));
        if (!$playing || !$this->showsPlaying('home')) {
            return $others;
        }
        $at = match ($this->settings['nowplaying.home_position'] ?? 'after_header') {
            'top' => 0,
            'bottom' => count($others),
            default => ($others[0]['block'] ?? '') === 'header' ? 1 : 0,
        };
        array_splice($others, $at, 0, array_values($playing));
        return $others;
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} */
    private function columns(string $page): array
    {
        // Groupings have the layout of genres.
        $page = $page === 'grouping' ? 'genre' : $page;
        $columns = [
            $this->entries($page, $this->settings["layouts.$page.left"] ?? self::DEFAULTS[$page][0]),
            $this->entries($page, $this->settings["layouts.$page.right"] ?? self::DEFAULTS[$page][1]),
        ];
        if ($this->showsPlaying($page)) {
            $position = $this->settings['nowplaying.position'] ?? 'left_top';
            $column = $columns[0] && $position !== 'right_top' ? 0 : 1;
            $first = $columns[$column][0]['block'] ?? '';
            $at = $column === 0 && $position === 'left_bottom'
                ? count($columns[0])
                : (int) in_array($first, ['cover', 'photo', 'header'], true);
            array_splice($columns[$column], $at, 0, $this->entries($page, ['nowplaying']));
        }
        return $columns;
    }

    private function showsPlaying(string $page): bool
    {
        return in_array($page, $this->settings['nowplaying.pages'] ?? ['home'], true);
    }

    /**
     * @param list<string|array<string, mixed>> $items
     * @return list<array<string, mixed>> the blocks that are switched on, with their size and limit
     */
    private function entries(string $page, array $items): array
    {
        $entries = [];
        foreach ($items as $item) {
            $item = is_string($item) ? ['block' => $item] : $item;
            if ($item['enabled'] ?? true) {
                [$size, $limit] = self::SIZES[$page][$item['block']]
                    ?? self::SIZES[self::blocks($page)][$item['block']] ?? [self::FULL, 0];
                $entries[] = $item + ['size' => $size, 'limit' => $limit];
            }
        }
        return $entries;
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
