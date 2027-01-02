<?php
/** Tests of the changes that the owner makes on the pages. panel.php loads this file while its session is open. */
declare(strict_types=1);

use MusicLibrary\I18n\Languages;
use MusicLibrary\Panel\Access;
use MusicLibrary\Render\Layout;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\OwnStore;

/** Visits a page of the website with the session of the owner. */
function owner(string $path, array $query = [], array $cookies = []): Response
{
    global $session;
    return visit($path, $cookies + [Access::COOKIE => $session], query: $query);
}

/** Sends one of the forms of a page, and gives the address where it goes. */
function change(string $page, array $form): string
{
    $response = panel('edit/', $form + ['action' => 'blocks', 'page' => $page, 'token' => token()]);
    return $response->headers['Location'] ?? (string) $response->status;
}

/** Gives a kind of page the blocks that it has at first. */
function restart(string $type): void
{
    global $settings;
    foreach (["blocks.$type", ...($type === 'home' ? ['home_layout', 'nowplaying.pages'] : [])] as $name) {
        $settings->edit($name, null);
    }
}

/** Names of the blocks of a kind of page: rows, columns and blocks. */
function blocks(string $type): array
{
    global $settings;
    return array_map(
        static fn (array $row): array => array_map(static fn (array $c): array => array_column($c, 'block'), $row['columns']),
        (new Layout($settings->all()))->arrangement($type)
    );
}

/** @return list<string> the columns that the rows of a kind of page have */
function sizes(string $type): array
{
    global $settings;
    return array_column((new Layout($settings->all()))->arrangement($type), 'size');
}

$artist = 'artist/the-lanterns/';
$own = new OwnStore($library);

// The tools are only for the owner
$tools = static fn (Response $r): array => [str_contains($r->body, 'class="own"'), str_contains($r->body, 'admin/')];
same('a visitor has no tools', [false, false], $tools(visit($artist)));
same('nor with ?edit', [false, false], $tools(visit($artist, query: ['edit' => ''])));
same('nor with a false session', [false, false], $tools(visit($artist, [Access::COOKIE => str_repeat('0', 64)], query: ['edit' => ''])));
same('the owner has them', [true, true], $tools(owner($artist)));
same('they are never kept', ['no-store', 'DENY'], array_map(
    static fn (string $name): string => owner($artist)->headers[$name],
    ['Cache-Control', 'X-Frame-Options']
));
same('a visitor has no tools after the owner', [false, false], $tools(visit($artist)));
same('the blocks are the same', substr_count(visit($artist)->body, '<section'), substr_count(owner($artist)->body, '<section'));
same('the owner can put a list in another order', true, str_contains(owner('songs/', ['sort' => 'plays-asc'])->body, 'aria-sort="ascending"'));
same('and combine', [true, '/music/combine/?genre=jazz'], [
    str_contains(owner('combine/', ['genre' => 'bossa-nova'])->body, 'content="noindex'),
    owner('combine/', ['genre' => 'jazz', 'decade' => ''])->headers['Location'] ?? null,
]);
$settings->edit('paging.list_rows', 5);
same('later pages of a list go to the first one', '/music/songs/?edit', owner('songs/page/2/', ['edit' => ''])->headers['Location'] ?? null);
$settings->edit('paging.list_rows', null);
same('without token', 403, panel('edit/', ['action' => 'blocks', 'page' => $artist, 'do' => 'remove:songs'])->status);
same('without session', 200, visit('admin/edit/', form: ['action' => 'blocks', 'page' => $artist, 'do' => 'remove:songs'], headers: ['origin' => 'https://example.com'])->status);
same('nothing was changed', null, $settings->get('blocks.artist'));

// Before 0.11.0 the cookie had another name
$earlier = panel('', cookies: ['panel' => $session, Access::COOKIE => '']);
same('an earlier session goes on', [200, $session], [$earlier->status, $earlier->cookies[Access::COOKIE]['value'] ?? null]);

// Every kind of page, in every language
$wrong = [];
$paths = ['', 'artists/', 'albums/', 'songs/', 'genres/', 'grouping/', 'date/', 'explore/', 'combine/', 'personal/', 'charts/', 'stats/', 'loved/', 'recent/',
    'radio/', 'playlist/', 'credits/', $artist, 'playlist/moods/', 'history/2025/', 'discover/', 'discover/half-heard/'];
foreach (['albums', 'songs', 'stations'] as $table) {
    $paths[] = $library->value("SELECT path FROM $table WHERE path IS NOT NULL");
}
$paths[] = $library->value("SELECT path FROM playlists WHERE kind <> 'folder'");
array_push($paths, ...array_column($library->rows('SELECT MIN(path) AS path FROM terms GROUP BY kind'), 'path'), ...['date/1990s/', 'date/1980s/1985/']);
foreach (array_keys(Languages::ALL) as $language) {
    foreach ($paths as $path) {
        $response = owner($path, ['edit' => ''], ['lang' => $language]);
        $text = preg_replace('/(href|src|value|name|data-id|data-column|for|id)="[^"]*"/', '', $response->body);
        if ($response->status !== 200 || !str_contains($response->body, 'data-column="0:0"') || preg_match('/[>"\s](panel|modules)\.[a-z_.]+/', $text, $match)) {
            $wrong[] = "$language $path: $response->status " . ($match[0] ?? '');
        }
    }
}
same('pages being changed', [], $wrong);

