<?php
/** Tests of the installer and of the importers of files. run.php loads this file. */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Install\Installer;
use MusicLibrary\Install\Requirements;
use MusicLibrary\Panel\Access;
use MusicLibrary\Render\App;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\Db;
use MusicLibrary\Sync\Importer;

// Settings of the other tests, which would go before config.ini
$saved = array_filter(getenv(), static fn (string $name): bool => str_starts_with($name, 'MUSIC_'), ARRAY_FILTER_USE_KEY);
foreach (array_keys($saved) as $name) {
    putenv($name);
}

$home = "$folder/new/music-library-panel";
mkdir("$home/app", recursive: true);
mkdir("$folder/new/public");
foreach (['public', 'sql', 'templates', 'languages'] as $part) {
    symlink("$root/$part", "$home/app/$part");
}

$server = ['DOCUMENT_ROOT' => "$folder/new/public", 'SCRIPT_NAME' => '/my music/index.php'];
$ask = static function (string $path, array $form = [], array $query = [], ?array $with = null) use ($home, $server): Response {
    return (new Installer("$home/app", $with ?? $server))->handle(new Request(
        "/my music/$path",
        $query,
        $form ? 'POST' : 'GET',
        $form,
        headers: ['host' => 'example.com', 'accept-language' => 'en']
    ));
};
$everything = static function () use ($home): array {
    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $found[(string) $file] = is_link((string) $file) ? '' : sha1_file((string) $file);
    }
    ksort($found);
    return $found;
};

same('not installed', false, (new Config("$home/app"))->isInstalled());
same('every address goes to the installer', [302, '/my%20music/install/'], [$ask('artists/')->status, $ask('')->headers['Location']]);
same('style of the installer', 200, $ask('install/style.css')->status);

// The folder with the data cannot be the public one, or be inside it
same('data in the public folder', 503, $ask('install/', with: ['DOCUMENT_ROOT' => "$folder/new"] + $server)->status);
same('a folder with a longer name', true, (new Requirements("$folder/new/public-data", "$folder/new/public", true))->checks()['private']['ok']);
same('without HTTPS there is only advice', [false, false], array_values(array_slice((new Requirements($home, '', false))->checks()['https'], 0, 2)));
same('no code when it cannot be installed', false, file_exists("$home/install-code.txt"));

$reference = require "$root/languages/en.php";
foreach (['en', 'es', 'fr', 'de', 'pt-PT', 'it', 'ja'] as $language) {
    $page = $ask('install/', query: ['lang' => $language]);
    same("installer in $language", [200, 0], [
        $page->status, preg_match('/(?<!href="|src=")\b(install|panel|preferences)\.[a-z_]+/', $page->body),
    ]);
}
$code = trim((string) file_get_contents("$home/install-code.txt"));
same('the code is not in the page', false, str_contains($ask('install/')->body, $code));
same('the code stays the same', $code, trim((string) file_get_contents("$home/install-code.txt")));

// What is wrong installs nothing
$form = ['code' => $code, 'lang' => 'es', 'email' => 'owner@example.com', 'new' => 'a long password'];
foreach (['code' => 'no', 'email' => 'no', 'new' => 'short'] as $field => $value) {
    $page = $ask('install/', [$field => $value] + $form);
    same("wrong $field", [422, 1], [$page->status, preg_match("/id=\"$field-error\">(?!install|panel)\w/", $page->body)]);
}
same('a code that is not a text', 422, $ask('install/', ['code' => ['x']] + $form)->status);
same('nothing is written', [false, false], [file_exists("$home/config.ini"), file_exists("$home/data")]);

// Something fails in the middle
mkdir("$home/config.part");
$thrown = false;
try {
    @$ask('install/', $form);
} catch (Throwable) {
    $thrown = true;
}
rmdir("$home/config.part");
same('an installation that fails leaves no database', [true, false, false], [
    $thrown, file_exists("$home/data/library.db"), file_exists("$home/config.ini"),
]);

$done = $ask('install/', $form);
same('installed', [303, '/my%20music/admin/agent/'], [$done->status, $done->headers['Location']]);
same('settings are private', '0600', substr(sprintf('%o', fileperms("$home/config.ini")), -4));
same('files that are left', [], glob("$home/{install-code.txt,config.part}", GLOB_BRACE));
$config = new Config("$home/app");
same('settings', ['https://example.com', '/my music/', 'es', 'production', "$home/data/library.db"], [
    $config->get('site', 'base_url'), $config->get('site', 'base_path'), $config->get('site', 'default_language'),
    $config->get('site', 'environment'), $config->get('storage', 'database'),
]);

