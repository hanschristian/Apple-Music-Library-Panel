<?php
/** Tests of the website. run.php loads this file, which uses its functions. */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\I18n\Languages;
use MusicLibrary\I18n\Translator;
use MusicLibrary\Render\App;
use MusicLibrary\Render\ImageCopies;
use MusicLibrary\Render\Minify;
use MusicLibrary\Render\PageCache;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\DiscoveryStore;
use MusicLibrary\Storage\HistoryStore;
use MusicLibrary\Storage\Scope;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Storage\YearStore;
use MusicLibrary\Sync\Importer;

$folder = sys_get_temp_dir() . '/music-library-' . bin2hex(random_bytes(6));
mkdir($folder);
register_shutdown_function(static function () use ($folder): void {
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir((string) $item) : unlink((string) $item);
    }
    rmdir($folder);
});
$settings = [
    'SITE_ENVIRONMENT' => 'production', 'SITE_BASE_URL' => 'https://example.com', 'SITE_BASE_PATH' => '/music/',
    'SITE_DEFAULT_LANGUAGE' => 'en', 'STORAGE_DATABASE' => "$folder/library.db", 'STORAGE_CACHE' => "$folder/cache",
    'STORAGE_IMAGES' => "$folder/images",
];
foreach ($settings as $name => $value) {
    putenv("MUSIC_$name=$value");
}
mkdir("$folder/images/album/the-lanterns/harbour-lights", recursive: true);
file_put_contents("$folder/images/album/the-lanterns/harbour-lights/cover.jpg", 'image');
$library = new Db("$folder/library.db");
$library->migrate("$root/sql/sqlite");
(new Importer($library))->import("$root/sample");
// The config.ini of this computer is not read.
$app = new App(new Config("$folder/project"));

/** @param array<string, string> $headers */
function visit(string $path, array $cookies = [], array $headers = [], array $query = [], array $form = []): Response
{
    global $app;
    return $app->handle(new Request(
        "/music/$path",
        $query,
        $form ? 'POST' : 'GET',
        $form,
        $cookies,
        $headers + ['host' => 'example.com']
    ));
}

// Bots that the owner does not want
(new SettingsStore($library))->set('site.blocked_bots', ['GPTBot', 'ClaudeBot']);
$agents = [
    'Mozilla/5.0 (compatible; GPTBot/1.3)' => 403, 'claudebot/1.0' => 403,
    'Mozilla/5.0 (compatible; Googlebot/2.1)' => 200, 'Claude-User/1.0' => 200, '' => 200,
];
foreach ($agents as $agent => $status) {
    same("status for $agent", $status, visit('', headers: ['user-agent' => $agent])->status);
}
(new SettingsStore($library))->set('site.blocked_bots', null);

// Every address answers in every language, with no text left out
$reference = require "$root/languages/en.php";
$sections = implode('|', array_unique(array_map(static fn (string $key): string => strtok($key, '.'), array_keys($reference))));
$paths = array_column($library->rows("SELECT path FROM urls WHERE state <> 'moved'"), 'path');
$paths = array_merge($paths, [
    '', 'artists/', 'albums/', 'combine/', 'songs/', 'songs/page/2/', 'genres/', 'grouping/', 'language/',
    'country/', 'date/', 'explore/', 'personal/', 'charts/', 'stats/', 'loved/', 'recent/', 'radio/', 'playlist/',
    'credits/', 'search/', 'stats/genres/', 'stats/decades/', 'stats/languages/', 'stats/countries/', 'stats/added-year/',
    'stats/added-month/', 'stats/listen-year/', 'history/2025/', 'discover/', 'discover/half-heard/',
    'discover/never-heard/', 'discover/quiet-artists/', 'votes/', 'recommend/',
]);
foreach (array_keys(Languages::ALL) as $language) {
    $wrong = $untranslated = [];
    foreach ($paths as $path) {
        $response = visit($path, ['lang' => $language]);
        if ($response->status !== 200 || !str_contains($response->body, "<html lang=\"$language\"")) {
            $wrong[] = $path;
        }
        $text = preg_replace('/(href|src|value)="[^"]*"/', '', $response->body);
        if (preg_match("/[>\"]((?:$sections)\.[a-z_.]+)[<\"]/", $text, $match)) {
            $untranslated[] = "$path: $match[1]";
        }
    }
    same("$language: pages", [], $wrong);
    same("$language: texts", [], $untranslated);
}
$used = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/templates")) as $file) {
    if ($file->isFile()) {
        preg_match_all('/(\$form)?(?:->|\$)[tn]\(\s*\'([a-z_.]+)\'/', (string) file_get_contents((string) $file), $match);
        foreach ($match[2] as $i => $key) {
            // The forms of the panel leave out "panel.".
            $used[] = ($match[1][$i] === '' ? '' : 'panel.') . $key;
        }
    }
}
same('texts of the templates', [], array_values(array_diff($used, array_keys($reference))));
preg_match_all('/TEXTS\.(\w+)/', (string) file_get_contents("$root/public/assets/site.js"), $match);
$script = array_map(static fn (string $name): string => "js.$name", $match[1]);
same('texts of the script', [], array_values(array_diff($script, array_keys($reference))));

