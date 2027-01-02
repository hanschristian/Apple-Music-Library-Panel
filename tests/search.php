<?php
/** Tests of the orders, the combinations and the search. run.php loads this file, which uses the functions of website.php. */
declare(strict_types=1);

use MusicLibrary\Storage\CatalogStore;
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\Order;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Storage\YearStore;
use MusicLibrary\Sync\LibraryBuilder;

$body = static fn (string $path, array $query = [], string $language = 'en'): string => visit($path, ['lang' => $language], [], $query)->body;
/** Names of the elements of the list of a page, in their order. */
$names = static function (string $path, array $query = []) use ($body): array {
    preg_match('~id="list".*~s', $body($path, $query), $list);
    preg_match_all('~<a href="/music/(?:song|album|artist)/[^"]*" title="([^"]*)"~', $list[0] ?? '', $match);
    return array_values(array_unique($match[1]));
};

// Orders
$columns = Order::COLUMNS['songs'];
same('order', 'plays-desc', (string) Order::from('plays-desc', $columns));
foreach (['plays', 'plays-up', 'id-asc', 'plays-desc; DROP', ''] as $text) {
    same("no order: $text", null, Order::from($text, $columns));
}
$order = Order::by('title', $columns);
same('another column', 'plays-desc', (string) $order->pressed('plays', $columns));
same('the same column', 'title-desc', (string) $order->pressed('title', $columns));

$lists = [
    'songs/' => 'songs', 'albums/' => 'albums', 'artists/' => 'artists', 'loved/' => 'loved',
    'playlist/moods/bossa-nova-1960s/' => 'playlist', 'genre/bossa-nova/' => 'songs', 'date/1960s/' => 'songs',
];
foreach ($lists as $path => $list) {
    $wrong = [];
    $hidden = (new MusicLibrary\Render\Layout([]))->usual(rtrim($path, '/'), 'songs')['without'] ?? [];
    foreach ($list === 'playlist' ? ['position'] : array_keys(Order::COLUMNS[$list]) as $column) {
        foreach (['asc', 'desc'] as $direction) {
            $page = $body($path, ['sort' => "$column-$direction"]);
            if (
                !str_contains($page, 'content="noindex') || !str_contains($page, 'id="list"')
                || !str_contains($page, '<link rel="canonical" href="https://example.com/music/' . $path)
                || (!in_array($list, ['albums', 'artists'], true) && !in_array($column, $hidden, true) && !str_contains($page, 'aria-sort="' . $direction . 'ending"'))
            ) {
                $wrong[] = "$column-$direction";
            }
        }
    }
    same("orders of $path", [], $wrong);
}
$up = $names('albums/', ['sort' => 'name-asc']);
same('albums by name', ['404', 'Harbour Lights'], array_values(array_intersect($up, ['404', 'Harbour Lights'])));
$years = $library->pairs('SELECT title, year FROM albums');
$sorted = array_values(array_intersect($names('albums/', ['sort' => 'year-asc']), array_keys($years)));
$byYear = array_map(static fn (string $name): int => $years[$name], $sorted);
sort($byYear);
same('albums by year', $byYear, array_map(static fn (string $name): int => $years[$name], $sorted));
same('an unknown order is the usual one', $names('albums/'), $names('albums/', ['sort' => 'id-asc']));
$page = $body('songs/page/2/', ['sort' => 'title-asc']);
same('the pages keep the order', true, str_contains($page, '?sort=title-asc'));
same('no links to other orders', 0, preg_match('~href="[^"]*\?sort=~', $body('songs/') . $body('albums/')));
same('another order is not kept', false, str_contains($body('songs/'), 'content="noindex'));