// The website answers, and the owner is already inside the panel
$new = new App($config);
$open = static fn (string $path, array $cookies = []): Response => $new->handle(new Request(
    "/my music/$path",
    cookies: $cookies,
    headers: ['host' => 'example.com', 'accept-language' => 'en']
));
foreach (['', 'artists/', 'albums/', 'songs/', 'genres/', 'radio/', 'explore/', 'date/', 'language/', 'country/', 'personal/',
    'charts/', 'stats/', 'loved/', 'playlist/', 'search/', 'sitemap.xml'] as $path) {
    same("empty library: $path", 200, $open($path)->status);
}
$session = $done->cookies[Access::COOKIE]['value'];
same('the panel is open', true, str_contains($open('admin/agent/', [Access::COOKIE => $session])->body, 'admin/agent/?file=agent'));
same('the agent can be downloaded', 200, $open('admin/', [Access::COOKIE => $session])->status);

// An installed website cannot be installed again
$before = $everything();
same('config.ini closes the installer', [true, 404], [$config->isInstalled(), $open('install/')->status]);
same('it does not write over an installation', 503, $ask('install/', $form)->status);
rename("$home/config.ini", "$home/moved.ini");
same('nor over data without config.ini', [503, false], [$ask('install/', $form)->status, file_exists("$home/install-code.txt")]);
rename("$home/moved.ini", "$home/config.ini");
same('nothing has changed', $before, $everything());
putenv('MUSIC_STORAGE_DATABASE=/somewhere/library.db');
same('settings in the environment close it too', true, (new Config("$folder/nothing/app"))->isInstalled());
putenv('MUSIC_STORAGE_DATABASE');

// Importers of files
$csv = "$folder/library.csv";
file_put_contents($csv, "\xEF\xBB\xBFTitle;Artist;Album;Year;Length;Loved;Added_at\n"
    . "Paper Boats;The Lanterns;Harbour Lights;1998;187.5;yes;2024-01-10\n\"Slow; Tide\";The Lanterns;Harbour Lights;1998;;no;\n");
$db = database();
same('songs of a CSV file', 2, (new Importer($db))->import($csv)['songs']);
$rows = 'SELECT uid, title, year, length, loved, added_at, album_artist_tag FROM songs ORDER BY title';
$songs = $db->rows($rows);
same('fields of a CSV file', ['Paper Boats', 1998, 187.5, 1, 1704844800, 'The Lanterns'], array_slice(array_values($songs[0]), 1));
(new Importer($db))->import($csv);
same('the same file again', $songs, $db->rows($rows));
file_put_contents("$folder/lastfm.json", json_encode([['track' => [
    ['artist' => ['#text' => 'The Lanterns'], 'name' => 'Paper Boats', 'album' => ['#text' => ''], 'date' => ['uts' => '1748808000']],
    ['artist' => ['#text' => 'The Lanterns'], 'name' => 'Slow; Tide', 'album' => ['#text' => ''], '@attr' => ['nowplaying' => 'true']],
    ['artist' => ['name' => 'The Lanterns'], 'name' => 'Slow; Tide', 'date' => ['uts' => '1748808001']],
]]]));
$totals = (new Importer($db))->import("$folder/lastfm.json");
same('history of Last.fm', [2, 1, 1], [$totals['songs'], $totals['plays'], $totals['plays_matched']]);
same('loved songs of Last.fm', 1, $db->value('SELECT COUNT(*) FROM lastfm_loved'));
$refused = static function (string $name, string $content) use ($folder): bool {
    file_put_contents("$folder/$name", $content);
    $db = database();
    try {
        (new Importer($db))->import("$folder/$name");
    } catch (InvalidArgumentException | UnexpectedValueException) {
        return $db->value('SELECT COUNT(*) FROM songs') === 0;
    }
    return false;
};
same('CSV with another number of columns', true, $refused('a.csv', "title,artist,album\nPaper Boats,The Lanterns\n"));
same('CSV with an unknown field', true, $refused('b.csv', "title,artist,album,colour\na,b,c,d\n"));
same('CSV with a wrong year', true, $refused('c.csv', "title,artist,album,year\na,b,c,old\n"));
same('CSV without songs', true, $refused('d.csv', "title,artist,album\n"));
same('JSON without songs', true, $refused('e.json', '{}'));
same('a file that nobody reads', true, $refused('f.txt', 'x'));

foreach ($saved as $name => $value) {
    putenv("$name=$value");
}
