<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\I18n\Names as TermNames;
use MusicLibrary\Panel\Field;
use MusicLibrary\Panel\InvalidValue;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Storage\PanelStore;
use MusicLibrary\Storage\Scope;
use MusicLibrary\Storage\UrlStore;
use MusicLibrary\Sync\LibraryBuilder;
use MusicLibrary\Sync\Text;

/** Tags of the songs, one or many at a time, and what the Mac is asked to write in Music (docs/corrections.md). */
final class Songs extends Section
{
    /** Fields of the form, in groups. */
    public const GROUPS = [
        'names' => ['title', 'artist', 'album_artist', 'album'],
        'kinds' => ['genre', 'grouping', 'language', 'year', 'original_year'],
        'numbers' => ['track', 'track_total', 'disc', 'disc_total'],
        'people' => ['composer', 'lyricist', 'conductor', 'remixer'],
        'release' => ['label', 'catalog_number', 'release_country', 'copyright', 'isrc', 'work', 'bpm', 'musical_key'],
        'music' => ['loved', 'album_loved', 'rating'],
        'texts' => ['comments', 'lyrics'],
    ];

    /** Fields that every song has its own value of. With several songs, they are in a table. */
    private const OWN = ['title', 'track', 'isrc', 'lyrics'];

    /** Columns of that table. */
    public const ROW = ['disc', 'track', 'title', 'artist'];

    /** Fields that songs can be looked for without. */
    public const MISSING = [
        'genre', 'language', 'year', 'original_year', 'grouping', 'track', 'composer', 'label', 'lyrics',
    ];

    public const NUMBERS = [
        'year' => [1000, 2099], 'original_year' => [1000, 2099], 'track' => [1, 999], 'track_total' => [1, 999],
        'disc' => [1, 99], 'disc_total' => [1, 99], 'bpm' => [1, 999],
    ];

    /** Music counts from 0 to 100, 20 for each star. */
    public const RATINGS = [20, 40, 60, 80, 100];

    /** Groups that are in sight on the pages of the website. The others are in a list that opens. */
    public const FIRST = ['names', 'kinds', 'music'];

    private const LONG = ['comments' => 5000, 'lyrics' => 50000];

    private const PAGE = 100;
    private const MOST = 2000;
    private const CHANGES = 10;
    private const SHOWN = 30;

    /** First version of the agent that takes orders. */
    private const AGENT = '0.8.0';

    public function show(Request $request): array
    {
        $store = new OrderStore($this->desk->db);
        $seen = $this->desk->agent->get('seen');
        $common = [
            'counts' => $store->counts(), 'tab' => 'songs', 'title' => $this->t('nav.songs'), 'template' => 'songs',
            'isOld' => $seen === null || version_compare($seen['version'], self::AGENT, '<'),
            'problem' => $this->desk->agent->jobs()['orders'] ?? null,
        ];
        if ($request->text('tab') === 'changes') {
            $pages = max(1, (int) ceil($store->countBatches() / self::CHANGES));
            $number = min(self::pageNumber($request), $pages);
            return [
                'tab' => 'changes', 'batches' => $store->batches(self::CHANGES, ($number - 1) * self::CHANGES, self::SHOWN),
                'pager' => ['number' => $number, 'total' => $pages, 'base' => 'songs/?tab=changes'],
                'folders' => array_column($this->desk->view->catalog->playlists(), 'name', 'uid'),
            ] + $common;
        }
        [$scope, $name, $isSong] = $this->scope($request);
        if ($scope === null) {
            return ['template' => 'missing', 'title' => $this->t('missing')];
        }
        $total = $this->desk->view->catalog->count($scope)['songs'];
        $filter = $this->filter($request);
        if ($isSong || $request->text('edit') !== '') {
            $songs = $this->chosen($request, $scope);
            return $songs ? $this->form($request, $songs, $total, $name, $isSong) + $common : [
                'template' => 'missing', 'title' => $this->t('missing'),
            ];
        }
        $pages = max(1, (int) ceil($total / self::PAGE));
        $number = min(self::pageNumber($request), $pages);
        return [
            'songs' => $store->songs($scope, self::PAGE, ($number - 1) * self::PAGE), 'total' => $total, 'name' => $name,
            'filter' => $filter, 'canEditAll' => $total <= self::MOST,
            'pager' => ['number' => $number, 'total' => $pages, 'base' => 'songs/?' . http_build_query($filter)],
        ] + $common;
    }

