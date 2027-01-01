<?php
/** Tests of the corrections of songs. panel.php loads this file, with its session open. */
declare(strict_types=1);

// The stations that were changed before
$library->run('DELETE FROM orders');

use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Sync\Genres;

$orders = new OrderStore($library);
/** @return array<string, mixed> the song as it is on the website */
$song = static fn (string $uid): array => $library->rows('SELECT * FROM songs WHERE uid = ?', [$uid])[0];
$uid = static fn (int $n): string => sprintf('a0000000-0000-4000-8000-%012x', $n);
/** Fills in the form of a page, as a browser without JavaScript does. */
$correct = static function (string $path, array $form): MusicLibrary\Render\Response {
    preg_match('/name="seen" value="(\w+)"/', panel($path)->body, $match);
    return panel($path, ['action' => 'correct', 'token' => token(), 'seen' => $match[1] ?? ''] + $form);
};
$lastBatch = static fn (): int => $library->value('SELECT MAX(batch) FROM orders');
$edit = static fn (int ...$n): string => 'songs/?edit=chosen&' . http_build_query([
    'songs' => array_map(static fn (int $n): int => $song($uid($n))['id'], $n),
]);
$answer = static function (?array $old = null) use ($orders): void {
    foreach ($orders->waiting(100) as $order) {
        $orders->answer($order['id'], $old, null, 9);
    }
};

// List
same('songs of an album', 3, substr_count(panel('songs/?of=album/the-lanterns/harbour-lights/')->body, 'name="songs[]"'));
same('words in any order', 2, substr_count(panel('songs/?q=tide+LANTERNS')->body, 'name="songs[]"'));
same('songs without a year', 1, substr_count(panel('songs/?missing=year')->body, 'name="songs[]"'));
same('songs of a combination', 1, substr_count(panel('songs/?of=' . rawurlencode('combine/?genre=ambient&decade=1990s'))->body, 'name="songs[]"'));
// The links of the list are the ones that a browser follows
preg_match_all('~href="/music/admin/(songs/\?[^"]*edit=(?:chosen|all)[^"]*)"~', panel('songs/?q=lanterns&missing=lyrics')->body, $links);
same('there are links to edit', true, count($links[1]) > 1);
same('each one opens its songs', [], array_filter(
    $links[1],
    static fn (string $link): bool => !str_contains(panel(html_entity_decode($link))->body, 'name="seen"')
));
same('a page that is not there', 404, panel('songs/?of=album/nobody/nothing/')->status);

// The bar of the owner leads to the songs of the page
$link = static function (string $path, array $query = []): ?int {
    preg_match('~href="/music/admin/(songs/\?of=[^"]+)"~', owner($path, $query)->body, $match);
    return $match ? substr_count(panel(html_entity_decode($match[1]))->body, 'name="songs[]"') : null;
};
same('links to the songs of a page', [3, 1, 1, null], [
    $link('album/the-lanterns/harbour-lights/'), $link('combine/', ['genre' => 'ambient', 'decade' => '1990s']),
    $link('genre/ambient/'), $link('stats/'),
]);

// One song
$one = 'songs/?of=song/the-lanterns/paper-boats/';
same('the same title in another album is another page', $song($uid(1))['path'], 'song/the-lanterns/paper-boats/');
$history = static fn (int $n): array => $library->rows('SELECT id FROM heard WHERE song_id = (SELECT id FROM songs WHERE uid = ?) ORDER BY id', [$uid($n)]);
$heard = $history(2);
same('it has plays', true, $heard !== []);
$before = $song($uid(2));
$response = $correct($edit(2), ['all' => ['title' => 'Fast Tide', 'genre' => 'Bossa Nova', 'year' => '1999', 'loved' => '1']]);
same('one song is corrected', 303, $response->status);
same('the website has it', ['Fast Tide', 'Bossa Nova', 1999], [$song($uid(2))['title'], $song($uid(2))['genre_tag'], $song($uid(2))['year']]);
same('its page', 200, visit((string) $song($uid(2))['path'])->status);
same('the old page leads to it', [301, true], [
    visit($before['path'])->status, str_ends_with(visit($before['path'])->headers['Location'], $song($uid(2))['path']),
]);
same('its plays stay', $heard, $history(2));
same('one order', ['waiting' => 1, 'failed' => 0], $orders->counts());
$import();
same('after an import of the old tags', 'Fast Tide', $song($uid(2))['title']);
same('its plays stay after it', $heard, $history(2));
$waiting = $orders->waiting(9)[0];
$changed = (array) $waiting['values'];
ksort($changed);
same('only what changes is asked', ['genre' => 'Bossa Nova', 'title' => 'Fast Tide', 'year' => 1999], array_diff_key($changed, ['loved' => 0]));
same('wrong year', [422, true], [$correct($edit(2), ['all' => ['year' => '99']])->status, $song($uid(2))['year'] === 1999]);
same('a song needs a title', 422, $correct($edit(2), ['all' => ['title' => ' ']])->status);
same('nothing new', 303, $correct($edit(2), ['all' => ['title' => 'Fast Tide']])->status);
same('no order without changes', 1, $orders->counts()['waiting']);
same('an old page', false, edit($edit(2), ['action' => 'correct', 'seen' => 'x', 'all' => ['title' => 'x']])['ok']);