// Blocks
same('a block goes up', '/music/artist/the-lanterns/?edit#edit-last_songs', change($artist, ['do' => 'up:last_songs']));
same('it is before the other one', ['header', 'last_songs', 'top_songs'], array_slice(blocks('artist')[0][1], 0, 3));
$comments = owner($artist, ['edit' => ''])->body;
same('the comments are at the end and are not a block', [1, false], [substr_count($comments, 'id="comments"'), str_contains($comments, 'edit-comments')]);
change($artist, ['do' => 'cross:albums']);
same('a block crosses', ['photo', 'last_played', 'listen', 'about', 'albums'], blocks('artist')[0][0]);
change($artist, ['do' => 'remove:songs']);
same('a block is removed, and its row', [false, 2], [str_contains(visit($artist)->body, 'id="songs-h"'), count(blocks('artist'))]);
change($artist, ['do' => 'place:songs:0:0:0']);
same('and it is added', 'songs', blocks('artist')[0][0][0]);
change($artist, ['do' => 'add:decades:0:1']);
same('a block of the home page, at the end of a column', 'decades', array_slice(blocks('artist')[0][1], -1)[0]);
change($artist, ['do' => 'add:radios:9:9']);
same('not in a column that does not exist', false, (new Layout($settings->all()))->has('artist', 'radios'));
$columns = static function (string $path, string $block): array {
    preg_match('~<table>.*?</thead>~s', substr($html = visit($path)->body, (int) strpos($html, "id=\"$block\"")), $head);
    preg_match_all('~<th[^>]*>(?:<button[^>]*>)?([^<>]+?)(?: <span.*?</span>)?(?:</button>)?</th>~s', $head[0] ?? '', $match);
    return $match[1];
};
$all = $columns('songs/', 'songs-h');
same('every column', 6, count($all));
change('songs/', ['do' => 'save', 'columns' => ['songs' => ['', 'artist', 'time', 'x']]]);
same('the chosen columns', array_values(array_intersect_key($all, [0, 1, 4 => 4])), $columns('songs/', 'songs-h'));
same('they are checked', [2, 3], [
    preg_match_all('~name="columns\[songs\]\[\]" value="\w+" checked~', $html = owner('songs/', ['edit' => ''])->body),
    preg_match_all('~name="columns\[songs\]\[\]" value="\w+">~', $html),
]);
change('songs/', ['do' => 'down:header']);
same('they stay when the blocks move', 3, count($columns('songs/', 'songs-h')));
change('songs/', ['do' => 'save', 'columns' => ['songs' => ['', 'artist', 'album', 'year', 'time', 'plays']]]);
same('all of them again', $all, $columns('songs/', 'songs-h'));
restart('songs');
foreach (['artists/' => ['artists', 'artists'], 'loved/' => ['loved', 'songs'], 'albums/' => ['albums', 'albums'], $artist => ['artist', 'songs']] as $path => [$type, $block]) {
    change($path, ['do' => 'save', 'columns' => [$block => ['']]] + (in_array($block, ['albums', 'artists'], true) ? ['view' => [$block => 'list']] : []));
    preg_match_all('~<th scope="col"~', visit($path)->body, $match);
    same("a table with only its first column: $path", 1, count($match[0]));
    restart($type);
}
change($artist, ['do' => 'save', 'limit' => ['top_songs' => '3']]);
same('limit', 3, array_column($settings->get('blocks.artist')['rows'][0]['columns'][1], 'limit', 'block')['top_songs']);
same('wrong limit', '422', change($artist, ['do' => 'save', 'limit' => ['top_songs' => '0']]));
same('unknown block', '/music/artist/the-lanterns/?edit#edit-lyrics', change($artist, ['do' => 'add:lyrics']));
same('it is not added', false, (new Layout($settings->all()))->has('artist', 'lyrics'));
same('unknown page', '422', change('nothing/', ['do' => 'up:songs']));

// What can be added, by what it is about
$offered = static function (string $path): array {
    preg_match('~<details class="edit-add.*?</details>~s', owner($path, ['edit' => ''])->body, $menu);
    preg_match_all('~value="add:([a-z_-]+):~', $menu[0] ?? '', $match);
    return $match[1];
};
foreach (['home', 'own'] as $type) {
    same("$type can have every block", Layout::catalogue($type), Layout::fitting($type));
}
foreach (array_keys(array_diff_key(Layout::DEFAULTS, ['own' => 0])) as $type) {
    same("$type has its own blocks and some of the others", [[], true], [
        array_diff(Layout::own($type), Layout::fitting($type)), count(Layout::fitting($type)) < count(Layout::catalogue($type)),
    ]);
}
same('the radios only offer what is about them', ['nowplaying', 'map', 'stations'], array_values(array_intersect(['nowplaying', 'map', 'stations', 'top_songs', 'loved', 'votes'], Layout::fitting('radios'))));
same('the statistics do not offer the last plays', [], array_values(array_intersect(['last_songs', 'last_artists', 'last_genres', 'recent_played'], $offered('stats/'))));
same('a block that is no longer offered stays', true, (new Layout(['blocks.radios' => ['rows' => [['size' => 'full', 'columns' => [[['block' => 'top_songs']]]]]]]))->has('radios', 'top_songs'));
same('the themes have a title', true, str_contains(owner('', ['edit' => ''])->body, '<p class="label">The library in numbers</p>'));
$empty = ['nowplaying', 'mix'];
foreach (['' => 'home', 'personal/' => 'personal', 'loved/' => 'loved', 'recent/' => 'recent', 'stats/' => 'stats', $artist => 'artist', 'album/the-lanterns/harbour-lights/' => 'album'] as $path => $type) {
    $all = Layout::catalogue($type);
    same("what fits $type is offered or on the page", [], array_values(array_diff(
        Layout::fitting($type),
        [...$offered($path), ...(new Layout($settings->all()))->names($type)]
    )));
    same("nothing else is offered on $type", [], array_values(array_diff($offered($path), ['text'], Layout::fitting($type))));
    foreach ([0, 1] as $n) {
        $items = array_map(static fn (string $block): array => ['block' => $block] + (isset(Layout::views($block)[$n]) ? ['view' => Layout::views($block)[$n]] : []), $all);
        $settings->edit("blocks.$type", ['rows' => [['size' => 'full', 'columns' => [$items]]]]);
        $page = owner($path, ['edit' => '']);
        preg_match_all('~ id="([^"]+)"~', $page->body, $ids);
        same("all of them on $type, view $n", [200, count($all), [], 0], [
            $page->status, substr_count($page->body, 'class="edit"'), array_keys(array_filter(array_count_values($ids[1]), static fn (int $n): bool => $n > 1)),
            preg_match('~[>"](?:panel|modules|blocks|sort|table)\.[a-z_.]+[<"]~', $page->body),
        ]);
    }
    restart($type);
}
$shown = static function (string $view) use ($settings): array {
    change('', ['do' => 'save', 'view' => ['top_albums' => $view]]);
    preg_match('~id="top-albums".*?</section>~s', visit('')->body, $card);
    return [(new Layout($settings->all()))->block('home', 'top_albums')['view'], str_contains($card[0] ?? '', 'class="grid"')];
};
same('a list of albums becomes a grid, and a list again', [['grid', true], ['list', false], ['list', false]], [$shown('grid'), $shown('list'), $shown('x')]);
restart('home');