// Language and theme
$lang = static fn (Response $r): string => preg_match('/<html lang="([^"]+)"/', $r->body, $m) ? $m[1] : '';
same('no cookie and no header: the default language', 'en', $lang(visit('albums/')));
same('language of the browser', 'pt-PT', $lang(visit('albums/', [], ['accept-language' => 'nl,pt-BR;q=0.8,en;q=0.5'])));
same('the cookie goes first', 'ja', $lang(visit('albums/', ['lang' => 'ja'], ['accept-language' => 'es'])));
same('unknown cookie', 'en', $lang(visit('albums/', ['lang' => 'xx', 'theme' => 'xx'])));
// The link of each language
$canonical = static fn (Response $r): string => preg_match('/<link rel="canonical" href="([^"]+)"/', $r->body, $m) ? $m[1] : '';
$response = visit('albums/', ['lang' => 'ja'], ['accept-language' => 'fr'], ['hl' => 'es']);
same('the address goes before the cookie and the browser, and is remembered', ['es', ['lang' => 'es']], [
    $lang($response), $response->cookies,
]);
same('nothing new to remember', [], visit('albums/', ['lang' => 'es'], query: ['hl' => 'es'])->cookies);
same('a language of another country', 'pt-PT', $lang(visit('albums/', query: ['hl' => 'pt-BR'])));
same('unknown language in the address', ['ja', []], [
    $lang(visit('albums/', ['lang' => 'ja'], query: ['hl' => 'xx'])), visit('albums/', query: ['hl' => 'xx'])->cookies,
]);
same('not a text', 'en', $lang(visit('albums/', query: ['hl' => ['es']])));
$response = visit('albums', query: ['hl' => 'es']);
same('a redirect keeps the language', [301, ['lang' => 'es']], [$response->status, $response->cookies]);
same('canonical address', ['https://example.com/music/albums/', 'https://example.com/music/albums/?hl=es'], [
    $canonical(visit('albums/', query: ['hl' => 'en'])), $canonical(visit('albums/', ['lang' => 'es'])),
]);
$body = visit('albums/')->body;
same('languages for the search engines', count(Languages::ALL), substr_count($body, '<link rel="alternate" hreflang='));
same('choice of language with links', true, str_contains($body, 'href="/music/albums/?hl=es"'));
$body = visit('search/', query: ['q' => 'tide'])->body;
same('a search has buttons', [false, true], [str_contains($body, 'hl='), str_contains($body, '<button type="submit" name="lang"')]);
(new SettingsStore($library))->set('site.languages.links', false);
(new PageCache("$folder/cache"))->clear();
$response = visit('albums/', ['lang' => 'es'], query: ['hl' => 'fr']);
same('without a link for each language', ['es', [], 'https://example.com/music/albums/', false], [
    $lang($response), $response->cookies, $canonical($response), str_contains($response->body, 'hl='),
]);
(new SettingsStore($library))->set('site.languages.links', null);
(new PageCache("$folder/cache"))->clear();