// Undo, before and after the Mac does it
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
same('undone before the Mac', [$before['title'], $before['path'], 0], [$song($uid(2))['title'], $song($uid(2))['path'], $orders->counts()['waiting']]);
same('its first page again', 200, visit($before['path'])->status);
$correct($edit(2), ['all' => ['title' => 'Fast Tide']]);
$orders->answer($orders->waiting(1)[0]['id'], null, ['code' => 'no_file', 'message' => ''], 8);
same('a failure', ['waiting' => 0, 'failed' => 1], $orders->counts());
$import();
same('it stays on the website', 'Fast Tide', $song($uid(2))['title']);
edit('songs/?tab=changes', ['action' => 'retry', 'batch' => (string) $lastBatch()]);
$answer(['title' => 'SLOW TIDE']);
same('done', ['waiting' => 0, 'failed' => 0], $orders->counts());
$import();
same('then the file has the last word', 'Slow Tide', $song($uid(2))['title']);
same('its plays stay at the end', $heard, $history(2));

// It failed after writing in the file: to undo it, the Mac has to write the old values
$correct($edit(2), ['all' => ['title' => 'Fast Tide']]);
$orders->answer($orders->waiting(1)[0]['id'], ['title' => 'Slow Tide'], ['code' => 'music', 'message' => ''], 8);
edit('songs/?tab=changes', ['action' => 'retry', 'batch' => (string) $lastBatch()]);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
same('what failed in the middle is undone', ['Slow Tide', ['title' => 'Slow Tide'], 0], [
    $song($uid(2))['title'], (array) $orders->waiting(1)[0]['values'], $orders->counts()['failed'],
]);
$answer();

// A song that is renamed twice, and only the first is undone
$correct($edit(2), ['all' => ['title' => 'One', 'year' => '1990']]);
$first_batch = $lastBatch();
$answer();
$correct($edit(2), ['all' => ['title' => 'Two']]);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $first_batch]);
same('the later correction stays', ['Two', $before['year']], [$song($uid(2))['title'], $song($uid(2))['year']]);
$correct($edit(2), ['all' => ['title' => $before['title']]]);
$answer();
$import();

// Many songs: a whole album has another name
$album = static fn (string $path): ?array => $library->rows('SELECT * FROM albums WHERE path = ?', [$path])[0] ?? null;
$was = $album('album/the-lanterns/harbour-lights/');
$path = 'songs/?edit=all&of=album/the-lanterns/harbour-lights/';
same('the form of many songs', 200, panel($path)->status);
$response = $correct($path, ['all' => ['album' => 'Harbor Lights', 'genre' => ''], 'row' => [
    $song($uid(1))['id'] => ['title' => 'Paper Ships', 'track' => '9'],
]]);
same('many songs', [303, 3], [$response->status, $orders->counts()['waiting']]);
$now = $album('album/the-lanterns/harbor-lights/');
same('the album is the same one', $was['id'], $now['id'] ?? null);
same('one of them has more changes', ['Paper Ships', 9], [$song($uid(1))['title'], $song($uid(1))['track']]);
same('the old address of the album', 301, visit('album/the-lanterns/harbour-lights/')->status);
same('the old address in the panel', 200, panel('songs/?of=album/the-lanterns/harbour-lights/')->status);
$import();
same('the album after an import', $was['id'], $album('album/the-lanterns/harbor-lights/')['id'] ?? null);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
same('the album has its name back', $was['id'], $album('album/the-lanterns/harbour-lights/')['id'] ?? null);
same('and its address', 200, visit('album/the-lanterns/harbour-lights/')->status);