$option = static fn (string $type, string $block, string $name): mixed => (new Layout($settings->all()))->block($type, $block)[$name] ?? null;
$titles = static function (string $path, string $list = 'songs-h'): array {
    preg_match('~id="' . $list . '".*?</section>~s', visit($path)->body, $card);
    preg_match_all('~<tr>.*?<a [^>]*>([^<]+)</a>~s', $card[0] ?? '', $match);
    return $match[1];
};
$usual = $titles($artist);
change($artist, ['do' => 'save', 'order' => ['songs' => 'title-desc', 'albums' => 'x', 'top_songs' => 'plays-asc']]);
same('order of the songs', ['title-desc', array_reverse($usual)], [$option('artist', 'songs', 'order'), $titles($artist)]);
same('only a list has an order, and one that exists', ['year-asc', null], [$option('artist', 'albums', 'order'), $option('artist', 'top_songs', 'order')]);
same('the editor says it', true, str_contains(owner($artist, ['edit' => ''])->body, '<option value="title-desc" selected>'));
change('loved/', ['do' => 'save', 'order' => ['songs' => 'artist-asc']]);
same('order of the favourites', 'artist-asc', $option('loved', 'songs', 'order'));
change('loved/', ['do' => 'save', 'order' => ['songs' => '']]);
same('the usual one again', null, $option('loved', 'songs', 'order'));
restart('loved');
same('as many songs as the owner wants', ['/music/artist/the-lanterns/?edit', '422'], [
    change($artist, ['do' => 'save', 'limit' => ['songs' => '1000']]), change($artist, ['do' => 'save', 'limit' => ['songs' => '1001']]),
]);
change($artist, ['do' => 'save', 'limit' => ['songs' => (string) (new Layout($settings->all()))->usual('artist', 'songs')['limit']]]);
same('what is usual is not saved', ['block' => 'songs', 'order' => 'title-desc'], $settings->get('blocks.artist')['rows'][2]['columns'][0][0]);
restart('artist');
change('', ['do' => 'save', 'periods' => ['top_songs' => '0']]);
same('top songs without the tabs of the periods', [false, 0], [$option('home', 'top_songs', 'periods'), substr_count(visit('')->body, 'role="tab')]);
restart('home');

// The same blocks on every kind of page
$common = ['albums', 'songs', 'top_songs', 'top_albums', 'last_songs', 'last_albums', 'chart_week', 'chart_month', 'chart_year', 'chart_all'];
$options = $lacks = [];
foreach (array_keys(Layout::DEFAULTS) as $type) {
    foreach (array_diff($common, Layout::catalogue($type)) as $block) {
        $lacks[] = "$type.$block";
    }
    foreach (['albums', 'songs'] as $block) {
        $options[$block][] = array_values(array_diff(Layout::columns($type, $block), ['source']));
        $options["$block order"][] = array_values(array_diff(array_keys(Layout::sorts($type, $block)), ['source', 'position']));
    }
}
same('the lists are on every kind of page, but for the albums of an album', ['album.albums'], $lacks);
same('with the same options', [1, 1, 1, 1], array_values(array_map(static fn (array $o): int => count(array_unique($o, SORT_REGULAR)), $options)));
$some = $library->value("SELECT 'date/' || (year / 10 * 10) || 's/' FROM albums WHERE year > 0 GROUP BY year / 10 ORDER BY COUNT(*) DESC LIMIT 1");
same('albums of a decade', true, str_contains($body = visit($some)->body, 'id="albums-h"') && str_contains($body, 'id="songs-h"'));
change($some, ['do' => 'save', 'limit' => ['albums' => '1', 'songs' => '1']]);
$first = $titles($some);
preg_match('~id="albums-list".*?</form>~s', visit($some)->body, $form);
same('each list has its pages', true, str_contains($form[0] ?? '', '?albums=2#albums-list'));
$second = visit($some, query: ['albums' => '2']);
same('the pages of one do not move the other', [200, $first, true], [
    $second->status, (static function () use ($second): array {
        preg_match('~id="songs-h".*?</section>~s', $second->body, $card);
        preg_match_all('~<tr>.*?<a [^>]*>([^<]+)</a>~s', $card[0] ?? '', $match);
        return $match[1];
    })(), str_contains($second->body, 'content="noindex'),
]);
same('a page of a list that does not exist is no error', 200, visit($some, query: ['albums' => '999'])->status);
restart('decade');

// Each period of the charts is a block
same('four blocks', ['chart_week', 'chart_month', 'chart_year', 'chart_all'], array_slice(array_merge(...array_merge(...blocks('charts'))), 1, 4));
change('charts/', ['do' => 'remove:chart_week']);
change('charts/', ['do' => 'save', 'columns' => ['chart_all' => ['', 'songs']], 'limit' => ['chart_all' => '2']]);
preg_match('~id="all".*?(?=<section class="card"|$)~s', $body = visit('charts/')->body, $card);
same('with its own lists', [false, 1], [str_contains($body, 'id="h-week"'), substr_count($card[0] ?? '', '<h3')]);
restart('charts');