    /**
     * What templates/edit/songs.php needs to correct the songs of a page of the website, there. The form goes to
     * this section, which also answers when something is wrong.
     *
     * @param string $path of a song, an album or an artist
     * @return array<string, mixed>|null null when the page has no songs in the library
     */
    public function ofPage(string $path): ?array
    {
        $request = new Request('', ['of' => $path, 'edit' => 'all']);
        [$scope, $name, $isSong] = $this->scope($request);
        $total = $scope === null ? 0 : $this->desk->view->catalog->count($scope)['songs'];
        if ($total === 0) {
            return null;
        }
        $songs = $this->chosen($request, $scope);
        $form = $songs ? $this->form($request, $songs, $total, $name, $isSong) : [];
        return [
            'action' => 'admin/songs/?' . http_build_query($request->query, '', '&', PHP_QUERY_RFC3986), 'total' => $total,
            // An artist can have songs of many albums: their titles and numbers are changed on the pages of those.
            'rows' => ($form['rows'] ?? false) && str_starts_with($path, 'album/'),
        ] + $form;
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new OrderStore($this->desk->db);
        $now = $this->desk->now;
        if ($action === 'undo' || $action === 'retry') {
            $count = $this->desk->db->transaction(function () use ($store, $action, $request, $now): int {
                $count = $store->$action((int) $request->field('batch'), $now);
                if ($count && $action === 'undo') {
                    $this->desk->rebuild();
                }
                return $count;
            });
            return $count ? Outcome::done($action === 'undo' ? 'order_undone' : 'asked') : Outcome::error('form');
        }
        [$scope, , $isSong] = $this->scope($request);
        $songs = $scope === null ? [] : $this->chosen($request, $scope);
        if (!$songs) {
            return Outcome::error('form');
        }
        if ($action === 'playlist') {
            $name = $request->field('name', 200);
            if ($name === '') {
                return Outcome::error('required', field: 'name');
            }
            $store->makePlaylist($name, array_column($songs, 'uid'), $now);
            return Outcome::done('playlist_asked', ['name' => $name], 'songs/?tab=changes');
        }
        if ($action !== 'correct') {
            return Outcome::error('form');
        }
        $artist = $this->artist($request);
        if ($request->field('seen') !== self::mark($songs, $artist)) {
            return Outcome::error('songs_changed');
        }
        try {
            $changes = $this->changes($request, $songs);
        } catch (InvalidValue $error) {
            return Outcome::invalid($error, $error->field);
        }
        $written = $request->field('country', 100);
        $hasCountry = $artist !== null && isset($request->form['country']) && $written !== $this->countryName($artist);
        $country = $hasCountry ? TermNames::countryCalled($written) : null;
        if ($hasCountry && $written !== '' && $country === null) {
            return Outcome::error('country_unknown', field: 'country');
        }
        $count = $this->desk->db->transaction(function () use ($store, $changes, $now, $request, $hasCountry, $country): int {
            $count = $store->correct($changes, $now);
            if ($count) {
                $this->desk->rebuild();
            }
            // The artist can be another one now.
            if ($hasCountry && $artist = $this->artist($request)) {
                (new PanelStore($this->desk->db))->setCountry($artist['id'], $country);
                $this->desk->rebuild();
            }
            return $count;
        });
        $outcome = match (true) {
            $count > 0 => Outcome::done('corrected', ['n' => $count], rtrim('songs/?' . http_build_query(
                $isSong ? ['of' => $this->songPath($songs[0]['id'])] : $this->filter($request)
            ), '?')),
            $hasCountry => Outcome::done(),
            default => Outcome::done('nothing_changed'),
        };
        return $request->field('site') === '1'
            ? $outcome->at($this->pageAfter($request->text('of', 1000), $songs[0]['id'], $isSong) . '?edit#' . PageEditor::SONGS)
            : $outcome;
    }

