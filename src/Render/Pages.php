<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\I18n\Translator;
use MusicLibrary\Storage\CatalogStore;
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\InsightStore;
use MusicLibrary\Storage\Order;
use MusicLibrary\Storage\Scope;
use MusicLibrary\Storage\TextSource;
use MusicLibrary\Sync\LibraryBuilder;

/**
 * Finds the page of an address, with the data that its template needs.
 *
 * A page has: path; template, in templates/pages/; type, when it is made of blocks; name, which is
 * its heading; title and description, for the browser and the search engines; index, false to keep
 * it out of the search engines; canonical, the path of the page it is a copy of; pager; key, which
 * identifies it for what the owner writes on it; scope, the songs that it is about, when it is not all of
 * them, and scope_name, when it is not the name of the page; sort, with the order of its list, when it has one;
 * is_table, for a list of albums that is asked for as a table; and return, its address when it has a query.
 */
final class Pages
{
    /** Folder of each kind of term, and the page that lists all of them. */
    private const TERMS = [
        'genre' => 'genres/', 'grouping' => 'grouping/', 'language' => 'language/', 'country' => 'country/',
    ];

    /** Page of the compilations, which is also the one of Various Artists. */
    public const COMPILATIONS = 'albums/compilations/';

    /** Rows of the tables of artists, songs and albums, when the settings do not say it. */
    public const LIST_ROWS = 50;

    /** Genres of each album in the table of albums. */
    private const ALBUM_GENRES = 3;

    /** Songs that the search of the votes finds. */
    private const VOTED = 20;

    private readonly Translator $text;
    private readonly CatalogStore $catalog;
    private readonly InsightStore $insights;
    private int $number = 1;

    /** @param array<string, mixed> $query of the address: sort, and what the combination has */
    public function __construct(private readonly View $view, private readonly array $query = [])
    {
        $this->text = $view->text;
        $this->catalog = $view->catalog;
        $this->insights = $view->insights;
    }

    /** @return array<string, mixed>|null null when the address has no page */
    public function find(string $path): ?array
    {
        $this->number = 1;
        $list = $path;
        if (preg_match('~^(.+/)page/([1-9]\d{0,5})/$~', $path, $match)) {
            [, $list, $number] = $match;
            $this->number = (int) $number;
        }
        $page = $this->section($list) ?? $this->item($list) ?? $this->ownPage($list);
        if (!$page || ($list !== $path && (!isset($page['pager']) || $this->number === 1))) {
            return null;
        }
        if (isset($page['pager']) && $this->number > $page['pager']['total']) {
            return null;
        }
        if ((isset($page['sort']['asked']) || !empty($page['is_table'])) && !isset($page['combination'])) {
            // The same things in another order, or in a table.
            $page['index'] = false;
            $page['canonical'] ??= $path;
        }
        if (in_array($page['type'] ?? null, ['song', 'album'], true) && isset($this->query['reacted'])) {
            $page['reacted'] = in_array($this->query['reacted'], ['done', 'again', 'many', 'none'], true) ? $this->query['reacted'] : null;
            $page['index'] = false;
            $page['canonical'] ??= $path;
        }
        if (($page['pager']['query'] ?? '') !== '') {
            $page['return'] = implode('/', array_map(rawurlencode(...), explode('/', $path))) . $page['pager']['query'];
        }
        $page += ['title' => $page['name']];
        if ($this->number > 1) {
            $page['title'] = $this->text->t('pager.title_page', ['title' => $page['title'], 'n' => $this->number]);
        }
        $page['key'] ??= $this->view->own->key($list);
        return $page + ['path' => $path, 'template' => 'blocks', 'description' => '', 'index' => true, 'pager' => null];
    }

    /** @return iterable<string> addresses for the site map */
    public function all(): iterable
    {
        $sections = [
            '', 'artists/', 'albums/', 'songs/', 'date/', 'explore/', 'personal/', 'charts/', 'stats/', 'loved/',
            'recent/', 'radio/', 'playlist/', 'votes/', 'recommend/', 'credits/', 'search/', 'combine/', 'history/', 'discover/',
        ];
        yield from array_merge($sections, array_values(self::TERMS), array_map(Statistics::path(...), Statistics::CHARTS));
        yield from array_map(Discoveries::path(...), array_keys(Discoveries::LISTS));
        yield from array_map(static fn (int $year): string => "history/$year/", array_keys($this->view->years->totals()));
        yield from array_column($this->view->ownPages(), 'path');
        yield from $this->catalog->paths();
        // It is already there when an album is by Various Artists.
        if ($this->catalog->compilations() > 0 && $this->view->own->key(self::COMPILATIONS) === 'page:' . self::COMPILATIONS) {
            yield self::COMPILATIONS;
        }
    }

