<?php
/**
 * Tests of the database, the import and the website, with the invented library only.
 *
 *   php tests/run.php
 */
declare(strict_types=1);

use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\UrlStore;
use MusicLibrary\Sync\Importer;
use MusicLibrary\Sync\Terms;
use MusicLibrary\Sync\Text;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$failures = $checks = 0;

function same(string $what, mixed $expected, mixed $actual): void
{
    global $failures, $checks;
    $checks++;
    if ($expected !== $actual) {
        $failures++;
        printf("FAIL %s\n  expected %s\n  got      %s\n", $what, var_export($expected, true), var_export($actual, true));
    }
}

function database(): Db
{
    $db = new Db(':memory:');
    $db->migrate(dirname(__DIR__) . '/sql/sqlite');
    return $db;
}

/** Copy of the sample library with some of its files changed. */
function package(callable $change): string
{
    $folder = sys_get_temp_dir() . '/music-library-' . bin2hex(random_bytes(6));
    mkdir($folder);
    foreach (glob(dirname(__DIR__) . '/sample/*.jsonl') as $file) {
        $records = array_map(
            static fn (string $line): array => json_decode($line, true, 64, JSON_THROW_ON_ERROR),
            file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        $records = $change(basename($file, '.jsonl'), $records);
        file_put_contents(
            $folder . '/' . basename($file),
            implode('', array_map(static fn (array $r): string => json_encode($r) . "\n", $records))
        );
    }
    register_shutdown_function(static function () use ($folder): void {
        array_map(unlink(...), glob($folder . '/*'));
        rmdir($folder);
    });
    return $folder;
}

/** @return array<string, list<array<string, mixed>>> everything but the search index, the revision and the time of the import */
function contents(Db $db): array
{
    $tables = array_column($db->rows(
        "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'search%' AND name <> 'agent'"
    ), 'name');
    $contents = [];
    foreach ($tables as $table) {
        $contents[$table] = $db->rows("SELECT * FROM $table");
    }
    $contents['settings'] = array_filter(
        $contents['settings'],
        static fn (array $row): bool => $row['name'] !== 'library.updated_at'
    );
    return $contents;
}

// Texts
same('fold', "destiny's child", Text::fold('Destiny’s  Child'));
same('fold treats dashes as spaces', Text::fold('Synth Pop'), Text::fold('Synth‑Pop'));
same('artist key ignores punctuation', Text::artistKey('C+C'), Text::artistKey('C & C'));
same('artist key ignores accents', Text::artistKey('Elodie'), Text::artistKey('ÉLODIE'));
same('slug drops the ampersand', 'contemporary-rb', Text::slug('Contemporary R&B'));
same('slug drops accents', 'cafe-oestrus-strasse', Text::slug('Café Œstrus  Straße'));
same('slug keeps Japanese', '夜の海', Text::slug('夜の海'));
same('sort key drops the article', 'lanterns', Text::sortKey('The Lanterns'));
$terms = new Terms(['genre' => ['synthpop' => 'Synth Pop']]);
same('terms', ['Synth Pop', 'Soul'], $terms->split('genre', 'Synthpop/ Soul /soul/'));
same('languages', ['Spanish', 'English'], $terms->split('language', 'spa/eng/English/und'));
same('codes of languages', ['Neapolitan', 'Danish', 'Welsh', 'Qqq'], $terms->split('language', 'nap/dan/cy/qqq'));

// Import
$db = database();
$importer = new Importer($db);
$totals = $importer->import($root . '/sample');
same('totals', [
    'songs' => 17, 'albums' => 7, 'artists' => 8, 'playlists' => 4, 'stations' => 2,
    'country' => 4, 'genre' => 9, 'grouping' => 2, 'language' => 5, 'plays' => 7, 'plays_matched' => 5,
], $totals);
same('foreign keys', [], $db->rows('PRAGMA foreign_key_check'));
same('spellings of an artist are one', 2, $db->value(
    "SELECT COUNT(*) FROM songs s JOIN artists a ON a.id = s.artist_id
     WHERE a.name = 'Élodie Marchetti' AND s.title IN ('Prologue', 'L’Heure bleue')"
));
same('year of a compilation', 1985, $db->value("SELECT year FROM albums WHERE title = 'Summer Tape Vol. 1'"));
same('original year from Discogs', 1997, $db->value("SELECT original_year FROM albums WHERE title = 'Harbour Lights'"));
same('first version keeps the address', 'Harbour Lights', $db->value(
    "SELECT a.title FROM songs s JOIN albums a ON a.id = s.album_id WHERE s.path = 'song/the-lanterns/paper-boats/'"
));
same('joint credit takes the country of its first artist', 'Portugal', $db->value(
    "SELECT t.name FROM artists a JOIN terms t ON t.id = a.country_id WHERE a.name LIKE 'Bruno Calçada &%'"
));
$byOthers = package(static function (string $name, array $records): array {
    if ($name === 'songs') {
        // An album by an artist from Japan with a song by someone whose country is not known, and nothing else from there.
        $records = array_values(array_filter($records, static fn (array $r): bool => $r['artist'] !== 'ハナコ・ミライ' && $r['album_artist'] !== 'ハナコ・ミライ'));
        $records[] = ['id' => 'a0000000-0000-4000-8000-0000000000ff', 'persistent_id' => 'A0000000000000FF', 'title' => 'By Another', 'artist' => 'Nobody Knows', 'album_artist' => 'ハナコ・ミライ', 'album' => 'Of Others'] + $records[0];
    }
    return $records;
});
$others = database();
(new Importer($others))->import($byOthers);
same('a song does not take the country of the artist of its album, who keeps it', [0, 'Japan'], [
    $others->value("SELECT COUNT(*) FROM song_terms l JOIN terms t ON t.id = l.term_id JOIN songs s ON s.id = l.song_id WHERE t.kind = 'country' AND s.title = 'By Another'"),
    $others->value("SELECT t.name FROM artists a JOIN terms t ON t.id = a.country_id WHERE a.name = 'ハナコ・ミライ'"),
]);
same('folder keeps the address', 'folder', $db->value("SELECT kind FROM playlists WHERE path = 'playlist/moods/'"));
same('rules of a playlist', ['Rhythm & Blueprint', 'Tarde de Maio'], array_column($db->rows(
    "SELECT s.title FROM playlist_items i JOIN songs s ON s.id = i.song_id JOIN playlists p ON p.id = i.playlist_id
     WHERE p.kind = 'web' ORDER BY i.position"
), 'title'));
same('hidden station has no address', null, $db->value("SELECT path FROM stations WHERE name = 'Silent FM'"));
same('play in both histories counts once', 1, $db->value('SELECT COUNT(*) FROM plays WHERE duplicate = 1'));
$urls = new UrlStore($db);
same('old address redirects', 'song/the-lanterns/slow-tide/', $urls->find('song/the-lanterns/slow-tyde/')['path']);
same('old album is archived', 'archived', $urls->find('album/the-forgotten-few/old-album/')['state']);
same('unknown address', null, $urls->find('album/nothing/'));

// Two visits write at the same time
$shared = tempnam(sys_get_temp_dir(), 'music-library-');
$first = new Db($shared);
$second = new Db($shared);
$first->run('CREATE TABLE notes (text)');
$second->run('PRAGMA busy_timeout = 0');
$first->transaction(static function () use ($first, $second): void {
    $first->rows('SELECT * FROM notes');
    try {
        $second->run("INSERT INTO notes VALUES ('second')");
        $isTurnKept = false;
    } catch (PDOException) {
        $isTurnKept = true;
    }
    same('a transaction has its turn from the start', true, $isTurnKept);
    $first->transaction(static fn () => $first->run("INSERT INTO notes VALUES ('first')"));
});
$second->run("INSERT INTO notes VALUES ('second')");
same('nobody loses what is written', ['first', 'second'], array_column($second->rows('SELECT text FROM notes'), 'text'));
array_map(unlink(...), glob("$shared*"));

// The same package again changes nothing
$before = contents($db);
$importer->import($root . '/sample');
same('second import', $before, contents($db));
$written = $db->value('SELECT total_changes()');
$importer->rebuild();
same('what is the same is not written again', $written, $db->value('SELECT total_changes()'));

// A song is renamed, an album leaves and an artist changes its name
$importer->import(package(static function (string $kind, array $records): array {
    if ($kind !== 'songs') {
        return $records;
    }
    $records = array_values(array_filter($records, static fn (array $r): bool => $r['album'] !== 'Live at the Pier'));
    foreach ($records as $i => $record) {
        if ($record['title'] === 'Paper Boats') {
            $records[$i]['title'] = 'Paper Ships';
        }
        if ($record['album'] === 'Rua Nova') {
            $records[$i]['album_artist'] = 'Bruno Calçada Trio';
        }
    }
    return $records;
}));
same('renamed song', 'song/the-lanterns/paper-ships/', $urls->find('song/the-lanterns/paper-boats/')['path']);
same('album that left', 'archived', $urls->find('album/the-lanterns/live-at-the-pier/')['state']);
same('song that left', 'archived', $urls->find('song/the-lanterns/slow-tide-live-at-the-pier/')['state']);
same('song keeps its ID', 1, $db->value(
    "SELECT COUNT(*) FROM songs WHERE title = 'Paper Ships' AND uid = 'a0000000-0000-4000-8000-000000000001'"
));
same(
    'song of a renamed artist',
    'song/bruno-calcada-trio/tarde-de-maio/',
    $urls->find('song/bruno-calcada/tarde-de-maio/')['path']
);
$missing = array_diff(array_column($before['urls'], 'path'), array_column($db->rows('SELECT path FROM urls'), 'path'));
same('no address is lost', [], $missing);

// Everything comes back
$importer->import($root . '/sample');
same('songs are back', 17, $db->value('SELECT COUNT(*) FROM songs WHERE path IS NOT NULL'));
same('address is back', 'song/the-lanterns/paper-boats/', $db->value(
    "SELECT path FROM songs WHERE uid = 'a0000000-0000-4000-8000-000000000001'"
));

// A package with an error changes nothing
$before = contents($db);
foreach (['no artist' => [['id' => 'x', 'title' => 'x']], 'no songs' => []] as $case => $songs) {
    $error = null;
    try {
        $importer->import(package(static fn (string $k, array $r): array => $k === 'songs' ? $songs : $r));
    } catch (InvalidArgumentException $exception) {
        $error = $exception::class;
    }
    same("$case: refused", InvalidArgumentException::class, $error);
    same("$case: nothing changes", $before, contents($db));
}

require __DIR__ . '/styles.php';
require __DIR__ . '/website.php';
require __DIR__ . '/search.php';
require __DIR__ . '/panel.php';
require __DIR__ . '/agent.php';
require __DIR__ . '/analytics.php';
require __DIR__ . '/backup.php';
require __DIR__ . '/transfer.php';
require __DIR__ . '/install.php';

printf("%d checks, %d failed\n", $checks, $failures);
exit($failures ? 1 : 0);
