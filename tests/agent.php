<?php
/** Tests of the API of the agent. run.php loads this file, which uses its functions. */
declare(strict_types=1);

use MusicLibrary\Render\Listening;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\OwnStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Sync\Api;
use MusicLibrary\Sync\ImageFiles;
use MusicLibrary\Sync\Importer;
use MusicLibrary\Sync\Token;

$agentDb = database();
(new Importer($agentDb))->import("$root/sample");
$agentStore = new AgentStore($agentDb);
$agentToken = new Token($agentStore, str_repeat('s', 32));
$agentImages = "$folder/agent-images";
$agentTime = time();

/** @return array<string, mixed> the answer of the API, and its status */
function agent(string $address, array|string|null $body = null, ?string $token = null): array
{
    global $agentDb, $agentStore, $agentToken, $agentImages, $agentTime, $folder;
    [$path, $query] = explode('?', $address, 2) + ['', ''];
    parse_str($query, $query);
    $api = new Api($agentDb, $agentToken, new ImageFiles($agentImages, $agentStore, new OwnStore($agentDb)), "$folder/agent-cache", new Listening($agentDb, [], "", "", $agentTime), $agentTime);
    // The errors that are expected are not written.
    $log = ini_set('error_log', '/dev/null');
    $response = $api->handle(new Request(
        "/music/api/$path",
        $query,
        $body === null ? 'GET' : 'POST',
        headers: ['x-agent-token' => $token ?? $agentToken->value()],
        body: is_array($body) ? json_encode($body) : $body ?? ''
    ), $path);
    ini_set('error_log', (string) $log);
    return ['status' => $response->status] + json_decode($response->body, true);
}

/** Sends records and commits them. @param array<string, list<array<string, mixed>>> $records by kind */
function send(array $records, array $removed = [], ?int $parts = null): array
{
    $sync = bin2hex(random_bytes(8));
    $part = 0;
    foreach ($records as $kind => $items) {
        $lines = implode("\n", array_map(json_encode(...), $items));
        agent("batch?sync=$sync&part=$part&kind=$kind", gzencode($lines));
        $part++;
    }
    return agent('commit', ['sync' => $sync, 'parts' => $parts ?? $part, 'removed' => $removed]);
}

function picture(int $size, string $type, int $colour): string
{
    $image = imagecreatetruecolor($size, $size);
    imagefill($image, 0, 0, $colour);
    ob_start();
    $type === 'webp' ? imagewebp($image) : imagejpeg($image);
    return (string) ob_get_clean();
}

$samples = [];
foreach (['songs', 'playlists', 'stations'] as $kind) {
    foreach (file("$root/sample/$kind.jsonl", FILE_IGNORE_NEW_LINES) as $line) {
        $record = json_decode($line, true);
        $samples[$kind][$record['id']] = $record;
    }
}
$boats = 'a0000000-0000-4000-8000-000000000001';

// Token
same('agent without token', 401, agent('state', token: '')['status']);
same('agent before any token', 401, agent('state', token: 'x')['status']);
$old = $agentToken->value();
same('agent with token', [200, false, []], array_values(array_intersect_key(agent('state?version=0.5.0'), ['status' => 0, 'paused' => 0, 'jobs' => 0])));
$agentToken->replace();
same('old token', 401, agent('state', token: $old)['status']);
same('new token', 200, agent('state')['status']);
same('website address of the API', 401, visit('api/state')->status);
same('unknown address of the API', 404, agent('nothing')['status']);

// What the website has
$manifest = agent('manifest');
same('songs of the manifest', 17, count($manifest['songs']));
same('a song of a package has not been sent', [null, $samples['songs'][$boats]['persistent_id']], $manifest['songs'][$boats]);
same('playlists of the panel are not of the agent', false, isset($manifest['playlists']['web:bossa-nova-1960s']));
same('stations of the panel are not of the agent', false, isset($manifest['stations']['web-night-bus']));