// Musical history: another time zone changes the year of a play
$years = new YearStore($library, new DateTimeZone('UTC'));
same('plays by year', (int) $library->value('SELECT COUNT(*) FROM plays WHERE duplicate = 0'), array_sum($years->totals()));
$history = new Db(':memory:');
$history->migrate("$root/sql/sqlite");
$record = new HistoryStore($history);
foreach ([
    ['2020-12-31 23:30', 'Ada'], ['2021-05-01 10:00', 'Ada'], ['2021-05-01 11:00', 'ADA'], ['2021-05-02 10:00', 'Bo'],
    ['2023-01-01 10:00', 'Bo'], ['2023-01-02 10:00', 'Cy'], ['2023-01-03 10:00', 'Cy'],
] as [$at, $artist]) {
    $record->addPlay((new DateTimeImmutable("$at UTC"))->getTimestamp(), $artist, 'Song', '', 'lastfm');
}
$years = new YearStore($history, new DateTimeZone('UTC'));
same('years with plays', [2020 => 1, 2021 => 3, 2023 => 3], $years->totals());
same('artists that are not in the library, in any spelling', [2020 => ['ada' => 1], 2021 => ['ada' => 2, 'bo' => 1], 2023 => ['cy' => 2, 'bo' => 1]], $years->artists());
same('first heard', [[], ['bo' => 1], ['cy' => 2]], array_map($years->firstHeard(...), [2020, 2021, 2023]));
same('part of the years', ['ada', 'bo'], YearStore::largest($years->artists(), $years->totals(), 2));
same('year in the time zone of the website', [2021 => 4, 2023 => 3], (new YearStore($history, new DateTimeZone('Europe/Madrid')))->totals());
$empty = new Db(':memory:');
$empty->migrate("$root/sql/sqlite");
same('no history', [[], []], [($years = new YearStore($empty, new DateTimeZone('UTC')))->totals(), $years->artists()]);
same('the musical history is in the statistics', [301, '/music/stats/', 301], [
    visit('history/')->status, visit('history/')->headers['Location'] ?? null, visit('history')->status,
]);
same('the years are there', true, str_contains(visit('stats/')->body, 'href="/music/history/2025/"'));
(new PageCache("$folder/cache"))->clear();
$recent = visit('recent/')->body;
preg_match_all('~<tr><th scope="row">.*?href="/music/(song/[^"]+)"~', $recent, $match);
same('each song once, by its last play', array_column(
    $library->rows('SELECT path FROM songs WHERE path IS NOT NULL AND heard_at > 0 ORDER BY heard_at DESC, sort, id LIMIT 50'),
    'path'
), $match[1]);
$store = new MusicLibrary\Storage\CatalogStore($library);
$stations = $store->lastStations();
same('with the radio stations', [true, true], [$stations !== [], str_contains($recent, "href=\"/music/{$stations[0]['path']}\" title=\"Go to")]);
// Two that are put among the songs, and their place in every order and page
$played = [['stream' => 'x', 'name' => 'Aaa', 'play_count' => 13, 'value' => 1] + $stations[0], ['stream' => 'x', 'name' => 'Zzz', 'play_count' => null, 'value' => time()] + $stations[0]];
$columns = MusicLibrary\Storage\Order::COLUMNS['songs'];
foreach (MusicLibrary\Storage\Order::all($columns) as $order) {
    $all = $store->played($order, $played, 1000);
    $pages = [];
    for ($i = 0; $i < count($all) + 3; $i += 3) {
        $pages = [...$pages, ...$store->played($order, $played, 3, $i)];
    }
    same("the pages have the same as the whole list: $order", $all, $pages);
    $isStation = static fn (array $row): bool => isset($row['stream']);
    same("and the songs keep their order: $order", array_column($store->songs(Scope::heard(), $order, 1000), 'id'), array_column(array_values(array_filter($all, static fn (array $row): bool => !$isStation($row))), 'id'));
    $keys = array_map(static fn (array $row): int|string|null => match ($order->column) {
        'plays' => (int) ($row['play_count'] ?? $row['plays'] ?? 0), 'heard' => $row['value'] ?? $row['heard_at'],
        'title' => MusicLibrary\Sync\Text::sortKey($row['name'] ?? $row['title']), default => $isStation($row) ? 1 : 0,
    }, $all);
    $sorted = $keys;
    $order->descending && isset(['plays' => 1, 'heard' => 1, 'title' => 1][$order->column]) ? rsort($sorted) : sort($sorted);
    same("each station in its place: $order", $sorted, $keys);
}
same('the plays have no page of their own', [[301, '/music/recent/'], [301, '/music/recent/'], false], [
    ...array_map(static fn (string $path): array => [visit($path)->status, visit($path)->headers['Location'] ?? null], ['recent/plays/', 'recent/plays/page/2/']),
    str_contains($recent, 'recent/plays'),
]);
same('a year without plays', 404, visit('history/1999/')->status);
$scoped = static fn (string $sql): array => array_column($library->rows($sql), 'id');
$scope = Scope::songs($scoped("SELECT id FROM songs WHERE title = 'Paper Boats'"));
same(
    'plays of some songs',
    (int) $library->value("SELECT COUNT(*) FROM plays p JOIN heard h ON h.id = p.heard_id JOIN songs s ON s.id = h.song_id WHERE p.duplicate = 0 AND s.title = 'Paper Boats' AND s.path IS NOT NULL"),
    array_sum((new YearStore($library, new DateTimeZone('UTC')))->totals($scope))
);