// Blocks and orders until 0.38.0
$settings->edit('blocks.charts', ['rows' => [['size' => 'full', 'columns' => [[['block' => 'header']]]], ['size' => 'half', 'columns' => [[['block' => 'periods', 'limit' => 7]], [['block' => 'radios']]]]]]);
same('the earlier block is the four of now', [[['header']], [['chart_week', 'chart_month', 'chart_year', 'chart_all'], ['radios']]], blocks('charts'));
same('with its items', 7, $option('charts', 'chart_year', 'limit'));
restart('charts');
$settings->edit('blocks.albums', ['rows' => [['size' => 'full', 'columns' => [[['block' => 'header'], ['block' => 'gallery', 'without' => ['year']]]]]]]);
same('the gallery is the albums', [[[['header', 'albums']]], ['year']], [blocks('albums'), $option('albums', 'albums', 'without')]);
restart('albums');
$settings->edit('layouts.artist.song_order', 'plays');
same('the earlier order of the songs', 'plays-desc', $option('artist', 'songs', 'order'));
$settings->edit('layouts.artist.song_order', null);
restart('artist');
same('original blocks', [null, [Layout::DEFAULTS['artist'][0], ['header', 'top_songs', 'last_songs', 'albums']], ['left', 'full', 'full']], [
    $settings->get('blocks.artist'), blocks('artist')[0], sizes('artist'),
]);
change('', ['do' => 'remove:header']);
same('a page without its header has a heading', 1, substr_count(visit('')->body, '<h1'));
restart('home');

same('the options are in their block', [1, 0], [
    preg_match('~id="edit-nowplaying".*?idle_minutes~s', owner('', ['edit' => ''])->body), substr_count(owner($artist, ['edit' => ''])->body, 'idle_minutes'),
]);

// Blocks of the settings before 0.11.0
$settings->edit('home_layout', [['block' => 'radios', 'enabled' => true, 'limit' => 3], ['block' => 'decades', 'enabled' => false]]);
$settings->edit('nowplaying.pages', ['song']);
same('earlier home page', [[['radios']]], blocks('home'));
same('earlier song page', ['cover', 'nowplaying'], array_slice(blocks('song')[0][0], 0, 2));
restart('home');
same('its original blocks', [], array_diff(Layout::HOME, array_merge(...array_merge(...blocks('home')))));
$settings->edit('nowplaying.pages', null);

// Rows
$settings->edit('blocks.songs', ['left' => [['block' => 'table']], 'right' => [['block' => 'header'], ['block' => 'top_songs', 'limit' => 5], ['block' => 'last_songs']]]);
same('blocks of 0.11.0', [['left'], [[['songs'], ['header', 'top_songs', 'last_songs']]]], [sizes('songs'), blocks('songs')]);
same('those of the same width are together', 1, substr_count(visit('songs/')->body, '<div class="parts">'));
change('songs/', ['do' => 'place:songs:new:1:0']);
same('a block with a row of its own', [['left', 'full'], [['songs']]], [sizes('songs'), blocks('songs')[1]]);
change('songs/', ['do' => 'row-size:0:full']);
same('a row of one column', [['header', 'top_songs', 'last_songs']], blocks('songs')[0]);
change('songs/', ['do' => 'half:top_songs']);
same('a block with the whole width', 1, substr_count(visit('songs/')->body, '<div class="parts">'));
change('songs/', ['do' => 'half:last_songs']);
same('both', 0, substr_count(visit('songs/')->body, '<div class="parts">'));
same('limits stay', 5, $settings->get('blocks.songs')['rows'][0]['columns'][0][1]['limit']);
change('songs/', ['do' => 'row-size:0:half']);
same('its blocks are dealt out', [['header', 'last_songs'], ['top_songs']], blocks('songs')[0]);
change('songs/', ['do' => 'row-fit:0:header|top_songs,last_songs']);
same('in another way', [['header'], ['top_songs', 'last_songs']], blocks('songs')[0]);
change('songs/', ['do' => 'row-fit:0:header|top_songs']);
change('songs/', ['do' => 'row-fit:0:header|top_songs,top_songs']);
same('no block is lost', [['header'], ['top_songs', 'last_songs']], blocks('songs')[0]);
change('songs/', ['do' => 'row-size:0:third']);
same('three columns', [['header'], ['top_songs', 'last_songs'], []], blocks('songs')[0]);
same('an empty column takes no room', 1, substr_count(visit('songs/')->body, '<div class="row half">'));
change('songs/', ['do' => 'down:last_songs']);
same('a block goes to the next row', [[['header'], ['top_songs'], []], [['last_songs', 'songs']]], blocks('songs'));
change('songs/', ['do' => 'row-place:1:0']);
same('a row goes up', ['full', 'third'], sizes('songs'));
change('songs/', ['do' => 'row-place:0:2']);
same('and down', ['third', 'full'], sizes('songs'));
change('songs/', ['do' => 'row:1']);
same('a new row stays', [[]], blocks('songs')[1]);
same('and visitors do not see it', false, str_contains(visit('songs/')->body, '<div></div>'));
change('songs/', ['do' => 'row-remove:0']);
same('a row is removed with its blocks', [[[]], [['last_songs', 'songs']]], blocks('songs'));
foreach (['row-size:9:half', 'row-size:0:x', 'row-remove:9', 'row-place:9:0', 'place:songs:9:9:9', 'row-fit:9:a', 'half:lyrics', 'cross:lyrics'] as $do) {
    change('songs/', ['do' => $do]);
}
same('what does not exist changes nothing', [[[]], [['last_songs', 'songs']]], blocks('songs'));
restart('songs');

