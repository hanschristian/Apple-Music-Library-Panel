<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\CommentStore;
use MusicLibrary\Storage\Order;
use MusicLibrary\Sync\Text;

/**
 * Which blocks each kind of page has, and in which place.
 *
 * Setting blocks.<page>: {"rows": [{"size": "half", "columns": [[...], [...]]}]}, where each block is
 * {"block": name, "limit": 10, "half": true, "without": ["year"], "order": "plays-desc", "periods": true,
 * "view": "list"}. "without" has the columns that its table does not show, and "view" is one of VIEWS. What is the usual thing of that block is left out: see plain(). The size
 * of a row says how many columns it has: see ROWS.
 * In a wide column, two blocks in a row with "half" share the width. The personal texts of a page go
 * among its blocks.
 *
 * Until 0.16.0 the setting was {"left": [...], "right": [...]}, and it is still read. A page whose blocks
 * have not been changed since 0.11.0 has the ones of the earlier settings: home_layout (list of blocks), layouts.<page>.left, layouts.<page>.right, nowplaying.pages,
 * nowplaying.home_position and nowplaying.position. The blocks that had another name until 0.38.0 are in RENAMED.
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

    /** Most played of each period, by the name of the block. */
    public const CHARTS = ['chart_week' => 'week', 'chart_month' => 'month', 'chart_year' => 'year', 'chart_all' => 'all'];

    /** Lists with every album or song of the page: a visitor can sort them and see their other pages. */
    public const LISTS = ['albums', 'songs'];

    /** Blocks whose items go on in other pages. */
    public const PAGED = [...self::LISTS, 'table'];

    /** How a block can show its items. The first one is the usual one, except in USUAL_VIEWS. */
    private const VIEWS = [
        'recent_added' => ['grid', 'list'], 'rediscover' => ['grid', 'list'], 'never_heard' => ['grid', 'list'],
        'albums' => ['grid', 'list'], 'loved' => ['grid', 'list'], 'more_by' => ['grid', 'list'], 'appears_on' => ['grid', 'list'],
        'top_albums' => ['list', 'grid'], 'last_albums' => ['list', 'grid'], 'half_heard' => ['list', 'grid'],
        'year_albums' => ['list', 'grid'], 'chart_week' => ['list', 'grid'], 'chart_month' => ['list', 'grid'],
        'chart_year' => ['list', 'grid'], 'chart_all' => ['list', 'grid'], 'recent_played' => ['table', 'list'],
    ];
    private const USUAL_VIEWS = ['home.recent_played' => 'list'];

    /** The list whose pages are in the address of each kind of page, such as songs/page/2/. The others have them in the query. */
    private const MAIN = [
        'albums' => 'albums', 'compilations' => 'albums', 'songs' => 'songs', 'artist' => 'songs', 'genre' => 'songs',
        'language' => 'songs', 'country' => 'songs', 'decade' => 'songs', 'year' => 'songs', 'playlist' => 'songs',
        'loved' => 'songs', 'combine' => 'songs', 'recent' => 'songs',
    ];

    /** Usual order of the lists. Null: the page has one of its own, which is no column. */
    private const ORDERS = [
        'songs' => ['decade' => 'year-desc', 'playlist' => 'position-asc', 'loved' => null, 'recent' => 'heard-desc'],
        'albums' => [
            'artist' => 'year-asc', 'song' => 'year-asc', 'decade' => 'year-desc', 'genre' => 'artist-asc', 'language' => 'artist-asc',
            'country' => 'artist-asc', 'year' => 'artist-asc', 'playlist' => 'artist-asc', 'folder' => 'artist-asc', 'combine' => 'artist-asc',
        ],
    ];
    private const USUAL_ORDERS = ['songs' => 'title-asc', 'albums' => 'added-desc', 'table' => 'artist-asc'];
    private const USUAL_ORDER = 'name-asc';

    /** Orders that were a setting until 0.38.0. */
    private const EARLIER_ORDERS = [
        'artist.albums' => ['layouts.artist.album_order', ['year_asc' => 'year-asc', 'year_desc' => 'year-desc', 'plays' => 'plays-desc']],
        'artist.songs' => ['layouts.artist.song_order', ['title' => 'title-asc', 'plays' => 'plays-desc']],
        'genre.songs' => ['layouts.genre.song_order', ['title' => 'title-asc', 'plays' => 'plays-desc', 'year' => 'year-desc']],
    ];

    /** Columns that the tables do not show unless the owner wants them. */
    private const HIDDEN = ['loved.songs' => ['year', 'time', 'plays'], 'year.songs' => ['year'], 'recent.songs' => ['year', 'time', 'plays']];

    /** Blocks that had another name, or were several ones, until 0.38.0. recent/ had the plays one by one until 0.52.0. */
    private const RENAMED = [
        'albums' => ['gallery' => ['albums']], 'compilations' => ['gallery' => ['albums']], 'songs' => ['table' => ['songs']],
        'charts' => ['periods' => ['chart_week', 'chart_month', 'chart_year', 'chart_all']],
        'personal' => ['charts' => ['chart_week', 'chart_month', 'chart_year', 'chart_all']],
        'recent' => ['plays' => ['songs']],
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
            'genres_by_year' => [self::FULL, 12], 'artists_by_year' => [self::FULL, 15], 'albums_by_year' => [self::FULL, 15],
            'stats_genres' => ['half', 10], 'stats_decades' => ['half', 10], 'stats_languages' => ['half', 10],
            'stats_countries' => ['half', 10], 'stats_added_year' => ['half', 10], 'stats_added_month' => ['half', 10],
            'loved' => [self::FULL, 10], 'listened' => [self::FULL, 10], 'accepted' => [self::FULL, 10],
            'votes' => ['half', 5], 'last_artists' => ['half', 10], 'last_genres' => ['half', 10],
            'chart_week' => [self::FULL, 10], 'chart_month' => [self::FULL, 10], 'chart_year' => [self::FULL, 10],
            'chart_all' => [self::FULL, 10],
        ],
        'discover' => ['half_heard' => ['half', 10], 'quiet_artists' => ['half', 10], 'never_heard' => [self::FULL, 12]],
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
        'charts' => [
            'chart_week' => [self::FULL, 25], 'chart_month' => [self::FULL, 25], 'chart_year' => [self::FULL, 25],
            'chart_all' => [self::FULL, 25], 'recent_played' => [self::FULL, 15],
        ],
        'personal' => [
            'chart_week' => [self::FULL, 5], 'chart_month' => [self::FULL, 5], 'chart_year' => [self::FULL, 5],
            'chart_all' => [self::FULL, 5], 'loved' => [self::FULL, 10],
        ],
        'stats' => [
            'genres' => ['half', 10], 'decades' => ['half', 10], 'languages' => ['half', 10], 'countries' => ['half', 10],
            'added_year' => ['half', 10], 'added_month' => ['half', 10], 'listen_year' => ['half', 10],
            'genres_by_year' => [self::FULL, 12], 'artists_by_year' => [self::FULL, 15], 'albums_by_year' => [self::FULL, 15],
        ],
        'recent' => ['last_artists' => ['third', 5], 'last_albums' => ['third', 5], 'last_genres' => ['third', 5]],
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
        'decade' => [[], [
            'header', 'last_played', 'years', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs',
        ]],
        'year' => [[], ['header', 'last_played', 'albums', 'songs']],
        'playlist' => [[], ['header', 'last_played', 'listen', 'songs']],
        'artists' => [[], ['header', 'top_artists', 'last_artists', 'table']],
        'albums' => [[], ['header', 'top_albums', 'last_albums', 'albums']],
        'compilations' => [[], ['header', 'albums']],
        'songs' => [[], ['header', 'top_songs', 'last_songs', 'songs']],
        'genres' => [[], ['header', 'mix', 'top_genres', 'last_genres', 'list']],
        'combine' => [[], [
            'header', 'breakdown', 'top_artists', 'plays_year', 'top_albums', 'top_songs', 'songs',
        ]],
        'charts' => [[], ['header', 'chart_week', 'chart_month', 'chart_year', 'chart_all', 'recent_played']],
        'personal' => [[], ['header', 'chart_week', 'chart_month', 'chart_year', 'chart_all', 'loved']],
        'terms' => [[], ['header', 'list']],
        'dates' => [[], ['header', 'decades']],
        'explore' => [[], ['header', 'sections']],
        'discover' => [[], ['header', 'half_heard', 'quiet_artists', 'never_heard']],
        'discovery' => [[], ['header', 'list']],
        'history_year' => [[], ['header', 'months', 'year_artists', 'year_genres', 'year_albums', 'year_songs', 'first_heard']],
        'stats' => [[], [
            'header', 'genres', 'decades', 'languages', 'countries', 'added_year', 'added_month', 'listen_year',
            'artists_by_year', 'albums_by_year', 'genres_by_year', 'year_list',
        ]],
        'loved' => [[], ['header', 'albums', 'songs']],
        'recent' => [[], ['header', 'last_artists', 'last_albums', 'last_genres', 'songs']],
        'radios' => [[], ['header', 'map', 'stations']],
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

    /** Blocks that any page can have. In SCOPED they are about the songs of the page. */
    public const GENERAL = [
        'nowplaying', 'recent_added', 'recent_played', 'top_artists', 'top_genres', 'top_countries', 'listening_year',
        'on_this_day', 'rediscover', 'decades', 'radios', 'loved_recent', 'random_album', 'plays_year',
        'half_heard', 'never_heard', 'quiet_artists', 'genres_by_year', 'artists_by_year', 'albums_by_year',
        'last_played', 'top_albums', 'top_songs', 'last_albums', 'last_songs', 'albums', 'songs',
        'chart_week', 'chart_month', 'chart_year', 'chart_all', 'votes', 'last_artists', 'last_genres',
        'year_list', 'loved', 'sections', 'mix', 'listened', 'accepted', ...self::WHOLE_SHARED,
    ];

    /** Blocks of one page that the others can have, with another name when theirs could be another thing: page and name there. */
    public const SHARED = [
        'stats_genres' => ['stats', 'genres'], 'stats_decades' => ['stats', 'decades'], 'stats_languages' => ['stats', 'languages'],
        'stats_countries' => ['stats', 'countries'], 'stats_added_year' => ['stats', 'added_year'],
        'stats_added_month' => ['stats', 'added_month'], 'radio_map' => ['radios', 'map'], 'playlist_tree' => ['playlists', 'tree'],
        'loved' => ['personal', 'loved'], 'sections' => ['explore', 'sections'], 'mix' => ['genres', 'mix'],
        'listened' => ['votes', 'listened'], 'accepted' => ['recommend', 'accepted'],
    ];

    /** What the blocks are about, in the order in which they are offered. The ones that are only of one page go first: see offered(). */
    private const THEMES = [
        'playing' => ['nowplaying', 'last_played', 'recent_played', 'last_songs', 'last_albums', 'last_artists', 'last_genres'],
        'top' => [
            'top_songs', 'top_albums', 'top_artists', 'top_genres', 'top_countries', 'chart_week', 'chart_month', 'chart_year', 'chart_all',
        ],
        'years' => ['listening_year', 'plays_year', 'listen_year', 'artists_by_year', 'albums_by_year', 'genres_by_year', 'year_list', 'on_this_day'],
        'figures' => [
            'stats_genres', 'stats_decades', 'stats_languages', 'stats_countries', 'stats_added_year', 'stats_added_month',
        ],
        'library' => ['albums', 'songs', 'recent_added', 'random_album', 'decades', 'mix', 'sections', 'playlist_tree'],
        'loved' => ['loved', 'loved_recent'],
        'discover' => ['rediscover', 'half_heard', 'never_heard', 'quiet_artists'],
        'radios' => ['radios', 'radio_map', 'stations'],
        'visitors' => ['votes', 'ranking', 'listened', 'accepted'],
    ];

    /**
     * The general blocks that are offered on each kind of page, besides its own ones. The home page and the pages of the
     * owner can have all of them. A block that is on a page and is not here stays.
     */
    private const FITTING = [
        'album' => ['nowplaying', 'top_songs', 'listening_year', 'plays_year'],
        'artist' => [
            'nowplaying', 'top_albums', 'last_albums', 'top_genres', 'loved_recent', 'listening_year', 'plays_year', 'albums_by_year',
            'rediscover', 'half_heard', 'never_heard',
        ],
        'song' => ['nowplaying', 'top_songs', 'top_albums'],
        'genre' => self::FITTING_TERM, 'language' => [...self::FITTING_TERM, 'radios'], 'country' => [...self::FITTING_TERM, 'radios'],
        'decade' => self::FITTING_TERM,
        'year' => [
            'nowplaying', 'recent_played', 'top_albums', 'top_songs', 'top_artists', 'top_genres', 'top_countries', 'last_albums',
            'last_songs', 'loved_recent', 'plays_year', 'never_heard',
        ],
        'playlist' => ['nowplaying', 'top_songs', 'top_albums', 'top_artists', 'top_genres', 'top_countries', 'decades', 'plays_year'],
        'folder' => ['nowplaying', 'top_songs', 'top_albums', 'top_artists', 'top_genres', 'top_countries', 'decades'],
        'artists' => ['nowplaying', 'top_countries', 'artists_by_year', 'quiet_artists'],
        'albums' => ['nowplaying', 'recent_added', 'random_album', 'albums_by_year', 'rediscover', 'half_heard', 'never_heard'],
        'compilations' => ['nowplaying'],
        'songs' => ['nowplaying', 'on_this_day', 'loved_recent'],
        'genres' => ['nowplaying', 'genres_by_year', 'stats_genres'],
        'combine' => ['last_songs', 'last_albums', 'top_genres', 'top_countries', 'decades', 'albums'],
        'charts' => [
            'nowplaying', 'top_songs', 'top_albums', 'top_artists', 'top_genres', 'top_countries', 'artists_by_year', 'albums_by_year',
            'genres_by_year',
        ],
        'personal' => [
            'nowplaying', 'last_played', 'recent_played', 'last_songs', 'last_albums', 'last_artists', 'last_genres', 'top_songs',
            'top_albums', 'top_artists', 'top_genres', 'top_countries', 'listening_year', 'plays_year', 'year_list', 'on_this_day',
            'loved_recent', 'votes', 'listened', 'accepted',
        ],
        'terms' => ['nowplaying'],
        'dates' => ['nowplaying', 'stats_decades', 'stats_added_year', 'stats_added_month'],
        'explore' => [
            'nowplaying', 'top_genres', 'top_countries', 'stats_genres', 'stats_decades', 'stats_languages', 'stats_countries',
            'recent_added', 'random_album', 'decades', 'mix', 'playlist_tree', 'rediscover', 'half_heard', 'never_heard',
            'quiet_artists', 'radios',
        ],
        'discover' => ['nowplaying', 'on_this_day', 'recent_added', 'random_album', 'rediscover'],
        'discovery' => ['nowplaying'],
        'history_year' => ['year_list'],
        'stats' => ['listening_year', 'plays_year'],
        'loved' => [
            'nowplaying', 'top_songs', 'top_albums', 'top_artists', 'top_genres', 'top_countries', 'last_songs', 'last_albums',
            'decades', 'random_album', 'rediscover',
        ],
        'recent' => ['nowplaying', 'last_played', 'on_this_day'],
        'radios' => ['nowplaying'],
        'statistic' => [],
        'radio' => ['nowplaying', 'radios'],
        'playlists' => ['nowplaying'],
        'credits' => [],
        'votes' => ['votes', 'accepted'],
        'recommend' => ['votes', 'listened'],
    ];
    private const FITTING_TERM = [
        'nowplaying', 'last_artists', 'top_artists', 'top_genres', 'top_countries', 'listening_year', 'plays_year', 'artists_by_year',
        'albums_by_year', 'genres_by_year', 'recent_added', 'loved_recent', 'rediscover', 'half_heard', 'never_heard',
    ];

    /** The general blocks that are only about the whole library. */
    private const WHOLE = ['votes', 'year_list', 'loved', 'sections', 'mix', 'listened', 'accepted', ...self::WHOLE_SHARED];
    private const WHOLE_SHARED = [
        'stats_genres', 'stats_decades', 'stats_languages', 'stats_countries', 'stats_added_year', 'stats_added_month', 'radio_map', 'playlist_tree',
    ];

    /** Pages about some songs of the library, and the general blocks that say nothing there. */
    private const SCOPED = [
        'album' => [
            'albums', 'recent_added', 'random_album', 'decades', 'half_heard', 'never_heard', 'quiet_artists', 'genres_by_year', 'artists_by_year',
            'albums_by_year', 'rediscover',
        ],
        'artist' => ['top_artists', 'last_artists', 'quiet_artists', 'artists_by_year'],
        'song' => ['top_artists', 'last_artists', 'quiet_artists', 'artists_by_year'],
        'genre' => [], 'language' => [], 'country' => ['top_countries'], 'decade' => ['decades'], 'year' => ['decades'],
        'playlist' => [], 'folder' => [], 'loved' => ['loved_recent'], 'combine' => [],
    ];

    /** Blocks that are not the same the next day. */
    private const DAILY = ['listening_year', 'on_this_day', 'rediscover', 'random_album'];

    /** On the page of the radios, each genre of the stations is a block. This goes before its slug. */
    private const GENRE = 'genre-';

    /** Pages that share the blocks of another one. */
    private const BLOCKS = [
        'genre' => 'term', 'grouping' => 'term', 'language' => 'term', 'country' => 'term',
        'artists' => 'listing', 'albums' => 'listing', 'compilations' => 'listing', 'songs' => 'listing', 'genres' => 'listing',
        'terms' => 'listing',
    ];

    /** Blocks on every page of a list, besides the one in MAIN. The others are only on the first one. */
    private const EVERY_PAGE = ['header', 'table', 'list', 'cover', 'photo', 'listen'];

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
        $every = static fn (array $b): bool => in_array($b['block'], [...self::EVERY_PAGE, self::main($page)], true);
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
        $without = isset(self::SCOPED[$page]) ? [...self::SCOPED[$page], ...self::WHOLE] : [];
        foreach (self::SHARED as $name => [$of, $block]) {
            // Its own page has it with its name there.
            if ($of === $page && $name !== $block) {
                $without[] = $name;
            }
        }
        return array_values(array_unique([...self::own($page), ...array_diff(self::GENERAL, $without)]));
    }

    /** @return list<string> the blocks of catalogue() that make sense on a page, which are the ones to choose from */
    public static function fitting(string $page): array
    {
        $page = self::type($page);
        $all = self::catalogue($page);
        return isset(self::FITTING[$page]) ? array_values(array_intersect($all, [...self::own($page), ...self::FITTING[$page]])) : $all;
    }

    /**
     * Blocks that can be added to a page, by what they are about. Only the ones that make sense there: see FITTING.
     *
     * @param list<string> $blocks some of the page, such as the ones that it does not have
     * @return array<string, list<string>> "page" has the ones that are only of this kind of page
     */
    public static function offered(string $page, array $blocks): array
    {
        $page = self::type($page);
        $fitting = self::fitting($page);
        $blocks = array_filter($blocks, static fn (string $b): bool => in_array($b, $fitting, true) || self::isGenreBlock($page, $b));
        $names = [];
        foreach (self::SHARED as $name => [$of, $block]) {
            $names += $of === $page ? [$block => $name] : [];
        }
        $groups = ['page' => []] + array_fill_keys(array_keys(self::THEMES), []);
        foreach ($blocks as $block) {
            $name = $names[$block] ?? $block;
            $theme = self::isGenreBlock($page, $block) ? 'radios' : 'page';
            foreach (self::THEMES as $about => $members) {
                $theme = in_array($name, $members, true) ? $about : $theme;
            }
            $groups[$theme][] = $block;
        }
        $order = array_flip(array_merge(...array_values(self::THEMES)));
        foreach ($groups as &$group) {
            usort($group, static fn (string $a, string $b): int => ($order[$names[$a] ?? $a] ?? 99) <=> ($order[$names[$b] ?? $b] ?? 99));
        }
        return array_filter($groups);
    }

    /** @return list<string> ways in which a block can show its items, or nothing when there is only one */
    public static function views(string $block): array
    {
        return self::VIEWS[$block] ?? [];
    }

    /** Name of the block with the stations of a genre. */
    public static function genreBlock(string $genre): string
    {
        return self::GENRE . Text::slug($genre);
    }

    /** Whether a block of a page has the stations of a genre, even if no station has it now. */
    public static function isGenreBlock(string $page, string $block): bool
    {
        return $page === 'radios' && preg_match('/^' . self::GENRE . '[\p{L}\p{M}\p{N}-]+$/u', $block) === 1;
    }

    /** Whether a block is a list of stations: all of them, some on another page, or the ones of a genre. */
    public static function hasStations(string $page, string $block): bool
    {
        return $block === 'radios' || "$page.$block" === 'radios.stations' || self::isGenreBlock($page, $block);
    }

    /** @return list<string> columns of the table of a block that can be hidden, or nothing */
    public static function columns(string $page, string $block): array
    {
        $page = self::type($page);
        return match (true) {
            $block === 'quiet_artists' => ['songs', 'plays'],
            "$page.$block" === 'album.tracklist' => ['artist', 'plays', 'time'],
            "$page.$block" === 'artists.table' => ['country', 'albums', 'songs', 'plays'],
            $block === 'albums' => ['artist', 'year', 'genres'],
            $block === 'songs' => ['artist', 'album', 'year', 'time', 'plays', ...($page === 'loved' ? ['source'] : [])],
            isset(self::CHARTS[$block]) => ['songs', 'albums', 'artists', 'genres'],
            default => [],
        };
    }

    /** @return array<string, string> columns that a list can be sorted by, as in Order::COLUMNS, or nothing */
    public static function sorts(string $page, string $block): array
    {
        $page = self::type($page);
        return match (true) {
            $block === 'songs' && $page === 'loved' => Order::COLUMNS['loved'],
            $block === 'songs' && $page === 'playlist' => Order::COLUMNS['playlist'] + Order::COLUMNS['songs'],
            in_array($block, self::LISTS, true) => Order::COLUMNS[$block],
            "$page.$block" === 'artists.table' => Order::COLUMNS['artists'],
            in_array("$page.$block", ['genres.list', 'terms.list'], true) => Order::COLUMNS['terms'],
            self::hasStations($page, $block) => Order::COLUMNS['stations'],
            default => [],
        };
    }

    /** Which one of LISTS has its pages in the address of the page, or null. */
    public static function main(string $page): ?string
    {
        return self::MAIN[self::type($page)] ?? null;
    }

    /**
     * A block as it is when the owner has not changed it: its limit, and what else it has.
     *
     * @return array<string, mixed>
     */
    public function usual(string $page, string $block): array
    {
        $page = self::type($page);
        $limit = match (true) {
            $block === 'albums' => (int) ($this->settings['paging.gallery_items'] ?? 24),
            in_array("$page.$block", ['songs.songs', 'recent.songs', 'artists.table'], true) => (int) ($this->settings['paging.list_rows'] ?? Pages::LIST_ROWS),
            $block === 'songs' => (int) ($this->settings['paging.table_rows'] ?? 250),
            default => self::size($page, $block)[1],
        };
        $usual = $limit ? ['limit' => $limit] : [];
        if (self::sorts($page, $block)) {
            [$name, $orders] = self::EARLIER_ORDERS["$page.$block"] ?? ['', []];
            $usual['order'] = $orders[$this->settings[$name] ?? ''] ?? (array_key_exists($page, self::ORDERS[$block] ?? [])
                ? self::ORDERS[$block][$page] : self::USUAL_ORDERS[$block] ?? self::USUAL_ORDER);
        }
        if (isset(self::HIDDEN["$page.$block"])) {
            $usual['without'] = self::HIDDEN["$page.$block"];
        }
        if (isset(self::VIEWS[$block])) {
            $usual['view'] = self::USUAL_VIEWS["$page.$block"] ?? self::VIEWS[$block][0];
        }
        return $usual + ($block === 'top_songs' ? ['periods' => $page === 'home'] : []);
    }

    /**
     * What is saved of a block: a list without the things that are the usual ones, so that it follows the general settings.
     *
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    public function plain(string $page, array $block): array
    {
        $usual = $this->usual($page, $block['block']);
        if (!in_array($block['block'], self::PAGED, true)) {
            unset($usual['limit']);
        }
        return array_filter($block, static fn (mixed $v, string $k): bool => !array_key_exists($k, $usual) || $usual[$k] !== $v, ARRAY_FILTER_USE_BOTH);
    }

    /** A block of a page with its options: the ones of the owner or, when it is not on the page, the usual ones. @return array<string, mixed> */
    public function block(string $page, string $block): array
    {
        return array_column(self::inside($this->arrangement($page)), null, 'block')[$block] ?? $this->usual($page, $block);
    }

    /** Kind of page whose blocks are arranged together: groupings have the layout of genres. */
    public static function type(string $page): string
    {
        return $page === 'grouping' ? 'genre' : $page;
    }

    /** Name in the languages of a block of a kind of page. The same name can be another thing on another page. */
    public static function label(string $page, string $block): string
    {
        [$page, $block] = self::SHARED[$block] ?? [$page, $block];
        return $page === 'stats' && in_array($block, Statistics::CHARTS, true)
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
        $genres = [];
        $rows = [];
        foreach (array_slice($saved['rows'] ?? $this->earlierRows($page, $saved), 0, self::MOST_ROWS) as $row) {
            $size = isset(self::ROWS[$row['size'] ?? '']) ? $row['size'] : self::FULL;
            $columns = [];
            foreach ($row['columns'] ?? [] as $items) {
                $blocks = [];
                foreach (array_merge(...array_map(static fn (array $i): array => self::renamed($page, $i), $items), ...[[]]) as $item) {
                    $isNewGenre = self::isGenreBlock($page, $item['block']) && !isset($genres[$item['block']]);
                    if (isset($known[$item['block']]) || $isNewGenre) {
                        unset($known[$item['block']]);
                        $genres[$item['block']] = true;
                        $blocks[] = $this->withOptions($page, $item);
                    }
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

    /** @param array<string, mixed> $item @return list<array<string, mixed>> the blocks that it is now */
    private static function renamed(string $page, array $item): array
    {
        $names = self::RENAMED[$page][$item['block']] ?? null;
        return $names === null ? [$item] : array_map(static fn (string $name): array => ['block' => $name] + $item, $names);
    }

    /** @param array<string, mixed> $item as it was saved @return array<string, mixed> with every option that the block has */
    private function withOptions(string $page, array $item): array
    {
        $name = $item['block'];
        $usual = $this->usual($page, $name);
        $block = ['block' => $name] + (isset($usual['limit']) ? ['limit' => $item['limit'] ?? $usual['limit']] : [])
            + (empty($item['half']) ? [] : ['half' => true]);
        $without = array_values(array_intersect(self::columns($page, $name), $item['without'] ?? $usual['without'] ?? []));
        if ($without || isset($usual['without'])) {
            $block['without'] = $without;
        }
        if (array_key_exists('order', $usual)) {
            $block['order'] = Order::from((string) ($item['order'] ?? ''), self::sorts($page, $name)) === null ? $usual['order'] : $item['order'];
        }
        if (isset($usual['view'])) {
            $block['view'] = in_array($item['view'] ?? null, self::VIEWS[$name], true) ? $item['view'] : $usual['view'];
        }
        return $block + (isset($usual['periods']) ? ['periods' => (bool) ($item['periods'] ?? $usual['periods'])] : []);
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