// Discoveries
$library->run('SAVEPOINT discoveries');
$discoveries = new DiscoveryStore($library);
$album = $library->rows('SELECT id, songs FROM albums WHERE path IS NOT NULL ORDER BY songs DESC')[0];
$library->run('UPDATE songs SET plays = 0');
$library->run('UPDATE albums SET plays = 0');
same('never heard', (int) $library->value('SELECT COUNT(*) FROM albums WHERE path IS NOT NULL'), count($discoveries->neverHeard()));
same('nothing is half heard', [], $discoveries->halfHeard());
$library->run('UPDATE songs SET album_id = ? WHERE path IS NOT NULL', [$album['id']]);
$songs = $scoped('SELECT id FROM songs WHERE path IS NOT NULL');
$library->run('UPDATE songs SET plays = 9 WHERE id = ?', [$songs[0]]);
same('half heard', [[$album['id'], 1]], array_map(static fn (array $a): array => [$a['id'], $a['heard']], $discoveries->halfHeard()));
$library->run('UPDATE songs SET plays = 9 WHERE id <> ?', [$songs[1]]);
same('more than half heard', [], $discoveries->halfHeard());
$artist = (int) $library->value("SELECT id FROM artists WHERE path = 'artist/the-lanterns/'");
$library->run('DELETE FROM artist_songs');
foreach (array_slice($songs, 0, 10) as $id) {
    $library->run('INSERT INTO artist_songs (artist_id, song_id, own) VALUES (?, ?, 1)', [$artist, $id]);
    $library->run('UPDATE songs SET plays = 1 WHERE id = ?', [$id]);
}
same('many songs and few plays', [['artist/the-lanterns/', 10, 10]], array_map(
    static fn (array $a): array => [$a['artist_path'], $a['songs'], $a['plays']],
    $discoveries->quietArtists()
));
same('not enough songs in that part', [], $discoveries->quietArtists(scope: Scope::songs([$songs[0]])));
$library->run('ROLLBACK TO discoveries');
$library->run('RELEASE discoveries');

// Statistics
$library->run("INSERT INTO settings (name, value) VALUES ('blocks.stats', '{\"left\":[],\"right\":[{\"block\":\"genres\",\"limit\":3}]}')");
$body = visit('stats/')->body;
same('first values of a chart', [3, true], [substr_count($body, 'class="bar-text"'), str_contains($body, 'href="/music/stats/genres/"')]);
same('all of them on its page', (int) $library->value("SELECT COUNT(*) FROM terms WHERE kind = 'genre'"), substr_count(
    visit('stats/genres/')->body,
    'class="bar-text"'
));
$library->run("DELETE FROM settings WHERE name = 'blocks.stats'");
(new PageCache("$folder/cache"))->clear();
same('theme', true, str_contains(visit('albums/', ['theme' => 'dark'])->body, 'data-theme="dark"'));
same('the cache keeps the themes apart', false, str_contains(visit('albums/')->body, 'data-theme'));
$response = visit('preferences', form: ['lang' => 'fr', 'page' => '/music/search/?q=a%20%26b']);
same('choice of language', [303, ['lang' => 'fr'], '/music/search/?q=a%20%26b'], [
    $response->status, $response->cookies, $response->headers['Location'],
]);
foreach (['//example.org/', 'https://example.org/', '/music//example.org', "/music/\r\nX: y", '/music/\\example.org'] as $page) {
    $response = visit('preferences', form: ['theme' => 'dark', 'page' => $page]);
    same('only pages of the website: ' . json_encode($page), '/music/', $response->headers['Location']);
}

