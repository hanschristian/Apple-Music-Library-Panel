<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\I18n\Translator;
use MusicLibrary\Storage\CatalogStore;
use MusicLibrary\Storage\InsightStore;
use MusicLibrary\Storage\Scope;
use MusicLibrary\Sync\LibraryBuilder;

/**
 * Finds the page of an address, with the data that its template needs.
 *
 * A page has: path; template, in templates/pages/; type, when it is made of blocks; name, which is
 * its heading; title and description, for the browser and the search engines; index, false to keep
 * it out of the search engines; canonical, the path of the page it is a copy of; pager; and key, which
 * identifies it for what the owner writes on it.
 */
final class Pages
{
    /** Folder of each kind of term, and the page that lists all of them. */
    private const TERMS = [
        'genre' => 'genres/', 'grouping' => 'grouping/', 'language' => 'language/', 'country' => 'country/',
    ];

    /** Lists of albums: name of the order, column and direction. */
    private const ALBUM_ORDERS = [
        'albums/' => ['added_newest', 'added', true],
        'albums/added/oldest/' => ['added_oldest', 'added', false],
        'albums/year/' => ['year_newest', 'year', true],
        'albums/year/oldest/' => ['year_oldest', 'year', false],
        'albums/name/' => ['name_a_z', 'name', false],
        'albums/name/z-a/' => ['name_z_a', 'name', true],
        'albums/artist/' => ['artist_a_z', 'artist', false],
        'albums/artist/z-a/' => ['artist_z_a', 'artist', true],
        'albums/plays/' => ['plays_most', 'plays', true],
        'albums/plays/least/' => ['plays_least', 'plays', false],
    ];

    private readonly Translator $text;
    private readonly CatalogStore $catalog;
    private readonly InsightStore $insights;
    private int $number = 1;