// On the page of a song, an album or an artist. The form is the one that a browser would send: all of its fields.
/** @return array{action: string, form: array<string, mixed>}|null */
$formOn = static function (string $path): ?array {
    $html = owner($path, ['edit' => ''])->body;
    if (!preg_match('~<details class="card own song-tags".*?<form[^>]* action="/music/admin/([^"]+)"[^>]*>(.*?)</form>~s', $html, $match)) {
        return null;
    }
    $page = new DOMDocument();
    @$page->loadHTML('<?xml encoding="utf-8"?>' . $match[2]);
    $pairs = [];
    foreach ((new DOMXPath($page))->query('//input|//select|//textarea') as $field) {
        if ($field->getAttribute('type') === 'checkbox') {
            continue;
        }
        $value = $field->getAttribute('value');
        if ($field->nodeName === 'textarea') {
            $value = preg_replace('/^\n/', '', $field->textContent);
        } elseif ($field->nodeName === 'select') {
            $chosen = (new DOMXPath($page))->query('.//option[@selected]', $field)[0] ?? $field->getElementsByTagName('option')[0];
            $value = $chosen->getAttribute('value');
        }
        $pairs[] = rawurlencode($field->getAttribute('name')) . '=' . rawurlencode($value);
    }
    parse_str(implode('&', $pairs), $form);
    return ['action' => html_entity_decode($match[1]), 'form' => $form];
};
$send = static function (string $path, array $new) use ($formOn): MusicLibrary\Render\Response {
    ['action' => $action, 'form' => $form] = $formOn($path);
    return panel($action, array_replace_recursive($form, $new));
};
$answer();
$import();
$pages = ['song' => 'song/the-lanterns/paper-boats/', 'album' => 'album/the-lanterns/harbour-lights/', 'artist' => 'artist/the-lanterns/'];
same('the fields are on the three pages', ['song' => true, 'album' => true, 'artist' => true], array_map(static fn (string $p): bool => $formOn($p) !== null, $pages));
same('and not on the others', [null, null], [$formOn('genre/ambient/'), $formOn('songs/')]);
same('nobody else has them', [false, false], array_map(
    static fn (string $p): bool => str_contains(visit($p, query: ['edit' => ''])->body, 'song-tags'), [$pages['song'], $pages['artist']]
));
same('nor without editing', false, str_contains(owner($pages['song'])->body, 'song-tags'));
same('a visitor cannot send them', [false, 0], [
    visit('admin/songs/', [], [], ['of' => $pages['song']])->status === 303, $orders->counts()['waiting'],
]);
same('how many songs change', [true, true], [
    str_contains(owner($pages['album'], ['edit' => ''])->body, '>Save in 3 songs</button>'),
    str_contains(owner($pages['artist'], ['edit' => ''])->body, '>Save in 5 songs</button>'),
]);
foreach ($pages as $kind => $place) {
    $response = $send($place, []);
    same("sent as it was: $kind", [303, "/music/$place?edit#song-tags", 0], [$response->status, $response->headers['Location'], $orders->counts()['waiting']]);
}
$before = $song($uid(1));
$response = $send($pages['song'], ['all' => ['genre' => 'Bossa Nova', 'language' => 'Portuguese', 'loved' => $before['loved'] ? '0' : '1']]);
same('a song, on its page', ['Bossa Nova', 'Portuguese', $before['loved'] ? 0 : 1, 1], [
    $song($uid(1))['genre_tag'], $song($uid(1))['language_tag'], $song($uid(1))['loved'], $orders->counts()['waiting'],
]);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
same('it is undone as the others', $before['genre_tag'], $song($uid(1))['genre_tag']);
$response = $send($pages['song'], ['all' => ['title' => 'Paper Ships']]);
same('with another name, it goes to its new page', '/music/' . $song($uid(1))['path'] . '?edit#song-tags', $response->headers['Location']);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
$response = $send($pages['song'], ['all' => ['year' => '99']]);
same('what is wrong is said in the panel, and nothing is lost', [422, true, true, 0], [
    $response->status, str_contains($response->body, 'value="99"'), str_contains($response->body, 'name="site" value="1"'), $orders->counts()['waiting'],
]);
$library->run('UPDATE songs SET bpm = 0 WHERE uid = ?', [$uid(1)]);
same('a value out of the limits that was there', 303, $send($pages['song'], ['all' => ['genre' => 'Ambient']])->status);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
$library->run('UPDATE songs SET bpm = ? WHERE uid = ?', [$before['bpm'], $uid(1)]);
$send($pages['album'], ['all' => ['label' => 'Pier Records'], 'row' => [$before['id'] => ['track' => '8']]]);
same('an album', [3, 8], [
    (int) $library->value("SELECT COUNT(*) FROM songs WHERE label = 'Pier Records'"), $song($uid(1))['track'],
]);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);