// Cache
same('a page is compressed', 'gzip', visit('songs/', [], ['accept-encoding' => 'gzip'])->headers['Content-Encoding']);
$path = 'song/the-lanterns/paper-boats/';
visit($path);
$library->run("UPDATE songs SET title = 'Changed' WHERE path = 'song/the-lanterns/paper-boats/'");
same('a page is kept', false, str_contains(visit($path)->body, 'Changed'));
(new PageCache("$folder/cache"))->clear();
same('until the data changes', true, str_contains(visit($path)->body, 'Changed'));
$etag = visit($path)->headers['ETag'];
same('not modified', 304, visit($path, [], ['if-none-match' => $etag])->status);

// The song that plays is not kept
file_put_contents("$folder/cache/nowplaying.json", json_encode([
    'playing' => true, 'ts' => time() - 5, 'title' => 'Not <in> the library', 'artist' => 'Someone',
]));
same('song that plays', true, str_contains(visit('nowplaying')->body, 'Not &lt;in&gt; the library'));
$station = $db->rows('SELECT * FROM stations WHERE path IS NOT NULL AND country IS NOT NULL AND description IS NOT NULL')[0];
foreach (['pid' => $station['uid'], 'stream' => $station['stream']] as $field => $value) {
    file_put_contents("$folder/cache/nowplaying.json", json_encode([
        'playing' => true, 'ts' => time() - 5, 'title' => 'As Music says', 'on_air' => 'Someone <live>', $field => $value,
    ]));
    $body = visit('nowplaying')->body;
    foreach (['path', 'name', 'country', 'description'] as $name) {
        same("station that plays by $field: $name", true, str_contains($body, htmlspecialchars($station[$name], ENT_QUOTES)));
    }
    same("the image of the station plays it, by $field", str_starts_with($station['stream'], 'https://'), str_contains($body, "<a class=\"play\" href=\"/music/{$station['path']}\""));
    same("texts of the station that plays, by $field", false, (bool) preg_match('~nav_titles|>more\.~', $body));
    same("what the station plays, by $field", [true, false], [str_contains($body, 'Someone &lt;live&gt;'), str_contains($body, 'As Music')]);
}
unlink("$folder/cache/nowplaying.json");
same('nothing plays', false, str_contains(visit('nowplaying')->body, 'Not &lt;in&gt; the library'));

// Addresses
$redirects = [
    'song/the-lanterns/slow-tyde/' => '/music/song/the-lanterns/slow-tide/',
    'albums' => '/music/albums/',
    'artist/the-lanterns' => '/music/artist/the-lanterns/',
    'decades/' => '/music/date/',
    'languages/' => '/music/language/',
    'albums/index.html' => '/music/albums/',
    'songs/page/1/' => '/music/songs/',
    'songs/page/99/' => '/music/songs/page/2/',
    'albums/name/z-a/' => '/music/albums/?sort=name-desc',
];
foreach ($redirects as $from => $to) {
    $response = visit($from);
    same("$from redirects", [301, $to], [$response->status, $response->headers['Location'] ?? null]);
}
foreach (['nothing/', 'songs/page/x/', 'date/1970s/1985/', 'artist/', 'stats/page/2/', '../config.ini'] as $path) {
    same("$path is not found", 404, visit($path)->status);
}

// Orders chosen with the buttons of a list
$firstOf = static function (string $path, array $query = []): string {
    preg_match('~<ul class="cols">\s*<li>(?:<a[^>]*>)?([^<]+)~', visit($path, query: $query)->body, $match);
    return $match[1] ?? '';
};
$byOrder = static fn (string $order): string => (string) $library->value("SELECT name FROM terms WHERE kind = 'genre' ORDER BY $order LIMIT 1");
same('genres from A to Z', $byOrder('sort'), $firstOf('genres/'));
same('genres from Z to A', $byOrder('sort DESC'), $firstOf('genres/', ['sort' => 'name-desc']));
foreach (['songs', 'plays'] as $column) {
    same("genres by $column", $byOrder("$column DESC, sort"), $firstOf('genres/', ['sort' => "$column-desc"]));
}
same('order that does not exist', $byOrder('sort'), $firstOf('genres/', ['sort' => 'path-desc']));
foreach (['genres/', 'language/', 'country/', 'songs/', 'loved/', 'artists/', 'albums/'] as $path) {
    same("buttons of $path", 1, substr_count(visit($path)->body, '<ul class="seg sort"'));
}

