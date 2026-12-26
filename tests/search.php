<?php
/** Tests of the orders, the combinations and the search. run.php loads this file, which uses the functions of website.php. */
declare(strict_types=1);

use MusicLibrary\Storage\Order;
use MusicLibrary\Storage\SearchIndex;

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
    foreach ($list === 'playlist' ? ['position'] : array_keys(Order::COLUMNS[$list]) as $column) {
        foreach (['asc', 'desc'] as $direction) {
            $page = $body($path, ['sort' => "$column-$direction"]);
            if (
                !str_contains($page, 'content="noindex') || !str_contains($page, 'id="list"')
                || !str_contains($page, '<link rel="canonical" href="https://example.com/music/' . $path)
                || ($list !== 'albums' && !str_contains($page, 'aria-sort="' . $direction . 'ending"'))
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

// Combinations
$both = ['genre' => 'bossa-nova', 'country' => 'portugal'];
$page = $body('combine/', $both);
same('combination', [true, true], [str_contains($page, '<dt>Songs</dt><dd>3</dd>'), str_contains($page, 'content="noindex')]);
same('without anything chosen', false, str_contains($body('combine/'), 'content="noindex'));
$three = $both + ['language' => 'french'];
same('three at the same time', true, str_contains($body('combine/', $three), '<dt>Songs</dt><dd>1</dd>'));
$page = $body('combine/', ['genre' => 'bossa-nova', 'country' => 'japan']);
same('no songs', [true, false], [str_contains($page, 'No song has everything'), str_contains($page, '<div class="duo">')]);
$redirects = [
    'empty choices' => [$both + ['decade' => '', 'language' => ''], '?genre=bossa-nova&country=portugal'],
    'one more' => [$both + ['add' => 'decade:1960s'], '?genre=bossa-nova&decade=1960s&country=portugal'],
    'in place of another' => [$both + ['add' => 'country:japan'], '?genre=bossa-nova&country=japan'],
    'not in the library' => [['genre' => 'nothing'], ''],
    'a list' => [['genre' => ['x']], ''],
];
foreach ($redirects as $case => [$query, $to]) {
    $response = visit('combine/', [], [], $query);
    same("combination, $case", [302, "/music/combine/$to"], [$response->status, $response->headers['Location'] ?? null]);
}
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
same('the own image of a playlist', true, str_contains($body('search/', ['q' => 'same name as the folder']), 'playlist-test.jpg'));
$library->run('UPDATE playlists SET own_image = NULL');
unlink($file);

// Texts of the owner
$own = new MusicLibrary\Storage\OwnStore($library);
$ids = [];
foreach (['artist/the-lanterns/' => 'artist', 'country/japan/' => 'country', 'date/1990s/' => 'decade', 'date/1960s/1961/' => 'year'] as $path => $kind) {
    $id = $ids[$kind] = $own->addText($own->key($path), 'right', '', 1);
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