    /** @return array<string, mixed>|null pages that every website has */
    private function section(string $path): ?array
    {
        $t = $this->text->t(...);
        $personal = fn (): array => [$this->view->section('personal', 'personal/')];
        if ($kind = array_search($path, self::TERMS, true)) {
            $terms = $this->catalog->terms($kind);
            $total = $this->text->n("units.$kind", count($terms));
            return [
                'name' => $t("index.$kind"), 'kind' => $kind, 'terms' => $terms, 'summary' => $total,
                'description' => $t('pages.terms_description', ['count' => $total]),
            ] + ['type' => $kind === 'genre' ? 'genres' : 'terms'];
        }
        if ($chart = Statistics::find($path)) {
            return [
                'type' => 'statistic', 'name' => $t("modules.stats.charts.$chart.title"), 'chart' => $chart,
                'crumbs' => [$this->view->section('stats', 'stats/')],
                'description' => $t("modules.stats.charts.$chart.help"),
            ];
        }
        if ($list = Discoveries::find($path)) {
            return $this->discovery($path, $list);
        }
        return match ($path) {
            '' => ['type' => 'home', 'name' => '', 'description' => strip_tags($this->view->custom('home_text'))],
            'artists/' => $this->artists(),
            'albums/' => $this->albums(),
            self::COMPILATIONS => $this->compilations(),
            'songs/' => $this->songs(),
            'combine/' => $this->combine(),
            'date/' => [
                'type' => 'dates', 'name' => $t('nav.dates'), 'description' => $t('pages.dates_description'),
            ],
            'explore/' => [
                'type' => 'explore', 'name' => $t('nav.explore'), 'description' => $t('pages.explore_description'),
            ],
            'personal/' => [
                'type' => 'personal', 'name' => $t('nav.personal'), 'description' => $t('pages.personal_description'),
            ],
            'charts/' => [
                'type' => 'charts', 'name' => $t('nav.charts'), 'description' => $t('pages.charts_description'),
            ],
            'stats/' => [
                'type' => 'stats', 'name' => $t('pages.stats.title'),
                'description' => $t('pages.stats.description'),
            ],
            'history/' => [
                'type' => 'history', 'name' => $t('nav.history'), 'crumbs' => $personal(),
                'description' => $t('pages.history_description'),
            ],
            'discover/' => [
                'type' => 'discover', 'name' => $t('nav.discover'), 'description' => $t('pages.discover_description'),
                'crumbs' => [$this->view->section('explore', 'explore/')],
            ],
            'loved/' => $this->loved() + ['crumbs' => $personal()],
            'recent/' => $this->recent() + ['crumbs' => $personal()],
            'radio/' => [
                'type' => 'radios', 'name' => $t('nav.radios'),
                'description' => $t('pages.radios_description', [
                    'stations' => $this->text->n('units.radio_station', count($this->catalog->stations())),
                ]),
            ],
            'playlist/' => $this->playlists(),
            'votes/' => $this->votes() + ['crumbs' => $personal()],
            'recommend/' => [
                'type' => 'recommend', 'name' => $t('recommend.title'), 'description' => $t('recommend.description'), 'crumbs' => $personal(),
            ],
            'credits/' => [
                'type' => 'credits', 'name' => $t('credits.title'), 'description' => $t('credits.description'),
            ],
            default => null,
        };
    }

    /** @return array<string, mixed>|null a page that the owner has written */
    private function ownPage(string $path): ?array
    {
        $page = array_column($this->view->ownPages(), null, 'path')[$path] ?? null;
        return $page === null ? null : [
            'type' => 'own', 'name' => $page['title'], 'own' => $page, 'key' => "own:{$page['id']}", 'index' => $page['published'],
            'description' => TextSource::plain($page['html']),
        ];
    }