    public function __construct(private readonly View $view)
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
        $page = $this->section($list) ?? $this->item($list);
        if (!$page || ($list !== $path && (!isset($page['pager']) || $this->number === 1))) {
            return null;
        }
        if (isset($page['pager']) && $this->number > $page['pager']['total']) {
            return null;
        }
        $page += ['title' => $page['name']];
        if ($this->number > 1) {
            $page['title'] = $this->text->t('pager.title_page', ['title' => $page['title'], 'n' => $this->number]);
        }
        // The other orders of the albums are the same page.
        $page['key'] = $this->view->own->key(isset(self::ALBUM_ORDERS[$list]) ? 'albums/' : $list);
        return $page + ['path' => $path, 'template' => 'blocks', 'description' => '', 'index' => true, 'pager' => null];
    }

    /** @return iterable<string> addresses for the site map */
    public function all(): iterable
    {
        $sections = [
            '', 'artists/', 'albums/', 'songs/', 'date/', 'explore/', 'personal/', 'charts/', 'stats/', 'loved/',
            'recent/', 'radio/', 'playlist/', 'credits/', 'search/',
        ];
        yield from array_merge($sections, array_values(self::TERMS));
        yield from $this->catalog->paths();
    }

    /** @return array<string, mixed>|null pages that every website has */
    private function section(string $path): ?array
    {
        $t = $this->text->t(...);
        $personal = fn (): array => [$this->view->section('personal', 'personal/')];
        if (isset(self::ALBUM_ORDERS[$path])) {
            return $this->albums($path);
        }
        if ($kind = array_search($path, self::TERMS, true)) {
            $terms = $this->catalog->terms($kind);
            $total = $this->text->n("units.$kind", count($terms));
            return [
                'name' => $t("index.$kind"), 'kind' => $kind, 'terms' => $terms, 'summary' => $total,
                'description' => $t('pages.terms_description', ['count' => $total]),
            ] + ['type' => $kind === 'genre' ? 'genres' : 'terms'];
        }
        return match ($path) {
            '' => ['type' => 'home', 'name' => '', 'description' => strip_tags($this->view->custom('home_text'))],
            'artists/' => $this->artists(),
            'songs/' => $this->songs(),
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
            'loved/' => $this->loved() + ['crumbs' => $personal()],
            'recent/' => $this->recent() + ['crumbs' => $personal()],
            'radio/' => [
                'type' => 'radios', 'name' => $t('nav.radios'),
                'description' => $t('pages.radios_description', [
                    'stations' => $this->text->n('units.radio_station', count($this->catalog->stations())),
                ]),
            ],
            'playlist/' => $this->playlists(),
            'credits/' => [
                'type' => 'credits', 'name' => $t('credits.title'), 'description' => $t('credits.description'),
            ],
            default => null,
        };
    }

    /** @return array<string, mixed>|null pages of the things in the library */
    private function item(string $path): ?array
    {
        $kind = strtok($path, '/');
        if (preg_match('~^date/(\d{4})s/(?:(\d{4})/)?$~', $path, $match)) {
            return isset($match[2]) ? $this->year((int) $match[2], $match[1] . 's') : $this->decade((int) $match[1]);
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

    /** @return array<string, mixed> */
    private function artists(): array
    {
        $total = $this->catalog->totals()['artists'];
        $pager = $this->pager('artists/', $total);
        return [
            'type' => 'artists', 'name' => $this->text->t('nav.artists'), 'pager' => $pager,
            'artists' => $this->catalog->artists($pager['size'], $pager['start']),
            'summary' => $this->text->n('units.artist', $total),
            'description' => $this->text->t('pages.artists_description', ['n' => $this->text->number($total)]),
        ];
    }

    /** @return array<string, mixed> */
    private function albums(string $path): array
    {
        [$name, $order, $descending] = self::ALBUM_ORDERS[$path];
        $total = $this->catalog->totals()['albums'];
        $pager = $this->pager($path, $total, (int) ($this->view->settings['paging.gallery_items'] ?? 24));
        $orderName = $this->text->t("pages.album_orders.$name");
        $default = $path === 'albums/';
        return [
            'type' => 'albums', 'name' => $this->text->t('nav.albums'), 'pager' => $pager,
            'albums' => $this->catalog->albums($order, $descending, $pager['size'], $pager['start']),
            'orders' => array_map(static fn (array $o): string => $o[0], self::ALBUM_ORDERS), 'order' => $name,
            // The other orders have the same albums.
            'index' => $default,
            'canonical' => $default ? null : 'albums/' . ($this->number > 1 ? "page/$this->number/" : ''),
            'summary' => $this->text->t('pages.albums_summary', [
                'albums' => $this->text->n('units.album', $total), 'order' => $orderName,
            ]),
            'description' => $this->text->t('pages.albums_description', [
                'n' => $this->text->number($total), 'order' => $orderName,
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function songs(): array
    {
        $totals = $this->catalog->totals();
        return $this->songPages('songs/', Scope::all(), 'title', $totals['songs']) + [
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
        $pager = $this->pager('loved/', $totals['songs']);
        return [
            'type' => 'loved', 'name' => $this->text->t('nav.loved'), 'pager' => $pager, 'totals' => $totals,
            'albums' => $albums, 'songs' => $this->insights->loved($pager['size'], $pager['start']),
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

    /** @return array<string, mixed>|null */
    private function artist(string $path): ?array
    {
        $artist = $this->catalog->artist($path);
        if (!$artist) {
            return null;
        }
        $order = $this->view->layout->option('artist', 'song_order', 'title') === 'plays' ? 'plays' : 'album';
        return $this->songPages($path, Scope::artist($artist['id']), $order, $artist['songs']) + [
            'type' => 'artist', 'name' => $artist['name'], 'artist' => $artist,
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
            'type' => 'album', 'name' => $album['title'], 'album' => $album,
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
            'type' => $kind, 'name' => $name, 'term' => $term, 'albums' => $albums,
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
        return [
            'type' => 'playlists', 'name' => $this->text->t('nav.playlists'), 'children' => $children,
            'total' => $total, 'description' => $this->text->t('pages.playlists_description'),
        ];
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
            'name' => $playlist['name'], 'playlist' => $playlist,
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
                'description' => $this->text->t('pages.folder_description', [
                    'name' => $playlist['name'], 'playlists' => $this->text->n('units.playlist', count($playlists)),
                ]),
            ];
        }
        $pager = $this->pager($path, $playlist['songs']);
        return $page + [
            'type' => 'playlist', 'pager' => $pager,
            'songs' => $this->catalog->playlistSongs($playlist['id'], $pager['size'], $pager['start']),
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

    /** @return array{songs: list<array<string, mixed>>, pager: array<string, mixed>} */
    private function songPages(string $path, Scope $scope, string $order, int $total): array
    {
        $pager = $this->pager($path, $total);
        return ['songs' => $this->catalog->songs($scope, $order, $pager['size'], $pager['start']), 'pager' => $pager];
    }

    /**
     * @param int|null $size rows of each page: by default, those of the tables
     * @return array{number: int, total: int, size: int, start: int, base: string, previous: ?string, next: ?string}
     */
    private function pager(string $path, int $items, ?int $size = null): array
    {
        $size = max(1, $size ?? (int) ($this->view->settings['paging.table_rows'] ?? 250));
        $total = max(1, (int) ceil($items / $size));
        $number = $this->number;
        return [
            'number' => $number, 'total' => $total, 'size' => $size, 'start' => ($number - 1) * $size, 'base' => $path,
            'previous' => match ($number) {
                1 => null,
                2 => $path,
                default => $path . 'page/' . ($number - 1) . '/',
            },
            'next' => $number < $total ? $path . 'page/' . ($number + 1) . '/' : null,
        ];
    }
}