// The country is of the artist, and only on the website
$country = static fn (string $path): ?string => $library->value('SELECT t.name FROM artists a JOIN terms t ON t.id = a.country_id WHERE a.path = ?', [$path]) ?: null;
$first_country = $country($pages['artist']);
same('the country of a song is the one of its artist', [303, 'Japan', 0], [
    $send($pages['song'], ['country' => 'Japan'])->status, $country($pages['artist']), $orders->counts()['waiting'],
]);
same('a country that does not exist', [422, 'Japan'], [$send($pages['album'], ['country' => 'Nowhere'])->status, $country($pages['artist'])]);
$artist_id = $library->value('SELECT id FROM artists WHERE path = ?', [$pages['artist']]);
$rename = static fn (string $path, string $name): MusicLibrary\Render\Response => $send($path, ['all' => ['artist' => $name, 'album_artist' => $name]]);
$response = $rename($pages['artist'], 'The Lamps');
$named = $library->value('SELECT path FROM artists WHERE id = ?', [$artist_id]);
same('an artist with another name', "/music/$named?edit#song-tags", $response->headers['Location']);
same('keeps the country', 'Japan', $country((string) $named));
$import();
same('its old address leads to it, also later', [301, "/music/$named"], [visit($pages['artist'])->status, visit($pages['artist'])->headers['Location'] ?? null]);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
same('and has the first name back', ['Japan', $artist_id], [$country($pages['artist']), $library->value('SELECT id FROM artists WHERE path = ?', [$pages['artist']])]);
$send($pages['artist'], ['country' => '']);
same('without one, the one that was found', $first_country, $country($pages['artist']));
same('nothing waits', 0, $orders->counts()['waiting']);

// Texts of strangers
$correct($edit(2), ['all' => ['comments' => '<script>alert(1)</script>']]);
same('texts are written as texts', false, str_contains(panel($edit(2))->body . panel('songs/?tab=changes')->body, '<script>alert'));
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);

// Playlists
$response = panel('songs/?edit=all&of=artist/the-lanterns/', ['action' => 'playlist', 'name' => 'Lanterns', 'token' => token()]);
same('playlist', [303, 'playlist'], [$response->status, $orders->waiting(9)[0]['kind']]);
same('its songs', 5, count(((array) $orders->waiting(9)[0]['values'])['songs']));
$answer(['pid' => 'P1']);
edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
same('its removal', ['playlist-removal', 'P1'], [$orders->waiting(9)[0]['kind'], ((array) $orders->waiting(9)[0]['values'])['pid']]);