// A country is of the artists, and Various Artists is not one
$card = static fn (string $path, array $query = []): string => preg_match('~id="artists-h".*?</section>~s', visit($path, query: $query)->body, $match) ? $match[0] : '';
$namesIn = static function (string $html): array {
    preg_match_all('~<span class="title">([^<]+)</span>~', $html, $match);
    return array_map(html_entity_decode(...), $match[1]);
};
$real = 'FROM artists a WHERE a.path IS NOT NULL AND a.is_various = 0';
same('Various Artists is not in the list', [1, array_column($library->rows("SELECT a.name $real ORDER BY a.sort, a.id"), 'name')], [
    $library->value('SELECT COUNT(*) FROM artists WHERE path IS NOT NULL AND is_various = 1'), $namesIn($card('artists/')),
]);
foreach (['albums', 'songs', 'plays'] as $column) {
    same("artists by $column", array_column($library->rows("SELECT a.name $real ORDER BY a.$column DESC, a.sort, a.id"), 'name'), $namesIn($card('artists/', ['sort' => "$column-desc"])));
}
$japan = $library->rows("SELECT id, path FROM terms WHERE kind = 'country' AND name = 'Japan'")[0];
$from = array_column($library->rows("SELECT a.name $real AND a.country_id = ? ORDER BY a.sort DESC, a.id", [$japan['id']]), 'name');
same('the artists of a country', [true, $from], [$from !== [], $namesIn($card($japan['path'], ['artists-sort' => 'name-desc']))]);
$counts = array_map(intval(...), array_column($library->rows("SELECT COUNT(*) AS n $real AND a.country_id IS NOT NULL GROUP BY a.country_id ORDER BY n DESC"), 'n'));
preg_match_all('~<span class="note number">(\d+) artists?</span>~', visit('country/', query: ['sort' => 'artists-desc'])->body, $match);
same('a country has its number of artists', $counts, array_map(intval(...), $match[1]));
same('artists with the country of another artist are not from there', 0, (static function () use ($library, $japan, $card, $namesIn): int {
    $library->run("UPDATE artists SET country_id = NULL WHERE country_id = ?", [$japan['id']]);
    (new PageCache(getenv('MUSIC_STORAGE_CACHE')))->clear();
    $total = count($namesIn($card($japan['path'])));
    (new MusicLibrary\Storage\LibraryStore($library))->summarise();
    return $total;
})());
$library->run("UPDATE artists SET country_id = ? WHERE country = 'Japan'", [$japan['id']]);
(new PageCache("$folder/cache"))->clear();
$pressed = visit('songs/', query: ['sort' => 'plays-desc'])->body;
same('the button of the order that is on turns it around', 1, preg_match('~<button type="submit" name="sort" value="plays-asc"[^>]* aria-pressed="true">[^<]*<span aria-hidden="true">↓~', $pressed));

$response = visit('album/the-forgotten-few/old-album/');
same('archived page', [200, true], [$response->status, str_contains($response->body, 'content="noindex')]);
same('other host', 'https://example.com/music/', visit('', [], ['host' => 'www.example.com'])->headers['Location']);
same('image', 'image/jpeg', visit('album/the-lanterns/harbour-lights/cover.jpg')->headers['Content-Type']);

// Light copies of the images and of the texts
$place = 'album/the-lanterns/harbour-lights/';
same('an image that cannot be read goes as it is', 'image/jpeg', visit("{$place}cover.webp")->headers['Content-Type']);
imagejpeg(imagecreatetruecolor(300, 300), "$folder/images/{$place}cover.jpg");
$sizes = [];
foreach (['cover.webp', 'cover.140.webp'] as $name) {
    $copy = visit($place . $name);
    $sizes[] = [$copy->headers['Content-Type'], getimagesize((string) $copy->file)[0], getimagesize((string) $copy->file)['mime']];
}
same('copies', [['image/webp', 300, 'image/webp'], ['image/webp', 140, 'image/webp']], $sizes);
same('only in the sizes of the pages', 404, visit("{$place}cover.999.webp")->status);
same('a copy of nothing', 404, visit("{$place}other.webp")->status);
same('the lists have the small one', true, str_contains(visit('songs/')->body, "{$place}cover.140.webp"));
same('the galleries have the other one', true, str_contains(visit('albums/')->body, "{$place}cover.webp"));
$copies = new ImageCopies("$folder/images", "$folder/cache");
same('all at once', 0, $copies->makeAll()['deleted']);
same('they are already made', 0, $copies->makeAll()['made']);
$old = $copies->find("{$place}cover.webp")['file'];
imagejpeg(imagecreatetruecolor(200, 200), "$folder/images/{$place}cover.jpg");
same('another image has another copy', [false, 200], [
    $copies->find("{$place}cover.webp")['file'] === $old, getimagesize($copies->find("{$place}cover.webp")['file'])[0],
]);
same('the old ones are deleted', [2, false], [$copies->makeAll()['deleted'], is_file($old)]);

