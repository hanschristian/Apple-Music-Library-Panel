<?php
/** Tests of the changes that the owner makes on the pages. panel.php loads this file while its session is open. */
declare(strict_types=1);

use MusicLibrary\I18n\Languages;
use MusicLibrary\Panel\Access;
use MusicLibrary\Render\Layout;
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

/** Names of the blocks of a kind of page. */
function blocks(string $type, string $side = 'right'): array
{
    global $settings;
    return array_column((new Layout($settings->all()))->columns($type)[$side], 'block');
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
$settings->edit('paging.table_rows', 5);
same('later pages of a list go to the first one', '/music/songs/?edit', owner('songs/page/2/', ['edit' => ''])->headers['Location'] ?? null);
$settings->edit('paging.table_rows', null);
same('without token', 403, panel('edit/', ['action' => 'blocks', 'page' => $artist, 'do' => 'remove:songs'])->status);
same('without session', 200, visit('admin/edit/', form: ['action' => 'blocks', 'page' => $artist, 'do' => 'remove:songs'], headers: ['origin' => 'https://example.com'])->status);
same('nothing was changed', null, $settings->get('blocks.artist'));

// Before 0.11.0 the cookie had another name
$earlier = panel('', cookies: ['panel' => $session, Access::COOKIE => '']);
same('an earlier session goes on', [200, $session], [$earlier->status, $earlier->cookies[Access::COOKIE]['value'] ?? null]);

// Every kind of page, in every language
$wrong = [];
$paths = ['', 'artists/', 'albums/', 'songs/', 'genres/', 'grouping/', 'date/', 'explore/', 'combine/', 'personal/', 'charts/', 'stats/', 'loved/', 'recent/',
    'radio/', 'playlist/', 'credits/', $artist, 'playlist/moods/'];
foreach (['albums', 'songs', 'stations'] as $table) {
    $paths[] = $library->value("SELECT path FROM $table WHERE path IS NOT NULL");
}
$paths[] = $library->value("SELECT path FROM playlists WHERE kind <> 'folder'");
array_push($paths, ...array_column($library->rows('SELECT MIN(path) AS path FROM terms GROUP BY kind'), 'path'), ...['date/1990s/', 'date/1980s/1985/']);
foreach (array_keys(Languages::ALL) as $language) {
    foreach ($paths as $path) {
        $response = owner($path, ['edit' => ''], ['lang' => $language]);
        $text = preg_replace('/(href|src|value|name|data-id|for|id)="[^"]*"/', '', $response->body);
        if ($response->status !== 200 || !str_contains($response->body, 'data-column="right"') || preg_match('/[>"\s](panel|modules)\.[a-z_.]+/', $text, $match)) {
            $wrong[] = "$language $path: $response->status " . ($match[0] ?? '');
        }
    }
}
same('pages being changed', [], $wrong);

// Blocks
same('a block goes up', '/music/artist/the-lanterns/?edit#edit-last_songs', change($artist, ['do' => 'up:last_songs']));
same('it is before the other one', ['header', 'last_songs', 'top_songs'], array_slice(blocks('artist'), 0, 3));
change($artist, ['do' => 'cross:albums']);
same('a block crosses', ['photo', 'listen', 'about', 'albums'], blocks('artist', 'left'));
change($artist, ['do' => 'remove:songs']);
same('a block is removed', [false, false], [in_array('songs', blocks('artist'), true), str_contains(visit($artist)->body, 'id="songs-h"')]);
change($artist, ['do' => 'place:songs:left:0']);
same('and it is added', 'songs', blocks('artist', 'left')[0]);
change($artist, ['do' => 'add:decades']);
same('a block of the home page', 'decades', blocks('artist')[1]);
change($artist, ['do' => 'save', 'limit' => ['top_songs' => '3']]);
same('limit', 3, array_column($settings->get('blocks.artist')['right'], 'limit', 'block')['top_songs']);
same('wrong limit', '422', change($artist, ['do' => 'save', 'limit' => ['top_songs' => '0']]));
same('unknown block', '/music/artist/the-lanterns/?edit#edit-lyrics', change($artist, ['do' => 'add:lyrics']));
same('it is not added', false, in_array('lyrics', blocks('artist'), true));
same('unknown page', '422', change('nothing/', ['do' => 'up:songs']));
same('an option of the page', '/music/artist/the-lanterns/?edit', change($artist, ['action' => 'settings', 's' => ['layouts.artist.song_order' => 'plays']]));
same('it is saved', 'plays', $settings->get('layouts.artist.song_order'));
change($artist, ['action' => 'settings', 's' => ['layouts.artist.song_order' => 'title']]);
change($artist, ['action' => 'reset']);
same('original blocks', [null, Layout::DEFAULTS['artist'][1]], [$settings->get('blocks.artist'), blocks('artist')]);
change('', ['do' => 'remove:header']);
same('a page without its header has a heading', 1, substr_count(visit('')->body, '<h1'));
change('', ['do' => 'cross:decades']);
same('the home page has one column', [], blocks('home', 'left'));
change('', ['action' => 'reset']);

// Blocks of the settings before 0.11.0
$settings->edit('home_layout', [['block' => 'radios', 'enabled' => true, 'limit' => 3], ['block' => 'decades', 'enabled' => false]]);
$settings->edit('nowplaying.pages', ['song']);
same('earlier home page', ['radios'], blocks('home'));
same('earlier song page', ['cover', 'nowplaying'], array_slice(blocks('song', 'left'), 0, 2));
change('', ['action' => 'reset']);
same('its original blocks', Layout::HOME, blocks('home'));
$settings->edit('nowplaying.pages', null);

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
same('it goes under the header', 'header', $own->texts('artist:the lanterns')[0]['after']);
change($artist, ['do' => "place:text-$id:left:1"]);
same('a text is placed', ['left', 'photo'], array_slice(array_values($own->texts('artist:the lanterns')[0]), 1, 2));
same('texts do not change the blocks', null, $settings->get('blocks.artist'));
change($artist, ['do' => "remove:text-$id"]);
same('a text is removed', false, $sees($artist));
same('it can be restored', true, str_contains(owner($artist, ['edit' => ''])->body, "value=\"restore:$id\""));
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
