<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use Collator;
use MusicLibrary\I18n\Languages;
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
 * is_table, for a list of albums that the owner shows as a table; lists, the other lists of the page, by the name of
 * their block, each one with its items, pager and sort; return, its address when it has a query; combination, on
 * the page of the combinations; crossing, the combination with only what the page is about, so that the links to
 * other genres, countries, decades, artists and years of listening keep it; and mix, the genres of the box that combines them.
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

    /** What the address says of the lists whose pages are not in it: see Layout::main(). */
    public const LISTS = ['albums', 'albums-sort', 'songs', 'songs-sort', 'artists', 'artists-sort'];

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
        if ($this->number === 1 && isset($page['type'])) {
            $page['lists'] = $this->lists($list, $page);
            $page += $this->mix($list, $page['type']);
        }
        $isOther = array_filter($page['lists'] ?? [], static fn (array $l): bool => $l['pager']['query'] !== '' || $l['pager']['number'] > 1);
        if ((isset($page['sort']['asked']) || $isOther) && !isset($page['combination'])) {
            // The same things in another order, or another page of a list that has no address of its own.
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
            'recent/', 'radio/', 'playlist/', 'votes/', 'recommend/', 'credits/', 'search/', 'combine/', 'discover/',
        ];
        yield from array_merge($sections, array_values(self::TERMS), array_map(Statistics::path(...), Statistics::CHARTS));
        yield from array_map(Discoveries::path(...), array_keys(Discoveries::LISTS));
        yield from array_map(static fn (int $year): string => "history/$year/", array_keys($this->view->years->totals()));
        yield from array_column($this->view->ownPages(), 'path');
        yield from $this->catalog->paths();
        // It is already there when an album is by Various Artists.
        if ($this->catalog->countAlbums(Scope::compilations()) > 0 && $this->view->own->key(self::COMPILATIONS) === 'page:' . self::COMPILATIONS) {
            yield self::COMPILATIONS;
        }
    }

    /** @return array<string, mixed>|null pages that every website has */
    private function section(string $path): ?array
    {
        $t = $this->text->t(...);
        $personal = fn (): array => [$this->view->section('personal', 'personal/')];
        if ($kind = array_search($path, self::TERMS, true)) {
            $type = $kind === 'genre' ? 'genres' : 'terms';
            $order = $this->view->layout->block($type, 'list')['order'];
            // A country belongs to the artists, so it has their number where the others have that of the songs.
            $sort = $kind === 'country'
                ? $this->sort(Order::COLUMNS['countries'], str_replace('songs-', 'artists-', $order))
                : $this->sort(Order::COLUMNS['terms'], $order);
            $terms = $this->sortedTerms($kind, $sort['order']);
            $total = $this->text->n("units.$kind", count($terms));
            return $sort['page'] + [
                'type' => $type, 'name' => $t("index.$kind"), 'kind' => $kind, 'terms' => $terms, 'summary' => $total,
                'description' => $t('pages.terms_description', ['count' => $total]),
                'pager' => $this->pager($path, 1, 1, $sort['query']),
            ];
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
            'discover/' => [
                'type' => 'discover', 'name' => $t('nav.discover'), 'description' => $t('pages.discover_description'),
                'crumbs' => [$this->view->section('explore', 'explore/')],
            ],
            'loved/' => $this->loved() + ['crumbs' => $personal()],
            'recent/' => $this->recent() + ['crumbs' => $personal()],
            'radio/' => $this->mapView() + [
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

    /** @return array<string, mixed> the part of the map of the radios that the address asks for */
    private function mapView(): array
    {
        $continent = $this->query['map'] ?? null;
        return is_string($continent) && $continent !== '' ? ['continent' => $continent, 'index' => false] : [];
    }

    /** @return list<array<string, mixed>> every term of a kind. The names go in the order of the language of the page */
    private function sortedTerms(string $kind, Order $order): array
    {
        $terms = $this->catalog->terms($kind);
        if ($kind === 'country') {
            $artists = $this->catalog->artistsByCountry();
            $terms = array_map(static fn (array $t): array => $t + ['artists' => $artists[$t['id']] ?? 0], $terms);
        }
        $names = array_map(fn (array $t): string => $this->text->term($kind, $t['name']), $terms);
        (new Collator(Languages::locale($this->text->language)))->asort($names);
        $terms = array_map(static fn (int $i): array => $terms[$i], array_keys($names));
        if ($order->column === 'name') {
            return $order->descending ? array_reverse($terms) : $terms;
        }
        usort($terms, static fn (array $a, array $b): int => $order->descending
            ? $b[$order->column] <=> $a[$order->column] : $a[$order->column] <=> $b[$order->column]);
        return $terms;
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
            'year' => $year, 'plays' => $plays, 'crossing' => $this->crossing('heard', "history/$year/"),
            'crumbs' => [$this->view->section('personal', 'personal/'), $this->view->section('stats', 'stats/')],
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
        return $this->artistPages('artists/', 'artists', Scope::allArtists(), $total) + [
            'type' => 'artists', 'name' => $this->text->t('nav.artists'), 'summary' => $this->text->n('units.artist', $total),
            'description' => $this->text->t('pages.artists_description', ['n' => $this->text->number($total)]),
        ];
    }

    /** @return array<string, mixed> */
    private function albums(): array
    {
        $total = $this->catalog->totals()['albums'];
        return $this->albumPages('albums/', 'albums', Scope::allAlbums(), $total) + [
            'type' => 'albums', 'name' => $this->text->t('nav.albums'), 'summary' => $this->text->n('units.album', $total),
            'description' => $this->text->t('pages.albums_description', ['n' => $this->text->number($total)]),
        ];
    }

    /** @return array<string, mixed>|null null when there are none */
    private function compilations(): ?array
    {
        $total = $this->catalog->countAlbums(Scope::compilations());
        return $total === 0 ? null : $this->albumPages(self::COMPILATIONS, 'compilations', Scope::compilations(), $total) + [
            'type' => 'compilations', 'name' => $this->text->t('compilations.title'), 'summary' => $this->text->n('units.album', $total),
            'crumbs' => [$this->view->section('albums', 'albums/')],
            'description' => $this->text->t('compilations.description', ['albums' => $this->text->n('units.album', $total)]),
        ];
    }

    /**
     * The lists of albums, songs and artists that are on the page and whose pages are not in its address: see Layout::main().
     *
     * @param array<string, mixed> $page
     * @return array<string, array<string, mixed>> by the name of the block
     */
    private function lists(string $path, array $page): array
    {
        $type = $page['type'];
        if ($type === 'radios') {
            return $this->stationLists($path);
        }
        $has = array_diff(array_intersect(Layout::LISTS, $this->view->layout->names($type)), [Layout::main($type)]);
        if (!$has || (array_key_exists('scope', $page) && $page['scope'] === null)) {
            return [];
        }
        $query = isset($page['combination']) ? $page['combination']->query() : '';
        $lists = [];
        foreach ($has as $list) {
            if ($list === 'songs') {
                $scope = View::scope($page);
                $lists[$list] = $this->songPages($path, $type, $scope, $this->catalog->count($scope)['songs'], $query, true);
                continue;
            }
            if ($list === 'artists') {
                $scope = self::artistsOf($page['term']);
                $lists[$list] = $this->artistPages($path, $type, $scope, $this->catalog->countArtists($scope), true);
                continue;
            }
            $scope = match (true) {
                $type === 'artist' => Scope::albumsBy($page['artist']['id']),
                $type === 'song' => Scope::albumsBy($page['song']['artist_id']),
                $type === 'loved' => Scope::lovedAlbums(),
                isset($page['scope']) => Scope::albumsWith($page['scope']),
                default => Scope::allAlbums(),
            };
            $lists[$list] = $this->albumPages($path, $type, $scope, $this->catalog->countAlbums($scope), $query, true);
        }
        return $lists;
    }

    /** @return array<string, array<string, mixed>> the order of each list of stations of the page of the radios, by its block */
    private function stationLists(string $path): array
    {
        $lists = [];
        foreach ($this->view->layout->names('radios') as $block) {
            if (Layout::hasStations('radios', $block)) {
                $sort = $this->sort(Order::COLUMNS['stations'], $this->view->layout->block('radios', $block)['order'], prefix: "$block-");
                // They have no other pages.
                $lists[$block] = $sort['page'] + ['pager' => $this->pager($path, 1, 1, $sort['query'], $block)];
            }
        }
        return $lists;
    }

    /**
     * Albums, as covers or as a table, with their pager and sort.
     *
     * @param Scope $scope of albums
     * @param string $query what the address has besides
     * @param bool $isOther it is not the main list of the page: see Layout::main()
     * @return array<string, mixed>
     */
    private function albumPages(string $path, string $type, Scope $scope, int $total, string $query = '', bool $isOther = false): array
    {
        $prefix = $isOther ? 'albums-' : '';
        $block = $this->view->layout->block($type, 'albums');
        $isTable = $block['view'] === 'list';
        $sort = $this->sort(
            Layout::sorts($type, 'albums'),
            $block['order'],
            $query,
            $prefix
        );
        $pager = $this->pager($path, $total, $block['limit'], $sort['query'], $isOther ? 'albums' : null);
        $albums = $this->catalog->albums($scope, $sort['order'], $pager['size'], $pager['start']);
        return $sort['page'] + [
            'pager' => $pager, 'albums' => $albums, 'is_table' => $isTable,
            'genres' => $isTable ? $this->catalog->genresOf(array_column($albums, 'id'), self::ALBUM_GENRES) : [],
        ];
    }

    /**
     * Artists, with their photos or as a table, with their pager and sort.
     *
     * @param Scope $scope of artists
     * @param bool $isOther it is not the main list of the page: see Layout::main()
     * @return array<string, mixed>
     */
    private function artistPages(string $path, string $type, Scope $scope, int $total, bool $isOther = false): array
    {
        $block = $this->view->layout->block($type, 'artists');
        $sort = $this->sort(Order::COLUMNS['artists'], $block['order'], prefix: $isOther ? 'artists-' : '');
        $pager = $this->pager($path, $total, $block['limit'], $sort['query'], $isOther ? 'artists' : null);
        return $sort['page'] + [
            'pager' => $pager, 'is_table' => $block['view'] === 'list',
            'artists' => $this->catalog->artists($scope, $sort['order'], $pager['size'], $pager['start']),
        ];
    }

    /** The artists of a term. A song can have the country of the artist of its album, and that is not the one of its artist. */
    private static function artistsOf(array $term): Scope
    {
        return $term['kind'] === 'country' ? Scope::artistsFrom($term['id']) : Scope::artistsWith(Scope::term($term['id']));
    }

    /** @return array<string, mixed> */
    private function songs(): array
    {
        $totals = $this->catalog->totals();
        return $this->songPages('songs/', 'songs', Scope::all(), $totals['songs']) + [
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
        $albums = $this->catalog->countAlbums(Scope::lovedAlbums());
        $block = $this->view->layout->block('loved', 'songs');
        $sort = $this->sort(Layout::sorts('loved', 'songs'), $block['order']);
        $pager = $this->pager('loved/', $totals['songs'], $block['limit'], $sort['query']);
        // The ones that are not in the library have only their names.
        $songs = array_map(static fn (array $row): array => ($row['song'] ?? [
            'title' => $row['title'], 'artist' => $row['artist'], 'album' => '', 'year' => null, 'length' => null, 'plays' => 0, 'loved' => 0,
            'path' => null, 'artist_path' => null, 'album_path' => null,
        ]) + ['apple' => $row['apple'], 'lastfm' => $row['lastfm']], $this->insights->loved($sort['order'], $pager['size'], $pager['start']));
        return $sort['page'] + [
            'type' => 'loved', 'scope' => Scope::loved(), 'crossing' => $this->crossing('loved', 'loved/'), 'name' => $this->text->t('nav.loved'), 'pager' => $pager, 'totals' => $totals,
            'album_total' => $albums, 'songs' => $songs,
            'description' => $this->text->t('pages.loved_description', [
                'songs' => $this->text->n('units.song', $totals['songs']),
                'albums' => $this->text->n('units.album', $albums),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function recent(): array
    {
        $songs = $this->catalog->count(Scope::heard())['songs'];
        $stations = $this->catalog->lastStations();
        $total = $songs + count($stations);
        $counts = [$this->text->n('units.song', $songs), ...$stations ? [$this->text->n('units.radio_station', count($stations))] : []];
        $block = $this->view->layout->block('recent', 'songs');
        $sort = $this->sort(Order::COLUMNS['songs'], $block['order']);
        $pager = $this->pager('recent/', $total, $block['limit'], $sort['query']);
        // Without the scope: the other blocks are about the whole library.
        return $sort['page'] + [
            'type' => 'recent', 'name' => $this->text->t('nav.recent'), 'total' => $total, 'counts' => $counts, 'pager' => $pager,
            'songs' => $this->catalog->played($sort['order'], $stations, $pager['size'], $pager['start']),
            'description' => $this->text->t('pages.recent_description', ['songs' => implode(', ', $counts)]),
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
        $scope = Scope::artist($artist['id']);
        return $this->songPages($path, 'artist', $scope, $artist['songs']) + [
            'type' => 'artist', 'scope' => $scope, 'crossing' => $this->crossing('artist', $path), 'name' => $artist['name'], 'artist' => $artist,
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
            'type' => 'album', 'scope' => Scope::album($album['id']), 'crossing' => $this->crossing('album', $path), 'name' => $album['title'], 'album' => $album,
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
            'crossing' => $this->crossing('artist', (string) $song['artist_path']),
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
        $albums = $this->catalog->countAlbums(Scope::albumsWith($scope));
        return $this->songPages($path, $kind, $scope, $term['songs']) + [
            'type' => $kind, 'scope' => $scope, 'name' => $name, 'term' => $term, 'album_total' => $albums,
            'artist_total' => $this->catalog->countArtists(self::artistsOf($term)),
            'decades' => $this->mainDecades($scope), 'crossing' => Combination::from([$kind => basename($path)], $this->catalog, $this->view->years),
            'crumbs' => [$this->view->link(
                self::TERMS[$kind],
                $this->text->t("index.$kind"),
                $this->text->t("index_titles.$kind")
            )],
            'description' => $this->text->t('pages.term_description', [
                'name' => $name, 'songs' => $this->text->n('units.song', $term['songs']),
                'albums' => $this->text->n('units.album', $albums),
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
        return $this->songPages("date/{$first}s/", 'decade', $scope, $totals['songs']) + [
            'type' => 'decade', 'name' => $this->text->decade("{$first}s"), 'start' => $first + 1, 'years' => $years,
            'scope' => $scope, 'totals' => $totals, 'crumbs' => [$this->view->section('dates', 'date/')],
            'crossing' => Combination::from(['decade' => "{$first}s"], $this->catalog, $this->view->years),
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
        $albums = $this->catalog->countAlbums(Scope::albumsWith($scope));
        return $this->songPages("date/$decade/$year/", 'year', $scope, $totals['songs']) + [
            'type' => 'year', 'name' => (string) $year, 'decade' => $decade, 'scope' => $scope, 'totals' => $totals,
            'album_total' => $albums, 'crossing' => $this->crossing('year', "date/$decade/$year/"),
            'crumbs' => [$this->view->section('dates', 'date/'), $this->view->decade($decade)],
            'description' => $this->text->t('pages.year_description', [
                'year' => $year, 'songs' => $this->text->n('units.song', $totals['songs']),
                'albums' => $this->text->n('units.album', $albums),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function playlists(): array
    {
        [$folders, $total] = $this->playlistFolders();
        return [
            'type' => 'playlists', 'name' => $this->text->t('nav.playlists'), 'folders' => $folders,
            'total' => $total, 'description' => $this->text->t('pages.playlists_description'),
        ];
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} the folders with their playlists, the ones without a folder at the end, and number of playlists */
    public function playlistFolders(): array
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
        return [$folders, $total];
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
            'crossing' => $this->crossing('playlist', $path),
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
        $block = $this->view->layout->block('playlist', 'songs');
        $sort = $this->sort(Layout::sorts('playlist', 'songs'), $block['order']);
        $pager = $this->pager($path, $playlist['songs'], $block['limit'], $sort['query']);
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

    /** The combination with only what a page is about. Null: it cannot be combined, as the page of Various Artists. */
    private function crossing(string $kind, string $path): ?Combination
    {
        $combination = Combination::from([$kind => Combination::slug($kind, $path)], $this->catalog, $this->view->years);
        return $combination->chosen ? $combination : null;
    }

    /** @return array<string, mixed> */
    private function combine(): array
    {
        $combination = Combination::from($this->query, $this->catalog, $this->view->years);
        $scope = $combination->scope();
        $totals = $scope === null ? null : $this->catalog->summary($scope);
        $page = [
            'type' => 'combine', 'name' => $this->text->t('combine.title'), 'combination' => $combination,
            'choices' => $this->choices($combination, $combination->fields()), 'scope' => $scope, 'totals' => $totals,
            'crumbs' => [$this->view->section('explore', 'explore/')],
            'description' => $this->text->t('combine.description'),
        ];
        if ($scope === null) {
            return $page;
        }
        // Too many addresses for the search engines: only the page without a choice is for them.
        return ['name' => $this->view->namesOf($combination->chosen), 'index' => false]
            + $this->songPages('combine/', 'combine', $scope, $totals['songs'], $combination->query()) + $page;
    }

    /**
     * What can be chosen in each field of a combination, with the songs that it has with the others.
     *
     * @param list<string> $slots
     * @return array<string, list<array<string, mixed>>> by slot: slug, kind, name, path, songs, and label, which is the name in the language
     */
    private function choices(Combination $combination, array $slots): array
    {
        $choices = [];
        foreach ($slots as $slot) {
            $kind = Combination::SLOTS[$slot];
            $rest = $combination->without($slot);
            $chosen = $combination->chosen[$slot] ?? null;
            $rows = match ($kind) {
                'decade', 'year', 'heard' => $this->dates($kind, $rest, array_diff_key($combination->chosen, [$slot => 0]) === []),
                // There are too many to offer all of them.
                'artist', 'album', 'playlist', 'loved' => [['songs' => $this->catalog->count($combination->scope())['songs']] + $chosen],
                default => $this->catalog->termsOf($kind, $rest),
            };
            if ($chosen && !in_array($chosen['path'], array_column($rows, 'path'), true)) {
                $rows[] = ['songs' => 0] + $chosen;
            }
            $others = array_column(array_diff_key($combination->chosen, [$slot => 0]), 'path');
            $rows = array_map(
                fn (array $row): array => [
                    'slug' => Combination::slug($kind, $row['path']),
                    'label' => $kind === 'heard' ? (string) $row['name'] : $this->view->nameOf($row),
                ] + $row,
                array_values(array_filter($rows, static fn (array $row): bool => !in_array($row['path'], $others, true)))
            );
            $choices[$slot] = in_array($kind, ['decade', 'year', 'heard'], true) ? $rows : $this->text->sorted($rows, 'label');
        }
        return $choices;
    }

    /** @return list<array<string, mixed>> decades, years or years of listening of a scope, as in choices() */
    private function dates(string $kind, Scope $scope, bool $isAll): array
    {
        $songs = match ($kind) {
            'decade' => $this->catalog->decadesOf($scope),
            'year' => $this->catalog->songYears($scope),
            'heard' => array_reverse($this->view->years->songs($isAll ? null : $scope), true),
        };
        $path = static fn (int|string $date): string => match ($kind) {
            'decade' => "date/$date/",
            'year' => 'date/' . LibraryBuilder::decade($date) . "/$date/",
            'heard' => "history/$date/",
        };
        return array_map(
            static fn (int|string $date, int $n): array => ['kind' => $kind, 'name' => (string) $date, 'path' => $path($date), 'songs' => $n],
            array_keys($songs),
            $songs
        );
    }

    /**
     * The box that combines genres, in the pages that have it. Its button goes to the page of the combinations. The address of
     * this one can have genres too: then each field only offers what has songs with them, which is what site.js asks for.
     *
     * @return array<string, mixed>
     */
    private function mix(string $path, string $type): array
    {
        if (!$this->view->layout->has($type, 'mix')) {
            return [];
        }
        $slots = array_intersect(Combination::SLOTS, ['genre']);
        $mix = Combination::from(array_intersect_key($this->query, $slots), $this->catalog, $this->view->years);
        $fields = array_intersect(array_keys($slots), ['genre', 'genre2', ...$mix->fields()]);
        return ['mix' => $mix, 'choices' => $this->choices($mix, $fields)]
            + ($mix->chosen ? ['index' => false, 'canonical' => $path] : []);
    }

    /**
     * @param string $type of the page
     * @param string $query what the address has besides the order
     * @param bool $isOther it is not the main list of the page: see Layout::main()
     * @return array<string, mixed> songs, pager and sort
     */
    private function songPages(string $path, string $type, Scope $scope, int $total, string $query = '', bool $isOther = false): array
    {
        $block = $this->view->layout->block($type, 'songs');
        $sort = $this->sort(Order::COLUMNS['songs'], $block['order'], $query, $isOther ? 'songs-' : '');
        $pager = $this->pager($path, $total, $block['limit'], $sort['query'], $isOther ? 'songs' : null);
        return $sort['page'] + [
            'songs' => $this->catalog->songs($scope, $sort['order'], $pager['size'], $pager['start']), 'pager' => $pager,
        ];
    }

    /**
     * The order of a list: the one of the address or the one of the block.
     *
     * @param array<string, string> $columns
     * @param string|null $default such as plays-desc. Null: the list has an order of its own, which is no column
     * @param string $query what the address has besides the order
     * @param string $prefix of the name that the order has in the address
     * @return array{order: ?Order, query: string, page: array<string, mixed>}
     */
    private function sort(array $columns, ?string $default, string $query = '', string $prefix = ''): array
    {
        $name = "{$prefix}sort";
        $asked = is_string($this->query[$name] ?? null) ? Order::from($this->query[$name], $columns) : null;
        $order = $asked ?? ($default === null ? null : Order::from($default, $columns));
        $query = implode('&', array_filter([$query, $asked === null ? '' : "$name=$asked"]));
        $query = $query === '' ? '' : "?$query";
        return ['order' => $order, 'query' => $query, 'page' => [
            'sort' => ['columns' => $columns, 'order' => $order, 'asked' => $asked, 'name' => $name],
        ]];
    }

    /**
     * @param string $query of the address of every page
     * @param string|null $name of a list that has its number of page in the query, or null when it is in the address
     * @return array{number: int, total: int, size: int, start: int, base: string, query: string, previous: ?string,
     *     next: ?string, link: \Closure, name: ?string}
     */
    private function pager(string $path, int $items, int $size, string $query = '', ?string $name = null): array
    {
        $total = max(1, (int) ceil($items / $size));
        $asked = $name === null ? $this->number : max(1, (int) (is_string($this->query[$name] ?? null) ? $this->query[$name] : 1));
        $number = $name === null ? $asked : min($asked, $total);
        $link = $name === null
            ? static fn (int $n): string => $path . ($n === 1 ? '' : "page/$n/") . $query
            : static fn (int $n): string => $path . ($n === 1 ? $query : ($query === '' ? '?' : "$query&") . "$name=$n") . "#$name-list";
        return [
            'number' => $number, 'total' => $total, 'size' => $size, 'start' => ($number - 1) * $size, 'base' => $path,
            'query' => $query, 'previous' => $number > 1 ? $link($number - 1) : null, 'next' => $number < $total ? $link($number + 1) : null,
            'link' => $link, 'name' => $name,
        ];
    }
}