// The whole library is sent, and nothing changes
$before = contents($agentDb);
$records = [];
foreach ($samples as $kind => $items) {
    foreach ($items as $id => $record) {
        if (array_key_exists($id, $manifest[$kind])) {
            $records[$kind][] = $record + ['sent' => "hash of $id"];
        }
    }
}
$answer = send($records);
same('first load', 200, $answer['status']);
same('the revision changes', false, $answer['revision'] === $manifest['revision']);
$manifest = agent('manifest');
same('what was sent is remembered', "hash of $boats", $manifest['songs'][$boats][0]);
$clean = static function (array $contents): array {
    unset($contents['agent_batches']);
    foreach (['songs', 'playlists', 'stations'] as $table) {
        $contents[$table] = array_map(static fn (array $r): array => array_diff_key($r, ['sent' => 0]), $contents[$table]);
    }
    usort($contents['playlist_items'], static fn (array $a, array $b): int => array_values($a) <=> array_values($b));
    return $contents;
};
foreach ($clean($before) as $table => $rows) {
    same("the same library: $table", $rows, $clean(contents($agentDb))[$table]);
}

// Only what changed
$song = ['title' => 'Paper Ships', 'sent' => 'new'] + $samples['songs'][$boats];
$leaves = array_keys(array_filter($samples['songs'], static fn (array $s): bool => $s['album'] === 'Live at the Pier'));
same('changes', 200, send(['songs' => [$song]], ['songs' => $leaves])['status']);
same('songs after the changes', 17 - count($leaves), $agentDb->value('SELECT COUNT(*) FROM songs WHERE path IS NOT NULL'));
same('renamed by the agent', 'song/the-lanterns/paper-ships/', $agentDb->value('SELECT path FROM songs WHERE uid = ?', [$boats]));
same('foreign keys after the changes', [], $agentDb->rows('PRAGMA foreign_key_check'));
$before = contents($agentDb);
same('batches are missing', 409, send(['songs' => [$song]], parts: 2)['status']);
same('a wrong record', 422, send(['songs' => [['id' => 'x', 'title' => 'x']]])['status']);
same('every song leaves', 422, send([], ['songs' => array_keys($samples['songs'])])['status']);
same('a kind that is not of the agent', 422, agent('batch?sync=0123456789abcdef&part=0&kind=settings', gzencode('{}'))['status']);
same('what is not gzip', 422, agent('batch?sync=0123456789abcdef&part=0&kind=songs', 'x')['status']);
unset($before['agent_batches']);
same('nothing changes with an error', $before, array_diff_key(contents($agentDb), ['agent_batches' => 0]));
send(['songs' => [$samples['songs'][$boats]]]);