// Blocks about what the page is about
$body = static fn (string $path): string => visit($path)->body;
$playlist = $library->rows('SELECT p.id, p.path, p.name FROM playlists p JOIN playlist_items i ON i.playlist_id = p.id
    WHERE i.song_id IS NOT NULL GROUP BY p.id ORDER BY COUNT(*) LIMIT 1')[0];
change($playlist['path'], ['do' => 'add:top_genres']);
$scope = MusicLibrary\Storage\Scope::playlist($playlist['id']);
$inside = array_column($library->rows("SELECT DISTINCT t.path FROM songs s JOIN song_terms l ON l.song_id = s.id JOIN terms t ON t.id = l.term_id
    WHERE t.kind = 'genre' AND s.plays > 0 AND $scope->condition", $scope->values), 'path');
preg_match('~<section[^>]*aria-labelledby="top-genres".*?</section>~s', $body($playlist['path']), $card);
preg_match_all('~<button type="submit" name="genre" value="([^"]+)"~', $card[0] ?? '', $links);
$inside = array_map(basename(...), $inside);
sort($inside);
sort($links[1]);
same('genres of a playlist', [true, $inside, true], [$inside !== [], $links[1], str_contains($card[0], htmlspecialchars(": {$playlist['name']}"))]);
restart('playlist');
foreach (['artist' => $artist, 'album' => 'album/x', 'genre' => 'genre/jazz/', 'decade' => 'date/1990s/'] as $type => $path) {
    $path = $type === 'album' ? $library->value("SELECT path FROM albums WHERE title = 'Harbour Lights'") : $path;
    foreach (array_diff(Layout::catalogue($type), Layout::own($type)) as $block) {
        change($path, ['do' => "add:$block"]);
    }
    same("every general block on a page of kind $type", 200, visit($path)->status);
    restart($type);
}
$last = $library->rows("SELECT s.title FROM plays p JOIN heard h ON h.id = p.heard_id JOIN songs s ON s.id = h.song_id
    JOIN artist_songs a ON a.song_id = s.id JOIN artists b ON b.id = a.artist_id WHERE p.duplicate = 0 AND b.path = ? ORDER BY p.played_at DESC LIMIT 1", [$artist]);
preg_match('~aria-labelledby="last-played".*?</section>~s', $body($artist), $card);
same('last song of an artist', true, $last !== [] && str_contains($card[0] ?? '', htmlspecialchars($last[0]['title'])));

// Texts
preg_match('/#edit-text-(\d+)$|$/', change($artist, ['do' => 'add:text']), $match);
$id = (int) $library->value('SELECT MAX(id) FROM texts');
$write = static fn (string $language, array $values): array => json_decode(panel(
    'edit/',
    $values + ['action' => 'text', 'page' => $artist, 'id' => (string) $id, 'token' => token()],
    PANEL_JSON,
    ['lang' => $language]
)->body, true);
$sees = static fn (string $path, string $language = 'en'): bool => str_contains(visit($path, ['lang' => $language])->body, 'My favourite band');
same('an empty text is not shown', false, str_contains(visit($artist)->body, 'prose'));
same('a text is written', true, $write('en', ['title' => 'My favourite band'])['ok']);
$write('en', ['html' => '<h2>Why</h2><p onclick="x">Because<script>x</script></p>']);
same('one field does not delete the other', ['title' => 'My favourite band', 'html' => '<h2>Why</h2><p>Because</p>'], $own->texts('artist:the lanterns')[0]['versions']['en'] ?? null);
same('it is shown at once', true, $sees($artist));
same('only in its language', false, $sees($artist, 'es'));
same('only on its page', [false, false], [$sees('artist/bruno-calcada/'), $sees('')]);
same('a text of another page', false, json_decode(panel('edit/', ['action' => 'text', 'page' => 'artists/', 'id' => (string) $id, 'title' => 'x', 'token' => token()], PANEL_JSON)->body, true)['ok']);
$write('es', ['title' => 'Mi grupo']);
$where = static fn (): array => array_slice(array_values($own->texts('artist:the lanterns')[0]), 1, 2);
same('it goes at the end of its column', ['after', 'about'], $where());
change($artist, ['do' => "place:text-$id:0:0:1"]);
same('a text is placed', ['after', 'photo'], $where());
change($artist, ['do' => "place:text-$id:0:0:0"]);
same('first in a column', ['column-0', 'photo'], $where());
change($artist, ['do' => "place:text-$id:new:2:0"]);
same('in a row of its own', ['row', 'appears_on'], $where());
same('it is after that block', true, strpos($body($artist), 'My favourite band') > strpos($body($artist), 'class="row left'));
change($artist, ['do' => "place:text-$id:new:0:0"]);
same('at the top of the page', ['row', ''], $where());
change($artist, ['do' => "row-place:0:2"]);
same('with its row', ['row', 'albums'], $where());
same('texts do not change the blocks', null, $settings->get('blocks.artist'));
change($artist, ['do' => "remove:text-$id"]);
same('a text is removed', false, $sees($artist));
same('it can be restored', true, str_contains(owner($artist, ['edit' => ''])->body, "value=\"restore:$id:0:0\""));
change($artist, ['do' => "restore:$id"]);
same('it is back', true, $sees($artist));
change($artist, ['do' => 'add:text']);
change($artist, ['do' => 'remove:text-' . $library->value('SELECT MAX(id) FROM texts')]);
same('an empty text is forgotten', 1, $library->value('SELECT COUNT(*) FROM texts'));
$library->run("INSERT INTO urls (path, key, state, target) VALUES ('artist/new/', 'artist:new', 'current', NULL)");
$library->run("UPDATE urls SET state = 'merged', target = 'artist:new' WHERE key = 'artist:the lanterns'");
same('a text follows its page', 1, count($own->texts('artist:new')));
$library->run("UPDATE urls SET state = 'current', target = NULL WHERE key = 'artist:the lanterns'");
$library->run("DELETE FROM urls WHERE key = 'artist:new'");

// Images
$image = static function (int $width, int $height): array {
    global $folder;
    $picture = imagecreatetruecolor($width, $height);
    imagefill($picture, 0, 0, random_int(0, 0xFFFFFF));
    $file = "$folder/upload-" . bin2hex(random_bytes(4));
    imagepng($picture, $file);
    return ['image' => ['tmp_name' => $file, 'error' => UPLOAD_ERR_OK]];
};
$send = static function (string $page, string $action, array $files = []): int {
    return panel('edit/', ['action' => $action, 'page' => $page, 'token' => token()], files: $files)->status;
};
$count = static fn (): int => count(glob("$folder/images/own/*"));
$seen = static function (string $page): ?string {
    preg_match('~src="/music/(own/\w+)(?:\.140)?\.webp"~', visit($page)->body, $match);
    return $match[1] ?? null;
};
$album = $library->rows("SELECT id, path FROM albums WHERE title = 'Harbour Lights'")[0];
$library->run("UPDATE albums SET cover_hash = 'x' WHERE id = ?", [$album['id']]);
$had = $count();
@mkdir("$folder/images/{$album['path']}", recursive: true);
file_put_contents("$folder/images/{$album['path']}cover.jpg", 'old');
same('not an image', 422, $send($album['path'], 'image', ['image' => ['tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK]]));
same('a cover is replaced', 303, $send($album['path'], 'image', $image(900, 500)));
$name = $seen($album['path']);
same('it is on the page', true, $name !== null);
same('in three sizes', [[600, 600], [300, 300], [900, 500]], array_map(
    static fn (string $end): array => array_slice(getimagesize("$folder/images/$name$end.jpg"), 0, 2),
    ['', '-300', '-full']
));
same('the old one is deleted', false, is_file("$folder/images/{$album['path']}cover.jpg"));
same('the agent does not send it again', 'x', $library->value('SELECT cover_hash FROM albums WHERE id = ?', [$album['id']]));
$song = $library->value('SELECT path FROM songs WHERE album_id = ? AND path IS NOT NULL', [$album['id']]);
same('its songs have it', $name, $seen($song));
same('lists have it', true, str_contains(visit('albums/')->body, "$name-300.webp"));
same('it is replaced from a song', 303, $send($song, 'image', $image(500, 500)));
same('only the last one is kept', [3, false], [$count() - $had, $seen($album['path']) === $name]);
same('it is still there after an import', $seen($song), (static function () use ($library, $root, $seen, $song): ?string {
    (new MusicLibrary\Sync\Importer($library))->import("$root/sample");
    return $seen($song);
})());
same('the original one', 303, $send($album['path'], 'image-remove'));
same('nothing is left', [$had, null, null], [$count(), $seen($album['path']), $library->value('SELECT cover_hash FROM albums WHERE id = ?', [$album['id']])]);
same('photo of an artist', 303, $send($artist, 'image', $image(400, 700)));
same('it is on its page', true, $seen($artist) !== null);
$send($artist, 'image-remove');
$station = $library->value('SELECT path FROM stations WHERE path IS NOT NULL');
$playlist = $library->value("SELECT path FROM playlists WHERE kind <> 'folder' AND path IS NOT NULL");
foreach ([$station, $playlist] as $page) {
    $send($page, 'image', $image(300, 300));
    same("image of $page", true, $seen($page) !== null);
    $send($page, 'image-remove');
    same("without image: $page", [null, $had], [$seen($page), $count()]);
}
same('a page without image', 422, $send('artists/', 'image', $image(10, 10)));

// Backgrounds
$back = static fn (string $place, array $form, array $files = []): Response => panel(
    'edit/',
    ['action' => 'background', 'page' => 'genre/jazz/', 'place' => $place, 'view' => '1', 'token' => token()] + $form,
    files: $files
);
same('a background needs an image', 422, $back('page', ['do' => 'save'])->status);
same('it is saved', '/music/genre/jazz/', $back('page', ['do' => 'save', 'author' => 'Ada <Lens>', 'license' => 'CC BY 4.0', 'source' => 'https://example.com/photo'], $image(2400, 1200))->headers['Location'] ?? null);
preg_match('~<body class="backed" style="--back:url\(/music/(own/[\w-]+\.webp)\);--back-small:url\(/music/(own/[\w-]+\.webp)\)">~', $body('genre/jazz/'), $match);
same('in two sizes', [2000, 900], array_map(static fn (string $f): int => getimagesizefromstring((string) file_get_contents((string) visit($f)->file))[0], array_slice($match, 1)));
same('it is served', 200, visit($match[1])->status);
same('only on its page', false, str_contains($body('genres/'), 'backed'));
$credits = $body('credits/');
same('its credits', [true, true, true], [
    str_contains($credits, 'Ada &lt;Lens&gt;'), str_contains($credits, 'href="https://example.com/photo"'), str_contains($credits, 'href="/music/genre/jazz/"'),
]);
same('wrong source', 422, $back('page', ['do' => 'save', 'source' => 'javascript:alert(1)'])->status);
$back('page', ['do' => 'save', 'author' => 'Grace']);
same('other credits for the same image', [true, true], [str_contains($body('credits/'), 'Grace'), str_contains($body('genre/jazz/'), $match[1])]);
$back('header', ['do' => 'save'], $image(1200, 500));
same('image of the header', 1, substr_count($body('genre/jazz/'), 'card highlight head photo" style="--photo:url('));
same('files', 4, $count() - $had);
$back('header', ['do' => 'remove']);
$back('page', ['do' => 'remove']);
same('nothing is left of them', [$had, false], [$count(), str_contains($body('genre/jazz/'), '/own/')]);

// Pages of the owner
$body = panel('pages/', ['action' => 'create', 'title' => 'About me', 'token' => token()]);
same('a page is created', '/music/about-me/?edit', $body->headers['Location']);
same('it is a draft', [404, 200], [visit('about-me/')->status, owner('about-me/')->status]);
$page = static fn (string $path, string $action, array $form = [], string $language = 'en'): Response => panel(
    'edit/',
    ['action' => $action, 'page' => $path, 'token' => token()] + $form,
    cookies: ['lang' => $language]
);
$page('about-me/', 'page', ['html' => "I like <b>lighthouses</b>.\n\nAll of them."]);
$page('about-me/', 'page', ['title' => 'Sobre mí', 'html' => '<p>Me gustan los faros.</p>'], 'es');
$finds = static fn (string $q): bool => str_contains(visit('search/', query: ['q' => $q])->body, '/music/about/"');
same('nor in the search', false, str_contains(visit('search/', query: ['q' => 'lighthouses'])->body, 'about-me/'));
same('address in use', 422, $page('about-me/', 'page-options', ['path' => 'artists', 'published' => '1'])->status);
same('address of the library', 422, $page('about-me/', 'page-options', ['path' => 'Artist', 'published' => '1'])->status);
same('reserved address', 422, $page('about-me/', 'page-options', ['path' => 'admin', 'published' => '1'])->status);
same('it is published', '/music/about/?edit', $page('about-me/', 'page-options', ['path' => 'About', 'published' => '1'])->headers['Location']);
same('visitors see it', true, str_contains(visit('about/')->body, '<p>I like <strong>lighthouses</strong>.</p><p>All of them.</p>'));
same('in their language', true, str_contains(visit('about/', ['lang' => 'es'])->body, '<h1 id="page-h">Sobre mí</h1>'));
same('or in the default one', true, str_contains(visit('about/', ['lang' => 'fr'])->body, 'lang="en">About me'));
same('the earlier address', [301, '/music/about/'], [visit('about-me/')->status, visit('about-me/')->headers['Location']]);
same('it is in the site map', true, str_contains((string) gzdecode(visit('sitemap.xml', headers: ['accept-encoding' => 'gzip'])->body), '/music/about/<'));
same('it is in the search', [true, false], [$finds('lighthouses'), $finds('faros')]);
same('another page with the same title', '/music/about-2/?edit', panel('pages/', ['action' => 'create', 'title' => 'About', 'token' => token()])->headers['Location']);
$page('about-2/', 'page-delete');
foreach (array_keys(Languages::ALL) as $language) {
    same("texts of the tools: $language", 0, preg_match(
        '/[>"\s]panel\.[a-z_.]+/',
        preg_replace('/(href|src|value|name|for|id)="[^"]*"/', '', owner('about/', ['edit' => ''], ['lang' => $language])->body)
            . panel('pages/', cookies: ['lang' => $language])->body
    ));
}

// Footer
$foot = static function (string $language = 'en'): string {
    preg_match('~<footer.*</footer>~s', visit('songs/', ['lang' => $language])->body, $match);
    return $match[0];
};
$links = static function (string $html): array {
    preg_match_all('~<a href="/?(?:music/)?([^"]*)"~', $html, $match);
    return $match[1];
};
$before = $foot();
$footer = static fn (string $action, array $form = [], string $language = 'en'): int => panel(
    'menus/',
    $form + ['action' => $action, 'menu' => 'footer', 'token' => token()],
    cookies: ['lang' => $language]
)->status;
same('nothing to save', 303, $footer('links', ['do' => 'save']));
same('the footer is the same', $before, $foot());
$footer('links', ['do' => 'down:0.0']);
same('a link goes down', ['albums/', 'artists/'], array_slice($links($foot()), 0, 2));
same('the credits are only there when the owner links them', false, in_array('credits/', $links($foot()), true));
$footer('links', ['do' => 'drop:2']);
$footer('column-add', ['title' => 'Me']);
$id = $library->value("SELECT id FROM own_pages WHERE path = 'about/'");
$footer('link-add', ['to' => "own:$id", 'list' => '2']);
$footer('link-add', ['to' => 'other', 'address' => 'example.com/x', 'text' => 'My other website', 'list' => '2']);
same('an address that is not one', 422, $footer('link-add', ['to' => 'other', 'address' => 'javascript:alert(1)', 'list' => '2']));
$footer('links', ['do' => 'save', 'to' => [1 => [0 => 'credits/', 1 => 'x']]]);
same('a link goes to another page', ['credits/', 'combine/'], array_slice($links($foot()), 5, 2));
same('column with links', true, str_contains($foot(), '>Me</h2>'));
same('its links', ['about/', 'https://example.com/x'], array_slice(array_values(preg_grep('~\?hl=~', $links($foot()), PREG_GREP_INVERT)), -4, 2));
same('a page has its title in each language', true, str_contains($foot('es'), '>Sobre mí</a>'));
$footer('links', ['do' => 'save', 'title' => [2 => 'Yo'], 'text' => [2 => [1 => 'Mi otra web']]], 'es');
same('texts by language', [true, true], [str_contains($foot('es'), '>Mi otra web</a>'), str_contains($foot(), '>My other website</a>')]);
$footer('links', ['do' => 'place:2.1:line:0']);
same('a link is placed in the last line', 1, preg_match('~foot-line">\s*<ul><li><a href="https://example.com/x"~', $foot()));
$footer('settings', ['s' => ['site.footer_languages' => '0', 'site.footer_themes' => '0']]);
same('without choices', false, str_contains($foot(), 'class="prefs"'));
$footer('settings', ['s' => ['site.footer_languages' => '1', 'site.footer_themes' => '1']]);
$page('about/', 'page-delete');
same('a deleted page', [404, false], [visit('about/')->status, in_array('about/', $links($foot()), true)]);
panel('pages/', ['action' => 'restore', 'id' => (string) $id, 'token' => token()]);
same('it is restored', [200, true], [visit('about/')->status, in_array('about/', $links($foot()), true)]);
$text = $settings->get('site.footer');
same('the credits in the text of the footer', [303, true], [
    $footer('settings', ['s' => ['site.footer' => '<a href="/music/credits/" title="Credits">Photos</a>']]),
    str_contains($foot(), '<a href="/music/credits/" title="Credits">Photos</a>'),
]);
$settings->edit('site.footer', $text);
$settings->edit('site.footer_links', null);
(new MusicLibrary\Render\PageCache("$folder/cache"))->clear();
same('original footer', $before, $foot());
$head = static function (string $path = 'songs/', string $language = 'en'): string {
    preg_match('~<nav class="mainnav".*?</nav>\s*<search~s', visit($path, ['lang' => $language])->body, $match);
    return $match[0];
};
$before = $head();
same('sections of the header', ['artists/', 'albums/', 'songs/', 'genres/', 'radio/', 'explore/', 'explore/'], array_slice($links($head()), 0, 7));
$footer('links', ['menu' => 'header', 'do' => 'drop:0']);
$footer('link-add', ['menu' => 'header', 'to' => '', 'list' => 'line']);
$footer('link-add', ['menu' => 'header', 'to' => 'other', 'address' => 'https://example.com/', 'text' => 'Blog', 'list' => '0']);
same('without a menu and with the home page', [false, true], [in_array('combine/', $links($head()), true), in_array('', $links($head()), true)]);
same('another website in the header', true, str_contains($head(), '<a href="https://example.com/" rel="noopener" title="Blog">Blog</a>'));
same('only the page that is open is marked', 1, substr_count($head(), 'aria-current'));
same('the footer is another menu', true, in_array('combine/', $links($foot()), true));
$settings->edit('site.header_links', null);
(new MusicLibrary\Render\PageCache("$folder/cache"))->clear();
same('original header', $before, $head());

// Search engines and redirects
$seo = static fn (array $form): Response => panel('seo/', $form + ['token' => token()]);
$set = static fn (string $name, mixed $value): int => $seo(['action' => 'settings', 's' => [$name => $value]])->status;
$map = static fn (): string => visit('sitemap.xml')->body;
same('robots.txt is of the domain', 404, visit('robots.txt')->status);
$song = (string) $library->value('SELECT path FROM songs WHERE path IS NOT NULL ORDER BY id LIMIT 1');
$isLeftOut = static fn (string $path): bool => str_contains(visit($path)->body, '<meta name="robots" content="noindex');
same('a song in the search engines', [false, true], [$isLeftOut($song), str_contains($map(), "/music/$song<")]);
$set('site.unindexed', ['', 'song']);
same('songs left out', [true, false, false], [$isLeftOut($song), $isLeftOut('songs/'), str_contains($map(), "/music/$song<")]);
$set('site.unindexed', ['']);
$set('site.sitemap', '0');
same('without a site map', 404, visit('sitemap.xml')->status);
$set('site.sitemap', '1');
$set('site.search_engines', '0');
same('nothing for the search engines', [true, true, 404], [$isLeftOut(''), $isLeftOut($song), visit('sitemap.xml')->status]);
$set('site.search_engines', '1');
$set('site.large_images', '1');
same('large images', true, str_contains(visit($song)->body, '<meta name="robots" content="max-image-preview:large">'));
$set('site.large_images', '0');
$set('site.verify.google', '<meta name="google-site-verification" content="Ab_c-123=" />');
same('the code is only in the home page', [true, false], array_map(
    static fn (string $path): bool => str_contains(visit($path)->body, '<meta name="google-site-verification" content="Ab_c-123=">'),
    ['', 'songs/']
));
same('not a code', 422, $set('site.verify.google', 'a b'));
$set('site.verify.google', '');
$goes = static fn (string $path): array => [visit($path)->status, visit($path)->headers['Location'] ?? null];
$redirect = static fn (string $from, string $to, string $address = ''): int => $seo(
    ['action' => 'redirect', 'from' => $from, 'to' => $to, 'address' => $address]
)->status;
same('a new redirect', [303, [301, '/music/albums/']], [$redirect('https://example.com/music/old/list/', 'albums/'), $goes('old/list/')]);
same('without its last slash, and its other pages', [[301, '/music/albums/'], [301, '/music/albums/']], [$goes('old/list'), $goes('old/list/page/3/')]);
same('to another website', [303, [301, 'https://example.org/x']], [$redirect('/music/blog.html', 'other', 'https://example.org/x'), $goes('blog.html')]);
same('to a page of the owner', [303, [301, '/music/about/']], [$redirect('me/', "own:$id"), $goes('me/')]);
same('what cannot be redirected', [422, 422, 422, 422], [
    $redirect('songs/', 'albums/'), $redirect('', 'albums/'), $redirect('admin/x/', 'albums/'), $redirect('gone/', 'other', 'javascript:alert(1)'),
]);
$html = panel('seo/')->body;
same('the panel has them, and the map', [true, true, true], [
    str_contains($html, '<code>/music/old/list/</code>'), str_contains($html, '>About'), str_contains($html, 'href="/music/combine/"'),
]);
foreach (['old/list/', 'blog.html', 'me/'] as $from) {
    $seo(['action' => 'redirect-remove', 'from' => $from]);
}
same('without the redirects', [404, false], [visit('old/list/')->status, str_contains(panel('seo/')->body, 'old/list/')]);

// Texts of the general pages, in the search
foreach (['', 'stats/', 'combine/'] as $path) {
    change($path, ['do' => 'add:text']);
    $id = $library->value('SELECT MAX(id) FROM texts');
    $page($path, 'text', ['id' => (string) $id, 'title' => 'Zeppelins over the sea']);
    preg_match_all('~<li>.*?<a href="/music/([^"]*)"[^>]*>([^<]+)<~s', visit('search/', query: ['q' => 'zeppelins'])->body, $match);
    same("text of a general page: $path", true, in_array($path, $match[1], true) && !in_array('', array_map(trim(...), $match[2]), true));
    change($path, ['do' => "remove:text-$id"]);
}
same('without the texts', false, str_contains(visit('search/', query: ['q' => 'zeppelins'])->body, '<ol class="rows results">'));