// Albums as a table, which only the owner chooses
$asTable = static function (bool $isOn) use ($library): void {
    (new MusicLibrary\Storage\SettingsStore($library))->set('blocks.albums', $isOn ? ['rows' => [
        ['size' => 'full', 'columns' => [[['block' => 'albums', 'view' => 'list']]]],
    ]] : null);
    (new MusicLibrary\Render\PageCache(getenv('MUSIC_STORAGE_CACHE')))->clear();
};
same('covers, whatever the address says', [true, false], [
    str_contains($page = $body('albums/', ['view' => 'list']), 'class="grid"'), str_contains($page, 'view=list'),
]);
$asTable(true);
$page = $body('albums/');
same('table of albums', [true, true, false, false], [
    str_contains($page, '<th scope="col">Genres</th>'), str_contains($page, 'href="/music/genre/bossa-nova/"'),
    str_contains($page, 'class="grid"'), str_contains($page, 'content="noindex'),
]);
same('it can have another order', true, str_contains($body('albums/', ['sort' => 'name-asc']), 'aria-sort="ascending"'));
$asTable(false);

// Rows of the tables of artists, songs and albums
$rows = static fn (string $path, array $query = []): int => substr_count($body($path, $query), '<tr><th scope="row">');
$set = static function (string $name, mixed $value) use ($library): void {
    (new MusicLibrary\Storage\SettingsStore($library))->set($name, $value);
    (new MusicLibrary\Render\PageCache(getenv('MUSIC_STORAGE_CACHE')))->clear();
};
$before = $rows('genre/bossa-nova/');
$set('paging.list_rows', 2);
$set('paging.gallery_items', 3);
same('rows', [2, $before], [$rows('songs/'), $rows('genre/bossa-nova/')]);
same('artists of a page', 3, preg_match('~id="artists-h".*?</section>~s', $body('artists/'), $match) ? substr_count($match[0], '<span class="title">') : 0);
$asTable(true);
same('rows of the albums', 3, $rows('albums/'));
$asTable(false);
same('as many covers as rows', 3, substr_count(explode('class="pager"', explode('id="list"', $body('albums/'))[1])[0], '<li><a '));
$set('paging.gallery_items', null);
$set('paging.list_rows', null);

// Compilations
$compilations = 'albums/compilations/';
same('only the compilations', ['Summer Tape Vol. 1'], array_values(array_intersect($names($compilations), array_keys($years))));
$library->run("UPDATE albums SET compilation = 1 WHERE title = 'Harbour Lights'");
$set('paging.list_rows', null);
same('and the ones with the mark of Music', ['Harbour Lights', 'Summer Tape Vol. 1'],
    array_values(array_intersect($names($compilations, ['sort' => 'name-asc']), array_keys($years))));
same('what it is called', true, str_contains($body('album/the-lanterns/harbour-lights/'), '<p class="kicker">Compilation</p>'));
$library->run("UPDATE albums SET compilation = 0 WHERE title = 'Harbour Lights'");
$marked = database();
(new MusicLibrary\Sync\Importer($marked))->import(package(static fn (string $kind, array $records): array => $kind !== 'songs' ? $records : array_map(
    static fn (array $r): array => $r + ($r['title'] === 'Paper Boats' && $r['album'] === 'Harbour Lights' ? ['compilation' => true] : []),
    $records
)));
same('one song with the mark is enough', ['Harbour Lights', 'Summer Tape Vol. 1'],
    array_column($marked->rows('SELECT title FROM albums WHERE compilation = 1 ORDER BY title'), 'title'));
// The address that it had before 0.24.0 is a redirect of the owner.
$set('site.redirects', ['artist/various-artists/' => 'albums/compilations/']);
$set('paging.list_rows', null);
same('only its modules', [true, false], [str_contains($body($compilations), 'All compilations'), str_contains($body($compilations), 'top_albums')]);
foreach (['artist/various-artists/', 'artist/various-artists/page/2/', 'albums/compilations'] as $path) {
    $answer = visit($path);
    same("$path moves", [301, '/music/albums/compilations/'], [$answer->status, $answer->headers['Location'] ?? null]);
}
same('its albums and songs stay', [200, 200], array_map(
    static fn (string $path): int => visit($path)->status,
    [$library->value("SELECT path FROM albums WHERE title = 'Summer Tape Vol. 1'"), (string) $library->value("SELECT path FROM songs WHERE path LIKE 'song/various-artists/%'")]
));
same('once in the map', 1, substr_count((string) gzdecode(visit('sitemap.xml', headers: ['accept-encoding' => 'gzip'])->body), '/albums/compilations/<'));