// What was written in the panel stays
$station = 'B000000000000001';
send(['stations' => [['id' => $station, 'name' => 'Name in Music', 'stream' => 'https://example.com/new.mp3', 'sent' => 'x']]]);
same('station', ['Name in Music', 'https://example.com/new.mp3', 'Porto'], array_values(
    $agentDb->rows('SELECT name, stream, city FROM stations WHERE uid = ?', [$station])[0]
));
$heard = static fn (): array => array_values($agentDb->rows(
    'SELECT play_count, last_played_at, (SELECT SUM(seconds) FROM station_time t WHERE t.station = s.uid) FROM stations s WHERE uid = ?',
    [$station]
)[0]);
same('an agent that does not count the stations changes nothing', [12, 1766000000, null], $heard());
send(['stations' => [['id' => $station, 'name' => 'Name in Music', 'stream' => 'https://example.com/new.mp3', 'play_count' => 13, 'last_played_at' => 1766100000, 'sent' => 'y']]]);
$counted = [$agentDb->value('SELECT COUNT(*) FROM plays'), $agentDb->value('SELECT SUM(play_count) FROM songs')];
$revision = agent('manifest')['revision'];
$time = ['station' => $station, 'stream' => '', 'at' => 1766100000, 'seconds' => 600];
send(['station-time' => [$time]]);
// The same row again, when it has grown and when it arrives late.
send(['station-time' => [['seconds' => 5400] + $time, ['station' => 'unknown', 'stream' => 'https://example.com/new.mp3', 'at' => 1766200000, 'seconds' => 60]]]);
send(['station-time' => [$time, ['station' => 'unknown', 'stream' => 'https://example.com/other', 'at' => 1766300000, 'seconds' => 60]]]);
same('plays and time of a station', [13, 1766100000, 5460], $heard());
same('the songs do not change', $counted, [$agentDb->value('SELECT COUNT(*) FROM plays'), $agentDb->value('SELECT SUM(play_count) FROM songs')]);
same('the time of the stations changes nothing of the library', $revision, agent('manifest')['revision']);
$isLoved = static fn (): int => $agentDb->value('SELECT loved FROM stations WHERE uid = ?', [$station]);
$record = ['id' => $station, 'name' => 'Name in Music', 'stream' => 'https://example.com/new.mp3'];
send(['stations' => [$record + ['loved' => true]]]);
send(['stations' => [$record]]);
same('an agent that does not know of loved stations changes none', 1, $isLoved());
(new MusicLibrary\Storage\OrderStore($agentDb))->loveStation($station, false, $agentTime);
send(['stations' => [$record + ['loved' => true]]]);
same('the website goes first until Music has it', 0, $isLoved());
$agentDb->run('DELETE FROM orders');
send(['stations' => [$record + ['loved' => true]]]);
send(['stations' => [$record + ['loved' => false]]]);
same('loved or not, as Music says', 0, $isLoved());
send(['playlists' => [['id' => 'P1', 'kind' => 'manual', 'name' => 'New one', 'items' => [$boats], 'sent' => 'x']]]);
same('new playlist', 1, $agentDb->value("SELECT COUNT(*) FROM playlist_items i JOIN playlists p ON p.id = i.playlist_id WHERE p.uid = 'P1'"));
same('other playlists stay', 4 + 1, $agentDb->value('SELECT COUNT(*) FROM playlists WHERE path IS NOT NULL'));
send([], ['playlists' => ['P1', 'web:bossa-nova-1960s']]);
same('only playlists of Music leave', 4, $agentDb->value('SELECT COUNT(*) FROM playlists WHERE path IS NOT NULL'));

// Plays
$play = ['at' => $agentTime - 100, 'artist' => 'The Lanterns', 'title' => 'Paper Boats', 'source' => 'music', 'song' => $boats];
$plays = $agentDb->value('SELECT COUNT(*) FROM plays');
send(['plays' => [$play]]);
send(['plays' => [$play]]);
same('a play counts once', $plays + 1, $agentDb->value('SELECT COUNT(*) FROM plays'));

// Covers
send(['songs' => [['cover_hash' => 'c1', 'has_cover' => true] + $samples['songs'][$boats]]]);
$work = agent('work?task=covers&limit=10')['items'];
same('missing cover', [[$boats, 'c1']], array_map(static fn (array $w): array => [$w['song'], $w['hash']], $work));
$album = $work[0]['album'];
$path = "$agentImages/" . $agentDb->value('SELECT path FROM albums WHERE id = ?', [$album]);
same('not a cover', 422, agent("image?album=$album&hash=c1&size=600", '<?php')['status']);
same('a cover that is too large', 422, agent("image?album=$album&hash=c1&size=300", picture(600, 'jpg', 1))['status']);
agent("image?album=$album&hash=c1&size=600", picture(600, 'jpg', 1));
same('the last size is missing', 1, count(agent('work?task=covers&limit=10')['items']));
agent("image?album=$album&hash=c1&size=300", picture(300, 'jpg', 1));
same('cover', [true, true, []], [is_file($path . 'cover.jpg'), is_file($path . 'cover-600.jpg'), agent('work?task=covers&limit=10')['items']]);
agent('report', ['kind' => 'sync', 'state' => 'done', 'detail' => ['songs' => 1]]);
$list = "$agentImages/" . $agentDb->value("SELECT path FROM playlists WHERE uid = 'C000000000000002'");
same('image of a playlist', true, is_file($list . 'cover.jpg'));
$rename = array_map(
    static fn (array $s): array => ['album' => 'Harbour Nights'] + $s,
    array_values(array_filter($samples['songs'], static fn (array $s): bool => $s['album'] === $samples['songs'][$boats]['album']))
);
$covered = static fn (array $songs, ?string $hash): array => array_map(
    static fn (array $s): array => ['cover_hash' => $s['id'] === $boats ? $hash : null, 'has_cover' => $s['id'] === $boats && $hash !== null] + $s,
    $songs
);
send(['songs' => $covered($rename, 'c1')]);
$moved = "$agentImages/" . $agentDb->value("SELECT path FROM albums WHERE title = 'Harbour Nights'");
$needed = count(agent('work?task=covers&limit=10')['items']);
same('the cover of an album with another name', true, is_file($moved . 'cover.jpg') || $needed === 1);