    private function songPath(int $id): string
    {
        return $this->desk->view->catalog->songsById([$id])[$id]['path'];
    }

    /** Address that a page has after its songs were corrected. An artist or an album can be gone: then, that of a song. */
    private function pageAfter(string $path, int $song, bool $isSong): string
    {
        $path = (new UrlStore($this->desk->db))->find($path)['path'] ?? $path;
        return $isSong || $this->page($path)[0] === null ? $this->songPath($song) : $path;
    }

    /** @return array{id: int, name: string, country: ?string}|null whose country the form has: only that of one page */
    private function artist(Request $request): ?array
    {
        $path = $request->text('of', 1000);
        if ($path === '' || $request->text('edit') === 'chosen') {
            return null;
        }
        return (new PanelStore($this->desk->db))->artistOf((new UrlStore($this->desk->db))->find($path)['path'] ?? $path);
    }

    /** @param array{country: ?string} $artist */
    private function countryName(array $artist): string
    {
        return $artist['country'] === null ? '' : $this->desk->view->text->term('country', $artist['country']);
    }

    // Which songs

    /** @return array<string, string> what the list is filtered by, for its addresses */
    private function filter(Request $request): array
    {
        return array_filter([
            'q' => $request->text('q'), 'missing' => $request->text('missing'), 'of' => $request->text('of', 1000),
        ], static fn (string $text): bool => $text !== '');
    }

    /** @return array{?Scope, string, bool} the songs, the name of the page of the website that has them, and whether it is a song */
    private function scope(Request $request): array
    {
        $scope = Scope::all();
        $name = '';
        $isSong = false;
        $path = $request->text('of', 1000);
        if ($path !== '') {
            [$of, $name, $isSong] = $this->page($path);
            if ($of === null) {
                return [null, '', false];
            }
            $scope = $of;
        }
        $missing = $request->text('missing');
        if (in_array($missing, self::MISSING, true)) {
            $scope = Scope::both($scope, Scope::without(OrderStore::COLUMNS[$missing]));
        }
        $words = array_filter(explode(' ', Text::words($request->text('q'))));
        if ($words) {
            $ids = [];
            foreach ((new OrderStore($this->desk->db))->texts() as $song) {
                $text = Text::words($song['text']);
                foreach ($words as $word) {
                    if (!str_contains($text, $word)) {
                        continue 2;
                    }
                }
                $ids[] = $song['id'];
            }
            $scope = Scope::both($scope, Scope::songs($ids));
        }
        return [$scope, $name, $isSong];
    }

    /** The songs of a page of the website. @return array{?Scope, string, bool} */
    private function page(string $path): array
    {
        if (str_starts_with($path, 'combine/?')) {
            parse_str(substr($path, 9), $query);
            $combination = Combination::from($query, $this->desk->view->catalog);
            $names = array_map(
                fn (array $c): string => isset($c['id']) ? $this->desk->view->text->term($c['kind'], $c['name']) : $c['name'],
                $combination->chosen
            );
            return [$combination->scope(), implode(' · ', $names), false];
        }
        $path = (new UrlStore($this->desk->db))->find($path)['path'] ?? $path;
        $catalog = $this->desk->view->catalog;
        if (preg_match('~^date/(\d{4})s/(?:(\d{4})/)?$~', $path, $match)) {
            $first = (int) ($match[2] ?? $match[1] + 1);
            return [Scope::years($first, isset($match[2]) ? $first : $first + 9), $match[2] ?? "$match[1]s", false];
        }
        $kind = strtok($path, '/');
        $item = match ($kind) {
            'song' => $catalog->song($path),
            'album' => $catalog->album($path),
            'artist' => $catalog->artist($path),
            'playlist' => $catalog->playlist($path),
            default => $catalog->term($path),
        };
        if ($item === null) {
            return [null, '', false];
        }
        return match ($kind) {
            'song' => [Scope::songs([$item['id']]), $item['title'], true],
            'album' => [Scope::album($item['id']), $item['title'], false],
            'artist' => [Scope::artist($item['id']), $item['name'], false],
            'playlist' => [Scope::playlist($item['id']), $item['name'], false],
            default => [Scope::term($item['id']), $this->desk->view->text->term($item['kind'], $item['name']), false],
        };
    }