// A library from before 0.24.0
$old = new MusicLibrary\Storage\Db(':memory:');
$earlier = sys_get_temp_dir() . '/music-library-sql-' . bin2hex(random_bytes(6));
mkdir($earlier);
foreach (array_filter(glob("$root/sql/sqlite/*.sql"), static fn (string $f): bool => (int) basename($f) < 18) as $file) {
    copy($file, "$earlier/" . basename($file));
}
$old->migrate($earlier);
array_map(unlink(...), glob("$earlier/*"));
rmdir($earlier);
$old->run("INSERT INTO artists (id, key, name, sort, is_various, path) VALUES (1, 'various artists', 'Various Artists', 'various artists', 1, 'artist/various-artists/')");
$old->run("INSERT INTO albums (key, artist_id, title, sort) VALUES ('x', 1, 'X', 'x')");
$old->run("INSERT INTO urls (path, key, state) VALUES ('artist/various-artists/', 'artist:various artists', 'current')");
$old->migrate("$root/sql/sqlite");
same('its page moves with the update', ['{"artist/various-artists/":"albums/compilations/"}', 0, 'albums/compilations/', 1], [
    str_replace('\\/', '/', (string) $old->value("SELECT value FROM settings WHERE name = 'site.redirects'")),
    $old->value("SELECT count(*) FROM urls WHERE state = 'moved'"),
    $old->value('SELECT path FROM artists'), $old->value('SELECT compilation FROM albums'),
]);