// Photos
$artist = 'The Lanterns';
same('missing photos', true, in_array($artist, array_column(agent('work?task=photos&limit=50')['items'], 'name'), true));
foreach ([300, 600] as $size) {
    same("photo $size", 200, agent('image?artist=' . rawurlencode($artist) . "&size=$size", picture($size, 'webp', 5))['status']);
}
send(['artists' => [['name' => $artist, 'photo' => ['source' => 'deezer'], 'photo_checked_at' => $agentTime]]]);
same('photo is not missing', false, in_array($artist, array_column(agent('work?task=photos&limit=50')['items'], 'name'), true));

// Other work
foreach (['countries', 'links', 'album-links', 'discogs'] as $task) {
    same("work: $task", 200, agent("work?task=$task&limit=5")['status']);
}
same('unknown work', 422, agent('work?task=nothing')['status']);
$link = agent('work?task=links&limit=1')['items'][0];
send(['song-links' => array_map(
    static fn (string $s): array => ['song' => $link['song'], 'service' => $s, 'checked_at' => $agentTime],
    $link['services']
)]);
same('a link is looked up once', false, $link['song'] === agent('work?task=links&limit=1')['items'][0]['song']);
$agentStore->lookAgain('links');
same('and again when asked', $link['song'], agent('work?task=links&limit=1')['items'][0]['song']);

// Countries
$stranger = agent('work?task=countries&limit=50')['items'][0]['name'];
send(['artists' => [['name' => $stranger, 'country_code' => 'GB', 'country_source' => 'musicbrainz', 'country_checked_at' => $agentTime]]]);
same('country by its code', 'United Kingdom', $agentDb->value(
    'SELECT t.name FROM artists a JOIN terms t ON t.id = a.country_id WHERE a.name = ?',
    [$stranger]
));

// Discogs
send(['songs' => array_values(array_filter($samples['songs'], static fn (array $s): bool => $s['album'] === 'Harbour Lights'))]);
$album = ['artist' => 'The Lanterns', 'title' => $samples['songs'][$boats]['album']];
$found = static fn (): array => array_values($agentDb->rows(
    "SELECT discogs_status, json_extract(discogs, '$.styles[0]') AS style, json_extract(discogs, '$.format') AS format, chosen
     FROM albums WHERE path LIKE 'album/the-lanterns/harbour-lights/'"
)[0]);
$record = ['master_id' => 5, 'original_year' => 1997, 'genres' => ['Rock'], 'styles' => ['Dream Pop'], 'format' => 'CD'];
send(['albums' => [$album + ['discogs_status' => 'auto', 'discogs' => $record]]]);
same('record of Discogs', ['auto', 'Dream Pop', 'CD', 0], $found());
send(['albums' => [$album + ['discogs_status' => 'auto', 'discogs' => ['styles' => ['Shoegaze'], 'format' => null] + $record]]]);
same('what is not read again stays', ['auto', 'Shoegaze', 'CD', 0], $found());
send(['albums' => [$album + ['discogs_status' => 'auto', 'discogs' => ['release_id' => 8] + $record]]]);
send(['albums' => [$album + ['discogs_status' => 'none', 'discogs' => null]]]);
same('the light reading keeps what the complete one found', ['auto', 'Dream Pop', 'CD', 0], $found());
$agentDb->run("UPDATE albums SET found = json_remove(found, '$.release_id') WHERE path = 'album/the-lanterns/harbour-lights/'");
$agentDb->run("UPDATE albums SET chosen = 1, discogs_status = 'manual', discogs = '{\"master_id\":9}' WHERE path LIKE 'album/the-lanterns/harbour-lights/'");
$work = array_values(array_filter(agent('work?task=discogs')['items'], static fn (array $a): bool => $a['title'] === $album['title']))[0];
same('record chosen in the panel', 9, $work['chosen_master']);
send(['albums' => [$album + ['discogs_status' => 'auto', 'discogs' => $record, 'chosen' => ['master_id' => 9, 'styles' => ['Slowcore']]]]]);
same('the choice of the panel is completed', ['manual', 'Slowcore', null, 1], $found());

