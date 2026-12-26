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
    preg_match('~src="/music/(own/\w+)\.jpg"~', visit($page)->body, $match);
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
same('lists have it', true, str_contains(visit('albums/')->body, "$name-300.jpg"));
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
$footer = static fn (string $action, array $form = [], string $language = 'en'): int => $page('songs/', $action, $form, $language)->status;
same('nothing to save', 303, $footer('footer', ['do' => 'save']));
same('the footer is the same', $before, $foot());
$footer('footer', ['do' => 'down:0.0']);
same('a link goes down', ['albums/', 'artists/'], array_slice($links($foot()), 0, 2));
$footer('footer', ['do' => 'remove:line.0']);
same('the credits are not there', false, in_array('credits/', $links($foot()), true));
$footer('footer', ['do' => 'drop:2']);
$footer('footer-column', ['title' => 'Me']);
$id = $library->value("SELECT id FROM own_pages WHERE path = 'about/'");
$footer('footer-add', ['to' => "own:$id", 'list' => '2']);
$footer('footer-add', ['to' => '', 'address' => 'example.com/x', 'text' => 'My other website', 'list' => '2']);
same('an address that is not one', 422, $footer('footer-add', ['to' => '', 'address' => 'javascript:alert(1)', 'list' => '2']));
same('column with links', true, str_contains($foot(), '>Me</h2>'));
same('its links', ['about/', 'https://example.com/x'], array_slice(array_values(preg_grep('~\?hl=~', $links($foot()), PREG_GREP_INVERT)), -2));
same('a page has its title in each language', true, str_contains($foot('es'), '>Sobre mí</a>'));
$footer('footer', ['do' => 'save', 'title' => [2 => 'Yo'], 'text' => [2 => [1 => 'Mi otra web']]], 'es');
same('texts by language', [true, true], [str_contains($foot('es'), '>Mi otra web</a>'), str_contains($foot(), '>My other website</a>')]);
$footer('footer', ['do' => 'place:2.1:line:0']);
same('a link is placed in the last line', 1, preg_match('~foot-line"><a href="https://example.com/x"~', $foot()));
$footer('settings', ['s' => ['site.footer_languages' => '0', 'site.footer_themes' => '0']]);
same('without choices', false, str_contains($foot(), 'class="prefs"'));
$footer('settings', ['s' => ['site.footer_languages' => '1', 'site.footer_themes' => '1']]);
$page('about/', 'page-delete');
same('a deleted page', [404, false], [visit('about/')->status, in_array('about/', $links($foot()), true)]);
panel('pages/', ['action' => 'restore', 'id' => (string) $id, 'token' => token()]);
same('it is restored', [200, true], [visit('about/')->status, in_array('about/', $links($foot()), true)]);
$footer('footer-reset');
same('original footer', $before, $foot());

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