    /** @return array<string, mixed>|null pages of the things in the library */
    private function item(string $path): ?array
    {
        $kind = strtok($path, '/');
        if (preg_match('~^date/(\d{4})s/(?:(\d{4})/)?$~', $path, $match)) {
            return isset($match[2]) ? $this->year((int) $match[2], $match[1] . 's') : $this->decade((int) $match[1]);
        }
        if (preg_match('~^history/(\d{4})/$~', $path, $match)) {
            return $this->historyYear((int) $match[1]);
        }
        return match (true) {
            $kind === 'artist' => $this->artist($path),
            $kind === 'album' => $this->album($path),
            $kind === 'song' => $this->song($path),
            $kind === 'playlist' => $this->playlist($path),
            $kind === 'radio' => $this->station($path),
            isset(self::TERMS[$kind]) => $this->term($path),
            default => null,
        };
    }

    /** @return array<string, mixed>|null what was played in a year */
    private function historyYear(int $year): ?array
    {
        $plays = $this->view->years->totals()[$year] ?? null;
        return $plays === null ? null : [
            'type' => 'history_year', 'name' => $this->text->t('pages.history_year', ['year' => $year]),
            'year' => $year, 'plays' => $plays,
            'crumbs' => [$this->view->section('personal', 'personal/'), $this->view->section('history', 'history/')],
            'description' => $this->text->t('pages.history_year_description', [
                'year' => $year, 'plays' => $this->text->n('units.play', $plays),
            ]),
        ];
    }

    /** @return array<string, mixed> one of the lists of what is hardly heard */
    private function discovery(string $path, string $list): array
    {
        $store = $this->view->discoveries;
        $items = Discoveries::items($store, $list);
        $pager = $this->pager($path, count($items), Discoveries::LISTS[$list]);
        return [
            'type' => 'discovery', 'name' => $this->text->t("modules.$list.title"), 'list' => $list, 'pager' => $pager,
            'items' => array_slice($items, $pager['start'], $pager['size']), 'total' => count($items),
            'description' => $this->text->t("modules.$list.help"),
            'crumbs' => [$this->view->section('explore', 'explore/'), $this->view->section('discover', 'discover/')],
        ];
    }

    /** @return array<string, mixed> */
    private function artists(): array
    {
        $total = $this->catalog->totals()['artists'];
        $sort = $this->sort(Order::COLUMNS['artists'], 'artist');
        $pager = $this->pager('artists/', $total, $this->listRows(), $sort['query']);
        return $sort['page'] + [
            'type' => 'artists', 'name' => $this->text->t('nav.artists'), 'pager' => $pager,
            'artists' => $this->catalog->artists($sort['order'], $pager['size'], $pager['start']),
            'summary' => $this->text->n('units.artist', $total),
            'description' => $this->text->t('pages.artists_description', ['n' => $this->text->number($total)]),
        ];
    }

    /** @return array<string, mixed> */
    private function albums(): array
    {
        $total = $this->catalog->totals()['albums'];
        return $this->albumPages('albums/', $total) + [
            'type' => 'albums', 'name' => $this->text->t('nav.albums'), 'heading' => 'headings.all_albums',
            'description' => $this->text->t('pages.albums_description', ['n' => $this->text->number($total)]),
        ];
    }

    /** @return array<string, mixed>|null null when there are none */
    private function compilations(): ?array
    {
        $total = $this->catalog->compilations();
        return $total === 0 ? null : $this->albumPages(self::COMPILATIONS, $total, true) + [
            'type' => 'compilations', 'name' => $this->text->t('compilations.title'), 'heading' => 'headings.all_compilations',
            'crumbs' => [$this->view->section('albums', 'albums/')],
            'description' => $this->text->t('compilations.description', ['albums' => $this->text->n('units.album', $total)]),
        ];
    }

    /** @return array<string, mixed> albums, as covers or with ?view=list as a table, with their pager and sort */
    private function albumPages(string $path, int $total, bool $onlyCompilations = false): array
    {
        $isTable = ($this->query['view'] ?? null) === 'list';
        $sort = $this->sort(Order::COLUMNS['albums'], 'added', $isTable ? 'view=list' : '');
        $size = $isTable ? $this->listRows() : (int) ($this->view->settings['paging.gallery_items'] ?? 24);
        $pager = $this->pager($path, $total, $size, $sort['query']);
        $albums = $this->catalog->albums($sort['order'], $pager['size'], $pager['start'], $onlyCompilations);
        return $sort['page'] + [
            'pager' => $pager, 'albums' => $albums, 'is_table' => $isTable, 'summary' => $this->text->n('units.album', $total),
            'genres' => $isTable ? $this->catalog->genresOf(array_column($albums, 'id'), self::ALBUM_GENRES) : [],
        ];
    }