// Of several records with the title of the album, the oldest one
$agentDb->run("UPDATE albums SET chosen = 0 WHERE path = 'album/the-lanterns/harbour-lights/'");
$masters = static fn (string $first, string $second): array => ['discogs-masters' => [
    ['id' => 71, 'title' => $first, 'artist' => 'The Lanterns', 'year' => 2001],
    ['id' => 72, 'title' => $second, 'artist' => 'The Lanterns', 'year' => 1997],
    ['id' => 73, 'title' => $second, 'artist' => 'The Lanterns', 'year' => null],
], 'albums' => [$album + ['discogs_status' => 'review', 'discogs' => ['candidates' => [71, 73, 72]]]]];
$matched = static fn (): array => array_values($agentDb->rows(
    "SELECT discogs_status, json_extract(discogs, '$.master_id') AS master FROM albums WHERE path = 'album/the-lanterns/harbour-lights/'"
)[0]);
send($masters('Harbour Lights (Live)', 'Harbour Lights at Night'));
same('another title is left to review', ['review', null], $matched());
send($masters('Harbour Lights', 'Harbour Lights (Deluxe Edition)'));
same('the oldest one is chosen', ['auto', 72], $matched());
$several = static function (int $year) use ($masters): array {
    $sent = $masters('Harbour Lights', 'Harbour Lights');
    foreach ($sent['discogs-masters'] as &$master) {
        $master = ['artist' => 'Various', 'year' => $year] + $master;
    }
    return $sent;
};
$year = (int) $agentDb->value("SELECT year FROM albums WHERE path = 'album/the-lanterns/harbour-lights/'");
send($several($year + 9));
same('of several artists and another year', ['review', null], $matched());
send($several($year + 1));
same('of several artists, the same year and a short title', ['review', null], $matched());

// Jobs of the panel
$agentStore->ask('discogs', $agentTime);
same('waiting job', ['discogs'], agent('state')['jobs']);
agent('report', ['kind' => 'discogs', 'state' => 'running', 'detail' => ['done' => 5, 'total' => 10]]);
same('running job', [[], 5], [agent('state')['jobs'], $agentStore->jobs()['discogs']['detail']['done']]);
same('unknown job', 422, agent('report', ['kind' => 'x', 'state' => 'done'])['status']);

// Now playing
$file = "$folder/agent-cache/nowplaying.json";
$playing = static fn (): array => json_decode((string) file_get_contents($file), true);
agent('now-playing', ['song' => ['pid' => 'A1', 'title' => 'One', 'artist' => 'X', 'album' => 'Y', 'other' => 'z']]);
same('now playing', ['playing' => true, 'ts' => $agentTime, 'since' => $agentTime, 'pid' => 'A1', 'title' => 'One', 'artist' => 'X', 'album' => 'Y', 'stream' => '', 'on_air' => ''], $playing());
agent('now-playing', ['song' => null]);
agent('now-playing', ['song' => null]);
same('last song', [false, 'One'], [$playing()['playing'], $playing()['last']['title']]);
