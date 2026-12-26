<?php
/** Tests of the website. run.php loads this file, which uses its functions. */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\I18n\Languages;
use MusicLibrary\I18n\Translator;
use MusicLibrary\Render\App;
use MusicLibrary\Render\PageCache;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\SettingsStore;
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
    'credits/', 'search/',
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
same('one address for all the languages', true, str_contains(
    visit('albums/', ['lang' => 'es'])->body,
    '<link rel="canonical" href="https://example.com/music/albums/">'
));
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
$library->run("UPDATE songs SET title = 'Changed' WHERE path = 'song/the-lanterns/paper-boats/'");
$path = 'song/the-lanterns/paper-boats/';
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
$response = visit('album/the-forgotten-few/old-album/');
same('archived page', [200, true], [$response->status, str_contains($response->body, 'content="noindex')]);
same('other host', 'https://example.com/music/', visit('', [], ['host' => 'www.example.com'])->headers['Location']);
same('image', 'image/jpeg', visit('album/the-lanterns/harbour-lights/cover.jpg')->headers['Content-Type']);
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