// Every page in every language, with orders of every kind and state
$correct($edit(1, 3), ['all' => ['genre' => 'Jazz']]);
$orders->answer($orders->waiting(9)[1]['id'], null, ['code' => 'read_only', 'message' => ''], 8);
$wrong = [];
foreach (array_keys(MusicLibrary\I18n\Languages::ALL) as $language) {
    foreach (['songs/', 'songs/?tab=changes', 'songs/?missing=genre', $edit(1), $edit(1, 2), $path, $one] as $page) {
        $response = panel($page, cookies: ['lang' => $language]);
        $text = preg_replace('/(href|src|value|name|for|id)="[^"]*"/', '', $response->body);
        if ($response->status !== 200 || preg_match('/[>"\s]panel\.(?!css)[a-z_.-]+/', $text)) {
            $wrong[] = "$language $page: $response->status";
        }
    }
}
same('pages of the corrections', [], $wrong);
foreach ($library->rows("SELECT DISTINCT batch FROM orders WHERE state IN ('waiting', 'failed') ORDER BY batch DESC") as $row) {
    edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $row['batch']]);
}
$import();

// Genres that are written in several ways
$new = Genres::replacements([
    'Synth-Pop' => 26, 'Synth Pop' => 3, 'Synth-pop' => 1, 'G-Funk' => 9, 'GFunk' => 1, 'R&B' => 5, 'Dance-Pop' => 1,
    'Dance pop' => 1, 'DancePop' => 2, 'Latin Pop' => 1, 'lo-fi' => 1, 'Lo-Fi' => 4, 'Electronic (Dance-pop)' => 7, 'Hip–Hop' => 2,
]);
ksort($new);
same('which genre stays', [
    'Dance-Pop' => 'DancePop', 'Electronic (Dance-pop)' => 'Electronic (Dance pop)', 'G-Funk' => 'GFunk', 'Hip–Hop' => 'Hip Hop',
    'Lo-Fi' => 'Lo Fi', 'Synth-Pop' => 'Synth Pop', 'Synth-pop' => 'Synth Pop', 'lo-fi' => 'Lo Fi',
], $new);
same('nothing is left to do', [], Genres::replacements(array_fill_keys(array_values($new), 1)));
$library->run('DELETE FROM orders');
$tags = $library->pairs('SELECT uid, genre_tag FROM songs');
$library->run('UPDATE songs SET genre_tag = NULL');
$library->run("UPDATE songs SET genre_tag = 'Pop/ Italo-Disco/ Italo Disco' WHERE uid = ?", [$uid(1)]);
$library->run("UPDATE songs SET genre_tag = 'Italo Disco' WHERE uid = ?", [$uid(2)]);
$library->run("UPDATE songs SET genre_tag = 'Hip-Hop' WHERE uid = ?", [$uid(3)]);
same('what would change is shown', true, str_contains(panel('names/')->body, 'Italo-Disco → Italo Disco'));
same('nothing changes until it is asked for', 0, $orders->counts()['waiting']);
same('they are corrected', true, edit('names/', ['action' => 'genres', 'automatic' => '1'])['ok']);
same('each genre once, and none with a hyphen', ['Pop/ Italo Disco', 'Italo Disco', 'Hip Hop'], [
    $song($uid(1))['genre_tag'], $song($uid(2))['genre_tag'], $song($uid(3))['genre_tag'],
]);
same('the Mac is asked for them', [[$uid(1), ['genre' => 'Pop/ Italo Disco']], [$uid(3), ['genre' => 'Hip Hop']]], array_map(
    static fn (array $o): array => [$o['uid'], (array) $o['values']],
    $orders->waiting(9)
));
$send = static function (string $genre) use ($library, $uid): void {
    $record = ['id' => $uid(2), 'title' => 'Slow Tide', 'artist' => 'The Lanterns', 'album_artist' => 'The Lanterns', 'album' => 'Harbour Lights'];
    $folder = package(static fn (string $kind, array $records): array => $kind === 'songs' ? [$record + ['genre' => $genre]] : []);
    (new MusicLibrary\Sync\Importer($library))->update(MusicLibrary\Sync\Sources::open($folder));
};
$send('Italo-disco');
same('also what the Mac sends later', ['Italo Disco', 3], [$song($uid(2))['genre_tag'], $orders->counts()['waiting']]);
$answer();
edit('names/', ['action' => 'genres', 'automatic' => '0']);
$send('Italo-disco');
same('until it is turned off', ['Italo-disco', 0], [$song($uid(2))['genre_tag'], $orders->counts()['waiting']]);
foreach ($tags as $id => $tag) {
    $library->run('UPDATE songs SET genre_tag = ? WHERE uid = ?', [$tag, $id]);
}
$import();