same('light styles', 'a:hover,b>i{color:red;content:"a ; b"}c{width:calc(1px + 2px)}', Minify::css(
    "/* One */\na:hover, b > i {\n\tcolor: red;\n\tcontent: \"a ; b\";\n\t}\n\nc {\n\twidth: calc(1px + 2px);\n\t}\n"
));
$scripts = [
    "const a = 1; // One\nconst b = 'x // y'\nf()" => "const a=1;const b='x // y'\nf()",
    'a = b / c / d; /* two */ e = /[/ ] \/ /g;' => 'a=b / c / d;e=/[/ ] \/ /g;',
    '`a  ${ { b: `c  ${ d }` }.b } // e`' => '`a  ${{b:`c  ${ d }`}.b } // e`',
    "return x\n(y)" => "return x\n(y)",
    "a + +b\n++c" => "a + +b\n++c",
];
foreach ($scripts as $source => $light) {
    same("light script: $source", $light, Minify::js($source));
}
same('light page', '<ul><li><a title="a  b">One</a> <b>two</b><li>Three</ul><pre> a  b </pre><p>x <em>y</em>', Minify::html(
    "\n<ul>\n<li><a title=\"a  b\">One</a>\n<b>two</b>\n\n<li>Three</ul>\n<pre> a  b </pre>\n<p>x\n<em>y</em>\n"
));
same('sitemap', count(array_unique($paths)) - 2, substr_count(visit('sitemap.xml')->body, '<loc>'));

// Search
$found = static fn (string $q): array => array_map(
    static fn (array $group): array => [$group['name'], $group['items'][0][0]],
    json_decode(visit('search/', [], [], ['q' => $q, 'format' => 'json'])->body, true)['groups']
);
same('search without accents or case', [['Artists', 'Élodie Marchetti']], array_values(array_filter(
    $found('ELODIE march'),
    static fn (array $g): bool => $g[0] === 'Artists'
)));
same('names in any language', [['Languages', 'Portuguese'], ['Countries', 'Portugal']], $found('ポルトガル'));
same('nothing found', [], $found('zzzz'));
same('signs are not wildcards', [], $found('%_%'));
$body = visit('search/', [], [], ['q' => '<script>alert(1)</script>'])->body;
same('the search is escaped', false, str_contains($body, '<script>alert'));