    /** @return list<array<string, mixed>> songs to edit: the ones of the address, or all of the list */
    private function chosen(Request $request, Scope $scope): array
    {
        $ids = $request->query['songs'] ?? null;
        if ($request->text('edit') === 'chosen') {
            $scope = Scope::songs(array_map(intval(...), array_filter((array) $ids, is_scalar(...))));
        } elseif ($this->desk->view->catalog->count($scope)['songs'] > self::MOST) {
            return [];
        }
        $songs = (new OrderStore($this->desk->db))->songs($scope);
        $playlist = str_starts_with($request->text('of', 1000), 'playlist/')
            ? $this->desk->view->catalog->playlist($request->text('of', 1000)) : null;
        if ($playlist !== null) {
            $order = array_flip(array_column(
                $this->desk->view->catalog->playlistSongs($playlist['id'], -1, 0),
                'id'
            ));
            usort($songs, static fn (array $a, array $b): int => ($order[$a['id']] ?? 0) <=> ($order[$b['id']] ?? 0));
        }
        return $songs;
    }

    // The form

    /**
     * @param non-empty-list<array<string, mixed>> $songs
     * @return array<string, mixed>
     */
    private function form(Request $request, array $songs, int $total, string $name, bool $isSong): array
    {
        $isOne = count($songs) === 1;
        $store = new PanelStore($this->desk->db);
        $groups = [];
        foreach (self::GROUPS as $group => $fields) {
            $groups[$group] = array_values($isOne ? $fields : array_diff($fields, self::OWN));
        }
        $isSent = $request->method === 'POST' && $request->field('action') === 'correct';
        $artist = $this->artist($request);
        $values = [];
        foreach (array_merge(...array_values($groups)) as $field) {
            $values[$field] = self::common($songs, $field) + [
                'sent' => $isSent && is_string($request->form['all'][$field] ?? null) ? $request->form['all'][$field] : null,
            ];
        }
        return [
            'template' => 'song-form', 'songs' => $songs, 'isOne' => $isOne, 'groups' => array_filter($groups),
            'inputs' => $values, 'rows' => !$isOne && count($songs) <= self::PAGE, 'name' => $name,
            'sentRows' => $isSent && is_array($request->form['row'] ?? null) ? $request->form['row'] : [],
            'seen' => self::mark($songs, $artist), 'isFromSite' => $request->field('site') === '1',
            'country' => $artist === null ? null : [
                'artist' => $artist['name'],
                'value' => $isSent ? $request->field('country', 100) : $this->countryName($artist),
            ],
            'title' => $isOne ? $songs[0]['title'] : $this->desk->view->text->n('units.song', count($songs)),
            'suggestions' => [
                'genre' => $store->terms('genre'), 'grouping' => $store->terms('grouping'),
                'language' => $store->terms('language'), 'album_artist' => $store->albumArtists(),
            ] + ($artist === null ? [] : ['country' => $this->desk->countries()]),
            'parent' => [rtrim('songs/?' . http_build_query($isSong ? [] : $this->filter($request)), '?'), $this->t('nav.songs')],
        ];
    }

    /**
     * The value that all the songs have in a field.
     *
     * @param list<array<string, mixed>> $songs
     * @return array{value: string|int|null, isMixed: bool}
     */
    private static function common(array $songs, string $field): array
    {
        $values = array_unique(array_column($songs, $field), SORT_REGULAR);
        return ['value' => count($values) === 1 ? reset($values) : null, 'isMixed' => count($values) > 1];
    }