// Combinations
$both = ['genre' => 'bossa-nova', 'country' => 'portugal'];
$page = $body('combine/', $both);
same('combination', [true, true], [str_contains($page, '<dt>Songs</dt><dd>3</dd>'), str_contains($page, 'content="noindex')]);
same('without anything chosen', false, str_contains($body('combine/'), 'content="noindex'));
$three = $both + ['language' => 'french'];
same('three at the same time', true, str_contains($body('combine/', $three), '<dt>Songs</dt><dd>1</dd>'));
$page = $body('combine/', ['genre' => 'bossa-nova', 'country' => 'japan']);
same('no songs', [true, false], [str_contains($page, 'No song has everything'), str_contains($page, '<div class="parts">')]);
$redirects = [
    'empty choices' => [$both + ['decade' => '', 'language' => ''], '?genre=bossa-nova&country=portugal'],
    'one more' => [$both + ['add' => 'decade:1960s'], '?genre=bossa-nova&decade=1960s&country=portugal'],
    'in place of another' => [$both + ['add' => 'country:japan'], '?genre=bossa-nova&country=japan'],
    'not in the library' => [['genre' => 'nothing'], ''],
    'a list' => [['genre' => ['x']], ''],
    'the same genre twice' => [['genre' => 'bossa-nova', 'genre2' => 'bossa-nova'], '?genre=bossa-nova'],
    'a genre out of its place' => [['genre' => '', 'genre3' => 'bossa-nova'], '?genre=bossa-nova'],
    'one more genre' => [['genre' => 'bossa-nova', 'add' => 'genre:jazz'], '?genre=bossa-nova&genre2=jazz'],
];
foreach ($redirects as $case => [$query, $to]) {
    $response = visit('combine/', [], [], $query);
    same("combination, $case", [302, "/music/combine/$to"], [$response->status, $response->headers['Location'] ?? null]);
}
// The links of a page keep what it is about
$genres = $library->rows("SELECT l.song_id, MIN(t.path) AS one, MAX(t.path) AS other FROM song_terms l JOIN terms t ON t.id = l.term_id
    WHERE t.kind = 'genre' GROUP BY l.song_id HAVING COUNT(*) > 1")[0];
[$one, $other] = [basename($genres['one']), basename($genres['other'])];
$library->run('INSERT INTO settings (name, value) VALUES (?, ?)', ['blocks.genre', json_encode(['rows' => [
    ['size' => 'full', 'columns' => [[['block' => 'header'], ['block' => 'top_genres'], ['block' => 'decades']]]],
]])]);
$page = $body("genre/$one/");
same('a genre crosses with its genres', [true, 0], [
    str_contains($page, "<button type=\"submit\" name=\"genre2\" value=\"$other\""), preg_match("~<ol class=\"bars\">.*?<a .*?</ol>~s", $page),
]);
$library->run("DELETE FROM settings WHERE name = 'blocks.genre'");
same('two genres', true, str_contains($body('combine/', ['genre' => $one, 'genre2' => $other]), 'name="genre3"'));
same('a language crosses with its decades', 1, preg_match(
    '~<input type="hidden" name="language" value="french"><p class="chips"><button type="submit" name="decade" value="\d{4}s"~',
    $body('language/french/')
));
$page = $body('genres/');
same('box of the genres', [true, true, false, false], [
    str_contains($page, 'id="mix"'), str_contains($page, 'name="genre2"'), str_contains($page, 'name="genre3"'), str_contains($page, 'content="noindex'),
]);
$page = $body('genres/', ['genre' => $one, 'genre2' => $other]);
same('box with two genres', [true, false, true], [
    str_contains($page, 'name="genre3"'), str_contains($page, 'name="genre4"'), str_contains($page, 'content="noindex'),
]);
// The year in which something was played is one more, and then only its plays count
$span = [gmmktime(0, 0, 0, 1, 1, 2020), gmmktime(0, 0, 0, 1, 1, 2021)];
$library->run("UPDATE plays SET played_at = {$span[0]} + id WHERE id = (SELECT MIN(p.id) FROM plays p JOIN heard h ON h.id = p.heard_id
    JOIN songs s ON s.id = h.song_id WHERE p.duplicate = 0 AND s.path IS NOT NULL)");
$played = $library->rows("SELECT s.id, s.year, s.plays, a.path AS artist, b.path AS album FROM plays p JOIN heard h ON h.id = p.heard_id
    JOIN songs s ON s.id = h.song_id JOIN artists a ON a.id = s.artist_id JOIN albums b ON b.id = s.album_id
    WHERE p.played_at >= ? AND p.played_at < ?", $span)[0];
$inYear = new YearStore($library, new DateTimeZone('UTC'));
$choices = [
    'heard' => ['heard' => '2020'], 'year and heard' => ['year' => (string) $played['year'], 'heard' => '2020'],
    'artist and heard' => ['artist' => Combination::slug('artist', $played['artist']), 'heard' => '2020'],
    'album and heard' => ['album' => Combination::slug('album', $played['album']), 'heard' => '2020'],
];
foreach ($choices as $case => $query) {
    $combination = Combination::from($query, new CatalogStore($library), $inYear);
    $summary = (new CatalogStore($library))->summary($combination->scope());
    same("plays of $case", [true, 1, 1, [2020 => 1]], [$combination->isClean(), $summary['songs'], $summary['plays'], $inYear->totals($combination->scope())]);
    same("page of $case", true, str_contains($body('combine/', $query), '<option value="2020" selected>2020 (1)</option>'));
}
same('a year leaves out the decade', ['year' => (string) $played['year']], Combination::from(
    ['year' => (string) $played['year'], 'decade' => '1990s'],
    new CatalogStore($library),
    $inYear
)->slugs());
same('a year without plays', [], Combination::from(['heard' => '1900'], new CatalogStore($library), $inYear)->slugs());
same('the year of listening keeps its artists', 1, preg_match(
    '~<input type="hidden" name="heard" value="2020"><ol class="bars">.*?<button type="submit" name="artist" value="' . preg_quote($choices['artist and heard']['artist']) . '"~s',
    $body('history/2020/')
));
foreach (['genre/bossa-nova/', "date/" . LibraryBuilder::decade($played['year']) . "/$played[year]/", $played['artist']] as $path) {
    $library->run('INSERT OR REPLACE INTO settings (name, value) VALUES (?, ?)', ['blocks.' . ['g' => 'genre', 'd' => 'year', 'a' => 'artist'][$path[0]], json_encode(['rows' => [
        ['size' => 'full', 'columns' => [[['block' => 'header'], ['block' => 'plays_year']]]],
    ]])]);
    same("plays by year of $path", [true, false], [str_contains($html = $body($path), '<button type="submit" name="heard" value="'), str_contains($html, 'href="/music/history/')]);
}
$library->run("DELETE FROM settings WHERE name IN ('blocks.genre', 'blocks.year', 'blocks.artist')");
same('no links to combinations', 0, preg_match('~href="[^"]*combine/\?~', $body('combine/', $both) . $body('genre/bossa-nova/')));
foreach (['es' => 'Portugal', 'ja' => 'ポルトガル'] as $language => $country) {
    same("combination in $language", true, str_contains($body('combine/', $both, $language), "Bossa Nova + $country"));
}

// Search
$index = new SearchIndex($library);
/** The first results, as kind and name. */
$found = static function (string $text, string $language = 'en') use ($index, $library): array {
    $table = ['song' => 'songs', 'album' => 'albums', 'artist' => 'artists', 'playlist' => 'playlists', 'radio' => 'stations'];
    return array_map(static function (array $result) use ($library, $table): string {
        if (!isset($table[$result['kind']])) {
            return $result['kind'];
        }
        $name = in_array($result['kind'], ['song', 'album'], true) ? 'title' : 'name';
        return "{$result['kind']}: " . $library->value(
            "SELECT $name FROM {$table[$result['kind']]} WHERE id = ?",
            [$result['id']]
        );
    }, $index->find($text, $language)['results']);
};
$library->run("UPDATE songs SET title = 'Paper Boats' WHERE path = 'song/the-lanterns/paper-boats/'");
same('the name goes first', 'artist: The Lanterns', $found('the lanterns')[0] ?? null);
same('lyrics', ['song: Paper Boats'], $found('carry away water'));
same('text of a playlist', ['playlist: Moods'], $found('same name as the folder'));
same('credits', true, in_array('song: Paper Boats', $found('ada invented'), true));
same('label', true, in_array('song: Paper Boats', $found('quay records'), true));
same('without accents', 'artist: Élodie Marchetti', $found('elodie marchetti')[0] ?? null);
same('two fields at the same time', ['song: Mar Aberto'], array_slice($found('mar aberto rua nova'), 0, 1));
same('the start of a word', true, in_array('artist: The Lanterns', $found('lanter'), true));
same('Japanese', 'song: 夜の海', $found('夜の海')[0] ?? null);
same('a country in the language of the visitor', 'country', $found('ポルトガル', 'ja')[0] ?? null);
same('nothing', [], $found('zzzz'));
same('signs', [], $found('" * ( ) : ^ -'));
same('operators are words', [], $found('zzzz OR NOT NEAR'));
same('a phrase', [true, false], [
    in_array('song: Paper Boats', $found('"on the water"'), true), in_array('song: Paper Boats', $found('"water the on"'), true),
]);
$answer = $index->find('lantrens', 'en');
same('typing mistake', ['lanterns', false], [$answer['corrected'], $answer['partial']]);
$answer = $index->find('lanterns zzzzzz', 'en');
same('some of the words', [true, true], [$answer['partial'], $answer['results'] !== []]);
same('combination', ['genre' => 'bossa-nova', 'country' => 'portugal'], $index->combination('Bossa Nova Portugal'));
same('no combination', [[], []], [$index->combination('bossa nova'), $index->combination('bossa nova zzzz')]);
$entries = $library->value('SELECT COUNT(*) FROM search_entries');
$index->refresh('library');
same('written again', [$entries, $entries], [
    $library->value('SELECT COUNT(*) FROM search_entries'), $library->value('SELECT COUNT(*) FROM search_texts'),
]);

// Its page
$page = $body('search/', ['q' => 'carry away water']);
same('the text that was found', true, str_contains($page, '<mark>'));
same('it suggests a combination', true, str_contains(
    $body('search/', ['q' => 'bossa nova portugal']),
    'href="/music/combine/?genre=bossa-nova&amp;country=portugal"'
));
same('results of a kind', [true, false], [
    str_contains($page = $body('search/', ['q' => 'lanterns', 'in' => 'song', 'page' => '9']), 'id="r-song"'),
    str_contains($page, 'id="r-artist"'),
]);
same('an unknown kind is all of them', true, str_contains($body('search/', ['q' => 'lanterns', 'in' => 'x']), 'id="r-artist"'));
$library->run("UPDATE songs SET lyrics = '<b>bold</b> tide' WHERE path = 'song/the-lanterns/slow-tide/'");
$index->refresh('library');
$page = $body('search/', ['q' => 'bold']);
same('the text is escaped', [true, false], [str_contains($page, '&lt;b&gt;'), str_contains($page, '<b>')]);
foreach (array_keys(MusicLibrary\I18n\Languages::ALL) as $language) {
    $page = $body('search/', ['q' => 'lantrens'], $language) . $body('search/', ['q' => 'bossa nova portugal'], $language)
        . $body('search/', ['q' => 'zzzz'], $language) . $body('combine/', $both, $language)
        . $body('albums/', ['sort' => 'plays-desc'], $language);
    $page = preg_replace('/(href|src|value)="[^"]*"/', '', $page);
    same("$language: texts of the search", 0, preg_match("/[>\"]((?:$sections)\.[a-z_.]+)[<\"]/", $page));
}

$file = "$folder/images/" . MusicLibrary\Render\Images::OWN . 'playlist-test.jpg';
is_dir(dirname($file)) || mkdir(dirname($file), recursive: true);
file_put_contents($file, 'image');
$library->run("UPDATE playlists SET own_image = 'playlist-test.jpg' WHERE path = 'playlist/moods-2/'");
same('the own image of a playlist', true, str_contains($body('search/', ['q' => 'same name as the folder']), 'playlist-test.'));
$playlists = $body('playlist/');
same('and in the list of playlists', true, str_contains($playlists, 'playlist-test.'));
preg_match_all('~<h2 id="folder-\d+">(?:<a href="/music/([^"]*)")?~', $playlists, $cards);
same('a card for each folder, and the playlists without one at the end', [true, ''], [in_array('playlist/moods/', $cards[1], true), end($cards[1])]);
same('each playlist is there once', 1, substr_count($playlists, 'href="/music/playlist/moods/bossa-nova-1960s/"'));
$library->run('UPDATE playlists SET own_image = NULL');
unlink($file);

// Texts of the owner
$own = new MusicLibrary\Storage\OwnStore($library);
$ids = [];
foreach (['artist/the-lanterns/' => 'artist', 'country/japan/' => 'country', 'date/1990s/' => 'decade', 'date/1960s/1961/' => 'year'] as $path => $kind) {
    $id = $ids[$kind] = $own->addText($own->key($path), 1);
    $own->writeText($id, 'es', ['title' => 'Opinión', 'html' => "<p>Una <b>maravilla</b>&nbsp;$kind</p>"], 1);
    same("a text on the page of a $kind", [[$kind], []], [
        array_column($index->find("maravilla $kind", 'es')['results'], 'kind'), $index->find('maravilla', 'en')['results'],
    ]);
}
same('the text of the owner is shown', true, str_contains($body('search/', ['q' => 'maravilla artist'], 'es'), '<mark>maravilla'));
$own->deleteText($ids['artist'], 2);
same('a removed text is not found', true, $index->find('maravilla artist', 'es')['partial']);
$own->restoreText($ids['artist']);
same('a text that comes back is found', 1, count($index->find('maravilla artist', 'es')['results']));
$library->run('DELETE FROM texts');
$index->refresh('texts');