// The player of a song needs its own address on YouTube Music
$paper = $library->rows("SELECT id, path FROM songs WHERE path = 'song/the-lanterns/paper-boats/'")[0];
same('no player without an address', false, str_contains(visit($paper['path'])->body, '<iframe'));
$address = static function (string $url) use ($library, $paper): string {
    $library->upsert('song_links', ['song_id' => $paper['id'], 'service' => 'youtube', 'url' => $url], ['song_id', 'service']);
    (new PageCache(getenv('MUSIC_STORAGE_CACHE')))->clear();
    return visit($paper['path'])->body;
};
$body = $address('https://music.youtube.com/watch?v=abcDEF_-123');
$embed = static fn (string $id): string => "value=\"https://www.youtube-nocookie.com/embed/$id?autoplay=1&amp;playsinline=1\"";
same('player of a song', [true, true], [str_contains($body, $embed('abcDEF_-123')), str_contains($body, '<template><aside class="docked"')]);
same('the page asks nothing of YouTube', 0, preg_match('~<iframe[^>]* src=~', $body));
$play = '<a class="play" href="/music/song/the-lanterns/paper-boats/" title="Play ';
$found = visit('search/', [], [], ['q' => 'paper boats'])->body;
same('its image plays it in a list', 1, substr_count($found, $play));
$album = visit('album/the-lanterns/harbour-lights/')->body;
same('and its album has a player', [true, true], [str_contains($album, $embed('abcDEF_-123')), str_contains($album, '<template><aside class="docked"')]);
same('a button before the title', true, (bool) preg_match('~<a class="play button" href="/music/song/the-lanterns/paper-boats/" title="[^"]+"><span class="spoken">[^<]+</span></a><a href="/music/song/the-lanterns/paper-boats/"~', $album));
same('the same in the tables', [true, true], array_map(
    static fn (string $path): bool => (bool) preg_match('~<th scope="row"><a class="play button" href="[^"]+" title="[^"]+"><span class="spoken">[^<]+</span></a><a ~', visit($path)->body),
    ['songs/', 'recent/']
));
same('nothing takes its place without a player', true, str_contains(visit('songs/')->body, '<th scope="row"><a href'));
same('an album plays its songs in order', 'https://www.youtube-nocookie.com/embed/aaaaaaaaaaa?autoplay=1&playsinline=1&playlist=aaaaaaaaaaa,bbbbbbbbbbb', MusicLibrary\Render\Services::player([
    'https://music.youtube.com/watch?v=aaaaaaaaaaa', 'https://example.com/watch?v=ccccccccccc', 'https://www.youtube.com/watch?v=bbbbbbbbbbb',
]));
same('it goes before the lyrics', ['listen-h', 'lyrics-h'], preg_match_all('~<h2 id="((?:listen|lyrics)-h)"~', $body, $m) ? $m[1] : []);
same('an address of another website has no player', false, str_contains($address('https://example.com/watch?v=abcDEF_-123'), '<iframe'));
same('nor one with something else', false, str_contains($address('https://music.youtube.com/watch?v=abcDEF_-123"x'), '<iframe'));
$library->run("DELETE FROM song_links WHERE service = 'youtube'");
same('nothing plays without an address', false, str_contains(visit('search/', [], [], ['q' => 'paper boats'])->body, 'class="play"'));

// The new block goes to the arrangements that the owner had already changed
$arrange = static function (string $name, mixed $value) use ($library, $root): mixed {
    $settings = new SettingsStore($library);
    $settings->set($name, $value);
    foreach (explode(";\n", (string) file_get_contents("$root/sql/sqlite/010_song_player.sql")) as $sql) {
        trim($sql) === '' || $library->run($sql);
    }
    $changed = (new SettingsStore($library))->get($name);
    $settings->set($name, null);
    return $changed;
};
$block = static fn (string $name): array => ['block' => $name];
same('player in changed blocks', [
    'left' => [$block('cover')], 'right' => [$block('header'), $block('listen'), $block('lyrics'), $block('related') + ['limit' => 4]],
], $arrange('blocks.song', [
    'left' => [$block('cover'), $block('listen')], 'right' => [$block('header'), $block('lyrics'), $block('related') + ['limit' => 4]],
]));
$without = ['left' => [$block('cover')], 'right' => [$block('header'), $block('lyrics')]];
$history = static function (?array $rows) use ($library, $root): array {
    $settings = new SettingsStore($library);
    $settings->set('blocks.stats', $rows === null ? null : ['rows' => $rows]);
    $library->run("INSERT INTO texts (page, place, after, created_at) VALUES ('page:history/', 'after', 'year_list', 1)");
    foreach (explode(";\n", (string) file_get_contents("$root/sql/sqlite/022_history_in_stats.sql")) as $sql) {
        trim($sql) === '' || $library->run($sql);
    }
    $changed = (new SettingsStore($library))->all();
    $settings->set('blocks.stats', null);
    $texts = (int) $library->value("SELECT COUNT(*) FROM texts WHERE page = 'page:stats/'");
    $library->run("DELETE FROM texts WHERE page = 'page:stats/'");
    return [(new MusicLibrary\Render\Layout($changed))->names('stats'), $texts];
};
$rows = [['size' => 'half', 'columns' => [[$block('genres')], [$block('genres_by_year')]]]];
same('changed statistics get the blocks of the history', [['genres', 'genres_by_year', 'artists_by_year', 'albums_by_year', 'year_list'], 1], $history($rows));
same('the ones that were not changed have them', 12, count($history(null)[0]));
same('a removed block does not come back', $without, $arrange('blocks.song', $without));
same('player in earlier blocks', ['header', 'listen', 'lyrics'], $arrange('layouts.song.right', ['header', 'lyrics']));
same('and not in their other column', ['cover', 'details'], $arrange('layouts.song.left', ['cover', 'listen', 'details']));