    /** Changes when any of the songs does, so that a form of an old page cannot put old values back. */
    private static function mark(array $songs, ?array $artist): string
    {
        return sha1(json_encode(
            [$artist, ...array_map(static fn (array $s): array => array_diff_key($s, ['state' => 0, 'path' => 0, 'album_path' => 0]), $songs)],
            JSON_THROW_ON_ERROR
        ));
    }

    // What was sent

    /**
     * New values of each song. A field that was left as it was does not change anything.
     *
     * @param list<array<string, mixed>> $songs
     * @return array<string, array<string, string|int|bool|null>> by ID (uid) and field
     * @throws InvalidValue
     */
    private function changes(Request $request, array $songs): array
    {
        $isOne = count($songs) === 1;
        $sent = is_array($request->form['all'] ?? null) ? $request->form['all'] : [];
        $emptied = is_array($request->form['empty'] ?? null) ? $request->form['empty'] : [];
        $all = [];
        foreach ($isOne ? array_keys(OrderStore::COLUMNS) : array_diff(array_keys(OrderStore::COLUMNS), self::OWN) as $field) {
            if (!isset($sent[$field])) {
                continue;
            }
            $common = self::common($songs, $field);
            // What a file already has can be out of the limits.
            if (!$common['isMixed'] && $sent[$field] === (string) $common['value']) {
                continue;
            }
            $isEmptied = $common['isMixed'] && ($emptied[$field] ?? '') === '1' && !in_array($field, OrderStore::REQUIRED, true);
            if ($common['isMixed'] && !$isEmptied && trim((string) $sent[$field]) === '') {
                continue;
            }
            $value = $isEmptied ? null : self::read($field, $sent[$field], "all[$field]");
            if ($common['isMixed'] || !self::isSame($field, $value, $common['value'])) {
                $all[$field] = $value;
            }
        }
        $rows = is_array($request->form['row'] ?? null) && !$isOne ? $request->form['row'] : [];
        $changes = [];
        foreach ($songs as $song) {
            $new = $all;
            foreach (self::ROW as $field) {
                $input = $rows[$song['id']][$field] ?? null;
                if ($input !== null) {
                    $value = self::read($field, $input, "row[{$song['id']}][$field]");
                    if (!self::isSame($field, $value, $song[$field])) {
                        $new[$field] = $value;
                    }
                }
            }
            if ($new) {
                $changes[$song['uid']] = $new;
            }
        }
        return $changes;
    }

    /** Spaces and ends of line that a browser changes are not a correction. */
    private static function isSame(string $field, string|int|bool|null $value, string|int|null $old): bool
    {
        return $value === (is_string($old) ? self::text($field, $old) : (is_bool($value) ? (bool) $old : $old));
    }

    private static function read(string $field, mixed $input, string $name): string|int|bool|null
    {
        $text = is_string($input) ? $input : '';
        try {
            if ($field === 'loved' || $field === 'album_loved') {
                return $text === '1';
            }
            if ($field === 'rating') {
                return max(0, min(100, (int) $text)) ?: null;
            }
            if (isset(self::NUMBERS[$field])) {
                return trim($text) === '' ? null : (new Field('whole', null, ...self::NUMBERS[$field]))->read($text);
            }
            $value = self::text($field, $text);
            if ($value === null && in_array($field, OrderStore::REQUIRED, true)) {
                throw new InvalidValue('required');
            }
            return $value;
        } catch (InvalidValue $error) {
            throw new InvalidValue($error->key, $error->values, $name);
        }
    }

    private static function text(string $field, string $text): ?string
    {
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', mb_scrub($text));
        $text = isset(self::LONG[$field])
            ? mb_substr(strtr($text, ["\r\n" => "\n", "\r" => "\n"]), 0, self::LONG[$field])
            : mb_substr((string) preg_replace('/\s+/u', ' ', $text), 0, 500);
        return trim($text) === '' ? null : trim($text);
    }
}