    /** Rows of the tables of artists, songs and albums. */
    private function listRows(): int
    {
        return (int) ($this->view->settings['paging.list_rows'] ?? self::LIST_ROWS);
    }

    /** @return array<string, mixed> */
    private function songs(): array
    {
        $totals = $this->catalog->totals();
        return $this->songPages('songs/', Scope::all(), 'title', $totals['songs'], size: $this->listRows()) + [
            'type' => 'songs', 'name' => $this->text->t('nav.songs'),
            'summary' => $this->text->t('pages.songs_summary', [
                'songs' => $this->text->n('units.song', $totals['songs']),
                'length' => $this->text->totalLength($totals['length']),
            ]),
            'description' => $this->text->t('pages.songs_description', [
                'n' => $this->text->number($totals['songs']),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function loved(): array
    {
        $totals = $this->insights->lovedTotals();
        $albums = $this->insights->lovedAlbums();
        $sort = $this->sort(Order::COLUMNS['loved'], null);
        $pager = $this->pager('loved/', $totals['songs'], query: $sort['query']);
        return $sort['page'] + [
            'type' => 'loved', 'scope' => Scope::loved(), 'name' => $this->text->t('nav.loved'), 'pager' => $pager, 'totals' => $totals,
            'albums' => $albums, 'songs' => $this->insights->loved($sort['order'], $pager['size'], $pager['start']),
            'description' => $this->text->t('pages.loved_description', [
                'songs' => $this->text->n('units.song', $totals['songs']),
                'albums' => $this->text->n('units.album', count($albums)),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function recent(): array
    {
        $history = $this->insights->history();
        $pager = $this->pager('recent/', $history['total']);
        return [
            'type' => 'recent', 'name' => $this->text->t('nav.recent'), 'pager' => $pager, 'history' => $history,
            'plays' => $this->insights->plays($pager['size'], $pager['start']),
            'description' => $this->text->t('pages.recent_description', [
                'plays' => $this->text->n('units.play', $history['total']),
            ]),
        ];
    }

    /** @return array<string, mixed> songs that the visitors want the owner to listen to, and a search to choose others */
    private function votes(): array
    {
        $asked = is_string($this->query['q'] ?? null) ? trim(mb_substr(mb_scrub($this->query['q']), 0, 100)) : '';
        $result = $this->query['vote'] ?? null;
        return [
            'type' => 'votes', 'name' => $this->text->t('votes.title'), 'description' => $this->text->t('votes.description'),
            'asked' => $asked, 'found' => $asked === '' ? [] : $this->view->votes->find($asked, $this->catalog, self::VOTED),
            'result' => in_array($result, ['done', 'again', 'many', 'none'], true) ? $result : null,
        ] + ($asked === '' && $result === null ? [] : ['index' => false, 'canonical' => 'votes/', 'return' => $asked === '' ? 'votes/' : 'votes/?q=' . rawurlencode($asked)]);
    }

    /** @return array<string, mixed>|null */
    private function artist(string $path): ?array
    {
        $artist = $this->catalog->artist($path);
        if (!$artist) {
            return null;
        }
        $order = $this->view->layout->option('artist', 'song_order', 'title') === 'plays' ? 'plays' : 'title';
        $scope = Scope::artist($artist['id']);
        return $this->songPages($path, $scope, $order, $artist['songs']) + [
            'type' => 'artist', 'scope' => $scope, 'name' => $artist['name'], 'artist' => $artist,
            'crumbs' => [$this->view->section('artists', 'artists/')],
            'description' => $this->text->t('pages.artist_description', [
                'name' => $artist['name'],
                'albums' => $this->text->n('units.album', $artist['albums']),
                'songs' => $this->text->n('units.song', $artist['songs']),
            ]),
        ];
    }

    /** @return array<string, mixed>|null */
    private function album(string $path): ?array
    {
        $album = $this->catalog->album($path);
        return !$album ? null : [
            'type' => 'album', 'scope' => Scope::album($album['id']), 'name' => $album['title'], 'album' => $album,
            'crumbs' => [$this->view->section('albums', 'albums/')],
            'title' => $this->text->t('pages.album_title', ['title' => $album['title'], 'artist' => $album['artist']]),
            'description' => $this->text->t('pages.album_description', [
                'title' => $album['title'], 'artist' => $album['artist'],
                'year' => $album['year'] ? " ({$album['year']})" : '',
                'tracks' => $this->text->n('units.track', $album['songs']),
                'length' => $this->text->totalLength($album['length']),
            ]),
        ];
    }

    /** @return array<string, mixed>|null */
    private function song(string $path): ?array
    {
        $song = $this->catalog->song($path);
        return !$song ? null : [
            'type' => 'song', 'name' => $song['title'], 'song' => $song,
            // What it can have besides itself is about its artist.
            'scope' => Scope::artist($song['artist_id']), 'scope_name' => $song['artist'],
            'crumbs' => [$this->view->artist([
                'artist' => $song['album_artist'], 'artist_path' => $song['album_artist_path'],
            ])],
            'title' => $this->text->t('pages.song_title', ['title' => $song['title'], 'artist' => $song['artist']]),
            'description' => $this->text->t('pages.song_description', [
                'title' => $song['title'], 'artist' => $song['artist'], 'album' => $song['album'],
                'year' => $song['year'] ? " ({$song['year']})" : '',
            ]),
        ];
    }

    /** @return array<string, mixed>|null */
    private function term(string $path): ?array
    {
        $term = $this->catalog->term($path);
        if (!$term) {
            return null;
        }
        $kind = $term['kind'];
        $name = $this->text->term($kind, $term['name']);
        $scope = Scope::term($term['id']);
        $albums = $this->catalog->albumsOf($scope);
        $order = $kind === 'genre' ? $this->view->layout->option('genre', 'song_order', 'title') : 'title';
        return $this->songPages($path, $scope, $order, $term['songs']) + [
            'type' => $kind, 'scope' => $scope, 'name' => $name, 'term' => $term, 'albums' => $albums,
            'artists' => $this->catalog->termArtists($term),
            'decades' => $this->mainDecades($scope),
            'crumbs' => [$this->view->link(
                self::TERMS[$kind],
                $this->text->t("index.$kind"),
                $this->text->t("index_titles.$kind")
            )],
            'description' => $this->text->t('pages.term_description', [
                'name' => $name, 'songs' => $this->text->n('units.song', $term['songs']),
                'albums' => $this->text->n('units.album', count($albums)),
            ]),
        ];
    }

    /** @return list<string> the four decades with more songs, in order */
    private function mainDecades(Scope $scope): array
    {
        $songs = [];
        foreach ($this->catalog->songYears($scope) as $year => $total) {
            $decade = (string) LibraryBuilder::decade($year);
            $songs[$decade] = ($songs[$decade] ?? 0) + $total;
        }
        arsort($songs);
        $decades = array_slice(array_keys($songs), 0, 4);
        sort($decades);
        return $decades;
    }

    /** @return array<string, mixed>|null */
    private function decade(int $first): ?array
    {
        $years = $this->catalog->decades()["{$first}s"] ?? null;
        if ($years === null) {
            return null;
        }
        // The 1960s are 1961 to 1970.
        $scope = Scope::years($first + 1, $first + 10);
        $totals = $this->catalog->count($scope);
        return $this->songPages("date/{$first}s/", $scope, 'year', $totals['songs']) + [
            'type' => 'decade', 'name' => $this->text->decade("{$first}s"), 'start' => $first + 1, 'years' => $years,
            'scope' => $scope, 'totals' => $totals, 'crumbs' => [$this->view->section('dates', 'date/')],
            'description' => $this->text->t('pages.decade_description', [
                'start' => $first + 1, 'end' => $first + 10,
                'songs' => $this->text->n('units.song', $totals['songs']),
            ]),
        ];
    }

    /** @return array<string, mixed>|null */
    private function year(int $year, string $decade): ?array
    {
        if (!isset($this->catalog->years()[$year]) || LibraryBuilder::decade($year) !== $decade) {
            return null;
        }
        $scope = Scope::years($year, $year);
        $totals = $this->catalog->count($scope);
        $albums = $this->catalog->albumsOf($scope);
        return $this->songPages("date/$decade/$year/", $scope, 'title', $totals['songs']) + [
            'type' => 'year', 'name' => (string) $year, 'decade' => $decade, 'scope' => $scope, 'totals' => $totals,
            'albums' => $albums,
            'crumbs' => [$this->view->section('dates', 'date/'), $this->view->decade($decade)],
            'description' => $this->text->t('pages.year_description', [
                'year' => $year, 'songs' => $this->text->n('units.song', $totals['songs']),
                'albums' => $this->text->n('units.album', count($albums)),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function playlists(): array
    {
        [$children, $total] = $this->playlistTree();
        $folders = [];
        $add = static function (string $uid) use (&$add, &$folders, $children): void {
            foreach ($children[$uid] ?? [] as $folder) {
                if ($folder['kind'] === 'folder') {
                    $playlists = self::withoutFolders($children[$folder['uid']] ?? []);
                    $folders = [...$folders, ...($playlists ? [$folder + ['playlists' => $playlists]] : [])];
                    $add($folder['uid']);
                }
            }
        };
        $add('');
        if ($others = self::withoutFolders($children[''] ?? [])) {
            $folders[] = ['playlists' => $others];
        }
        return [
            'type' => 'playlists', 'name' => $this->text->t('nav.playlists'), 'folders' => $folders,
            'total' => $total, 'description' => $this->text->t('pages.playlists_description'),
        ];
    }

    /**
     * @param list<array<string, mixed>> $playlists
     * @return list<array<string, mixed>>
     */
    private static function withoutFolders(array $playlists): array
    {
        return array_values(array_filter($playlists, static fn (array $p): bool => $p['kind'] !== 'folder'));
    }

    /** @return array{0: array<string, list<array<string, mixed>>>, 1: int} by folder, and number of playlists */
    private function playlistTree(): array
    {
        $playlists = $this->catalog->playlists();
        $known = array_column($playlists, 'kind', 'uid');
        $children = [];
        foreach ($playlists as $playlist) {
            $parent = $playlist['parent_uid'] ?? '';
            $children[isset($known[$parent]) ? $parent : ''][] = $playlist;
        }
        return [$children, count(array_filter($known, static fn (string $kind): bool => $kind !== 'folder'))];
    }

    /** @return array<string, mixed>|null */
    private function playlist(string $path): ?array
    {
        $playlist = $this->catalog->playlist($path);
        if (!$playlist) {
            return null;
        }
        $crumbs = [];
        $all = array_column($this->catalog->playlists(), null, 'uid');
        for ($folder = $all[$playlist['parent_uid'] ?? ''] ?? null; $folder; $folder = $all[$folder['parent_uid'] ?? ''] ?? null) {
            array_unshift(
                $crumbs,
                $this->view->link($folder['path'], $folder['name'], $this->text->t('titles.folder'))
            );
        }
        $page = [
            'name' => $playlist['name'], 'playlist' => $playlist, 'scope' => Scope::playlist($playlist['id']),
            'crumbs' => [$this->view->section('playlists', 'playlist/'), ...$crumbs],
        ];
        if ($playlist['kind'] === 'folder') {
            [$children] = $this->playlistTree();
            $playlists = array_map(
                static fn (array $p): array => $p + ['children' => count($children[$p['uid']] ?? [])],
                $children[$playlist['uid']] ?? []
            );
            return $page + [
                'type' => 'folder', 'playlists' => $playlists,
                'description' => $playlist['description'] ?: $this->text->t('pages.folder_description', [
                    'name' => $playlist['name'], 'playlists' => $this->text->n('units.playlist', count($playlists)),
                ]),
            ];
        }
        $sort = $this->sort(Order::COLUMNS['playlist'] + Order::COLUMNS['songs'], 'position');
        $pager = $this->pager($path, $playlist['songs'], query: $sort['query']);
        return $page + $sort['page'] + [
            'type' => 'playlist', 'pager' => $pager,
            'songs' => $this->catalog->playlistSongs($playlist['id'], $sort['order'], $pager['size'], $pager['start']),
            'stations' => $this->catalog->stations($playlist['id']),
            'description' => $playlist['description'] ?: $this->text->t('pages.playlist_description', [
                'name' => $playlist['name'], 'songs' => $this->text->n('units.song', $playlist['songs']),
            ]),
        ];
    }

    /** @return array<string, mixed>|null */
    private function station(string $path): ?array
    {
        $station = $this->catalog->station($path);
        return !$station ? null : [
            'type' => 'radio', 'name' => $station['name'], 'station' => $station,
            'crumbs' => [$this->view->section('radios', 'radio/')],
            'description' => $station['description']
                ?: $this->text->t('pages.radio_description', ['name' => $station['name']]),
        ];
    }

    /** @return array<string, mixed> */
    private function combine(): array
    {
        $combination = Combination::from($this->query, $this->catalog);
        $scope = $combination->scope();
        $totals = $scope === null ? null : $this->catalog->summary($scope);
        $choices = [];
        foreach (Combination::KINDS as $kind) {
            $rest = $combination->without($kind);
            $choices[$kind] = $kind === 'decade'
                ? $this->catalog->decadesOf($rest)
                : $this->catalog->termsOf($kind, $rest);
        }
        $page = [
            'type' => 'combine', 'name' => $this->text->t('combine.title'), 'combination' => $combination,
            'choices' => $choices, 'scope' => $scope, 'totals' => $totals,
            'crumbs' => [$this->view->section('explore', 'explore/')],
            'description' => $this->text->t('combine.description'),
        ];
        if ($scope === null) {
            return $page;
        }
        $names = array_map(
            fn (array $item, string $kind): string => $kind === 'decade'
                ? $this->text->decade($item['name'])
                : $this->text->term($kind, $item['name']),
            $combination->chosen,
            array_keys($combination->chosen)
        );
        // Too many addresses for the search engines: only the page without a choice is for them.
        return ['name' => implode(' + ', $names), 'index' => false]
            + $this->songPages('combine/', $scope, 'title', $totals['songs'], $combination->query()) + $page;
    }

    /**
     * @param string $query what the address has besides the order
     * @param int|null $size rows of each page: by default, those of the tables
     * @return array<string, mixed> songs, pager and sort
     */
    private function songPages(string $path, Scope $scope, string $column, int $total, string $query = '', ?int $size = null): array
    {
        $sort = $this->sort(Order::COLUMNS['songs'], $column, $query);
        $pager = $this->pager($path, $total, $size, $sort['query']);
        return $sort['page'] + [
            'songs' => $this->catalog->songs($scope, $sort['order'], $pager['size'], $pager['start']), 'pager' => $pager,
        ];
    }

    /**
     * The order of a list: the one of the address or the one of the page.
     *
     * @param array<string, string> $columns
     * @param string|null $default column. Null: the list has an order of its own, which is no column
     * @param string $query what the address has besides the order
     * @return array{order: ?Order, query: string, page: array<string, mixed>}
     */
    private function sort(array $columns, ?string $default, string $query = ''): array
    {
        $asked = is_string($this->query['sort'] ?? null) ? Order::from($this->query['sort'], $columns) : null;
        $order = $asked ?? ($default === null ? null : Order::by($default, $columns));
        $query = implode('&', array_filter([$query, $asked === null ? '' : "sort=$asked"]));
        $query = $query === '' ? '' : "?$query";
        return ['order' => $order, 'query' => $query, 'page' => [
            'sort' => ['columns' => $columns, 'order' => $order, 'asked' => $asked],
        ]];
    }

    /**
     * @param int|null $size rows of each page: by default, those of the tables
     * @param string $query of the address of every page
     * @return array{number: int, total: int, size: int, start: int, base: string, query: string, previous: ?string,
     *     next: ?string}
     */
    private function pager(string $path, int $items, ?int $size = null, string $query = ''): array
    {
        $size = max(1, $size ?? (int) ($this->view->settings['paging.table_rows'] ?? 250));
        $total = max(1, (int) ceil($items / $size));
        $number = $this->number;
        return [
            'number' => $number, 'total' => $total, 'size' => $size, 'start' => ($number - 1) * $size, 'base' => $path,
            'query' => $query,
            'previous' => match ($number) {
                1 => null,
                2 => $path . $query,
                default => $path . 'page/' . ($number - 1) . "/$query",
            },
            'next' => $number < $total ? $path . 'page/' . ($number + 1) . "/$query" : null,
        ];
    }
}
