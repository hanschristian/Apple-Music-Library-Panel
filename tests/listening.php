<?php
/** Tests of the songs of the Mac on the website. panel.php loads this file after songs.php, with the session of the panel open. */
declare(strict_types=1);

use MusicLibrary\Panel\Access;
use MusicLibrary\Render\Listening;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\ListenStore;
use MusicLibrary\Storage\PlayerStore;
use MusicLibrary\Sync\AudioFiles;

$songPath = 'song/the-lanterns/paper-boats/';
$songUid = 'a0000000-0000-4000-8000-000000000001';
$listeners = new ListenStore($library);
$cookie = static fn (string $c): array => [Listening::COOKIE => $c];
$json = static fn (Response $r): array => [$r->status, json_decode($r->body, true)['error'] ?? null];
$has = static fn (Response $r): bool => str_contains($r->body, '<audio');

// Off
panel('listeners/', ['action' => 'create', 'name' => 'Ada', 'token' => token()]);
$ada = $listeners->listeners()[0];
$adaCode = Listening::code($ada['id'], $ada['key'], PANEL_SECRET);
same('off: no access', [403, 'access'], $json(visit("audio/$songUid", $cookie($adaCode))));

// On
same('turned on in the panel', true, edit('listeners/', ['action' => 'settings', 's' => ['listen.on' => '1', 'listen.limit' => '1']])['ok']);
same('the panel shows the link', true, str_contains(panel('listeners/')->body, "https://example.com/music/listen/?code=$adaCode"));
same('a visitor has no player', false, $has(visit($songPath)));
same('nor the songs', [403, 'access'], $json(visit("audio/$songUid")));
same('the Mac is off', [503, 'away'], $json(visit("audio/$songUid", $cookie($adaCode))));
same('and the page says it', false, $has(visit($songPath, $cookie($adaCode))));
touch("$folder/cache/listen-asked");
$response = visit($songPath, $cookie($adaCode));
same('a listener has a player', true, $has($response));
same('that page is not kept', 'private, no-store', $response->headers['Cache-Control']);
same('nor does it reach the others', false, $has(visit($songPath)));
same('the owner has it too', true, $has(owner($songPath)));
same('a wrong code is nobody', false, $has(visit($songPath, $cookie(substr($adaCode, 0, -1) . (str_ends_with($adaCode, '0') ? '1' : '0')))));

// Lists
$albumPage = visit('album/the-lanterns/harbour-lights/', $cookie($adaCode), query: ['play' => '2'])->body;
same('second song of an album, which waits to be played', [1, false], [preg_match('/rel="prev"/', $albumPage), str_contains($albumPage, 'autoplay')]);
same('with the one before', 1, preg_match('/rel="prev" href="[^"]*\?play=1"/', $albumPage));
$found = visit('search/', $cookie($adaCode), query: ['q' => 'paper boats'])->body;
same('the image of a list plays the song', true, str_contains($found, '<a class="play" href="/music/song/the-lanterns/paper-boats/?play=1"'));
same('a playlist has a player', true, $has(visit(
    $library->value("SELECT path FROM playlists p WHERE kind <> 'folder' AND EXISTS (SELECT 1 FROM playlist_items i WHERE i.playlist_id = p.id AND i.song_id IS NOT NULL)"),
    $cookie($adaCode)
)));

// Songs
$files = new AudioFiles("$folder/cache");
$sound = str_repeat('0123456789', 120000);
same('the parts come in order', false, $files->add($songUid, 'mp3', 1, 2, 'x'));
same('parts', [true, true], [
    $files->add($songUid, 'mp3', 0, 2, substr($sound, 0, AudioFiles::PART)), $files->add($songUid, 'mp3', 1, 2, substr($sound, AudioFiles::PART)),
]);
$listen = static fn (string $range = ''): Response => visit("audio/$songUid", $cookie($adaCode), $range === '' ? [] : ['range' => $range]);
same('a song', [200, 'audio/mpeg', $sound], [$listen()->status, $listen()->headers['Content-Type'], file_get_contents($listen()->file)]);
$part = $listen('bytes=10-19');
same('a part of it', [206, 'bytes 10-19/1200000', [10, 19]], [$part->status, $part->headers['Content-Range'], $part->range]);
same('the end of it', [1199995, 1199999], $listen('bytes=-5')->range);
same('to the end', [1199990, 1199999], $listen('bytes=1199990-')->range);
same('after the end', 416, $listen('bytes=1200000-')->status);

// Places
$listeners->add('Bo', time());
$bo = array_column($listeners->listeners(), null, 'name')['Bo'];
$boCode = Listening::code($bo['id'], $bo['key'], PANEL_SECRET);
same('no place left', [503, 'full'], $json(visit("audio/$songUid", $cookie($boCode))));
same('the page says it', false, $has(visit($songPath, $cookie($boCode))));
same('who has a place keeps it', 200, $listen()->status);
same('the owner always has one', 200, owner("audio/$songUid")->status);
$library->run('UPDATE listening SET until = ?', [time() - 1]);
same('a place that ended is free', 200, visit("audio/$songUid", $cookie($boCode))->status);

// Plays of the owner
$heard = static fn (array $form, ?string $cookie = null): Response => visit(
    'heard/',
    [Access::COOKIE => $cookie ?? $session],
    form: array_map(strval(...), $form + ['token' => token()])
);
$counted = static fn (string $table, string $uid): array => array_values(
    $library->rows("SELECT play_count, last_played_at FROM $table WHERE uid = ?", [$uid])[0]
);
$waiting = static fn (): array => array_column((new PlayerStore($library))->waiting(9), 'uid');
$stationUid = 'B000000000000001';
$stationPath = $library->value('SELECT path FROM stations WHERE uid = ?', [$stationUid]);
[$songPlays, $stationPlays] = [$counted('songs', $songUid)[0], (int) $counted('stations', $stationUid)[0]];
$shown = $library->value('SELECT scrobbles FROM songs WHERE uid = ?', [$songUid]);
$start = time() - 600;
$isMarked = static fn (Response $r): bool => str_contains($r->body, 'data-heard') || str_contains($r->body, 'action="/music/heard/"');
same('only the players of the owner say what plays', [true, true, false, false], [
    $isMarked(owner($songPath)), $isMarked(owner($stationPath)), $isMarked(visit($songPath, $cookie($adaCode))), $isMarked(visit($stationPath)),
]);
same('a visitor and another website count nothing', [403, 403], [
    $heard(['song' => $songUid, 'at' => $start], 'x')->status, $heard(['song' => $songUid, 'at' => $start, 'token' => 'x'])->status,
]);
same('a song, once', [204, 204], [$heard(['song' => $songUid, 'at' => $start])->status, $heard(['song' => $songUid, 'at' => $start])->status]);
same('its plays', [$songPlays + 1, $start], $counted('songs', $songUid));
same('it is in the history', [$shown + 1, $start], array_values($library->rows('SELECT scrobbles, heard_at FROM songs WHERE uid = ?', [$songUid])[0]));
$growing = static fn (int $seconds): int => $heard(['station' => $stationUid, 'at' => $start, 'seconds' => $seconds])->status;
same('a station that grows', [204, 204, 204], [$growing(20), $growing(40), $growing(100)]);
same('is one play', [$stationPlays + 1, $start], $counted('stations', $stationUid));
same('and keeps the longest time', 100, $library->value('SELECT seconds FROM station_time WHERE station = ? AND at = ?', [$stationUid, $start]));
$home = static fn (): string => preg_match('~aria-labelledby="recent-played".*?</section>~s', visit('')->body, $m) ? $m[0] : '';
$library->run('UPDATE station_time SET at = ? WHERE station = ? AND at = ?', [time() - 200, $stationUid, $start]);
(new MusicLibrary\Render\PageCache("$folder/cache"))->clear();
same('a station is among what was played, once', 1, substr_count($home(), "href=\"/music/$stationPath\" title=\"Go to"));
$library->run('UPDATE station_time SET at = ? WHERE station = ? AND seconds = 100', [$start, $stationUid]);
$isLast = static fn (int $at): bool => str_contains(visit('nowplaying')->body, gmdate('Y-m-d\TH:i:s\Z', $at));
$recent = time() - 45;
$library->run('INSERT INTO station_time (station, at, seconds) VALUES (?, ?, 40)', [$stationUid, $recent]);
same('it is the last one played', [true, true], [$isLast($recent + 40), str_contains(visit('nowplaying')->body, "href=\"/music/$stationPath\"")]);
$library->run('UPDATE station_time SET seconds = 29 WHERE station = ? AND at = ?', [$stationUid, $recent]);
same('but not before it counts', false, $isLast($recent + 29));
$library->run('DELETE FROM station_time WHERE station = ? AND seconds = 29', [$stationUid]);
same('what cannot be', [422, 422, 422, 422], [
    $growing(5000), $heard(['song' => 'x', 'at' => $start])->status,
    $heard(['song' => $songUid, 'at' => time() + 9999])->status, $heard(['song' => $songUid, 'at' => 5])->status,
]);
same('they wait for the Mac', [$songUid, $stationUid], $waiting());
$imported = $library->value('SELECT imported FROM stations WHERE uid = ?', [$stationUid]);
$library->run('UPDATE stations SET imported = NULL WHERE uid = ?', [$stationUid]);
$heard(['station' => $stationUid, 'at' => $start + 200, 'seconds' => 60]);
$library->run('UPDATE stations SET imported = ? WHERE uid = ?', [$imported, $stationUid]);
same('a station that is not in Music only counts on the website', [$stationPlays + 2, [$songUid, $stationUid]], [$counted('stations', $stationUid)[0], $waiting()]);
$press = static fn (array $form): array => [$heard($form)->headers['Location'], str_contains(owner($songPath)->body, 'class="message good"')];
same('the button without a script', ["/music/$songPath", true], $press(['song' => $songUid, 'page' => "/music/$songPath"]));
same('which stays on this website', ['/music/', true], $press(['station' => $stationUid, 'minutes' => '90', 'page' => '//example.org/']));
same('with its minutes', 5400, $library->value('SELECT MAX(seconds) FROM station_time WHERE station = ?', [$stationUid]));
same('without minutes, it is not', ['/music/', false], $press(['station' => $stationUid, 'minutes' => '0', 'page' => '']));
(new PlayerStore($library))->forget(array_column((new PlayerStore($library))->waiting(9), 'id'));
same('Music has them', [], $waiting());

// The higher number of plays goes to the other one
$player = new PlayerStore($library);
$behind = static fn (int $now): array => array_column($player->behind($now), 'count', 'uid');
$wasSong = $library->rows('SELECT play_count, music_count, music_most, last_played_at, heard_at, plays FROM songs WHERE uid = ?', [$songUid])[0];
$library->run('UPDATE songs SET plays = 50, music_count = 7, heard_at = ? WHERE uid = ?', [time() - 600, $songUid]);
same('not while Music can still count it', false, isset($behind(time())[$songUid]));
same('the plays that Music does not have', 50, $behind(time() + 86400)[$songUid]);
$library->run("INSERT INTO plays_for_music (kind, uid, at) VALUES ('song', ?, 5)", [$songUid]);
same('what waits is added first', false, isset($behind(time() + 86400)[$songUid]));
$player->forget(array_column($player->waiting(9), 'id'));
$library->run('UPDATE songs SET music_most = 20 WHERE uid = ?', [$songUid]);
$said = static fn (int $count): array => array_intersect_key($player->complete('song', $songUid, ['play_count' => $count]), ['play_count' => 0, 'music_count' => 0]);
same('Music has more', ['play_count' => 29, 'music_count' => 29], $said(29));
same('Music has fewer', ['play_count' => 20, 'music_count' => 1], $said(1));
$library->run('UPDATE songs SET play_count = ?, music_count = ?, music_most = ?, last_played_at = ?, heard_at = ?, plays = ? WHERE uid = ?', [...array_values($wasSong), $songUid]);

// Only one plays: the last one that starts
$files = "$folder/cache";
@unlink("$files/nowplaying.json");
@unlink("$files/webplaying.json");
$clock = time();
$at = static fn (int $seconds): MusicLibrary\Storage\Playing => new MusicLibrary\Storage\Playing($files, $clock + $seconds);
$tune = ['pid' => 'A1', 'title' => 'One'];
$beat = static fn (array $form, ?string $cookie = null): Response => visit('playing/', [Access::COOKIE => $cookie ?? $session], form: $form + [
    'id' => 'abcdefgh1234', 'state' => 'start', 'token' => token(),
]);
same('nobody else says what plays', [403, 403], [$beat(['song' => $songUid], 'x')->status, $beat(['song' => $songUid, 'token' => 'x'])->status]);
same('nor something that is not here', [422, 422, 422], [
    $beat(['song' => 'x'])->status, $beat(['song' => $songUid, 'id' => '<'])->status, $beat(['song' => $songUid, 'state' => 'x'])->status,
]);
same('what the owner plays', [200, '{"pause":false}'], [($r = $beat(['song' => $songUid]))->status, $r->body]);
$shows = static fn (string $path): bool => str_contains($b = visit('nowplaying')->body, 'data-nowplaying="live"') && str_contains($b, "href=\"/music/$path\"");
same('is what plays now, for everybody', true, $shows($songPath));
$beat(['station' => $stationUid, 'state' => 'go']);
same('also a station', true, $shows($stationPath));
$beat(['station' => $stationUid, 'state' => 'stop']);
same('until it stops', false, $shows($stationPath));
$at(0)->setMusic($tune);
same('Music goes on when nothing plays here', false, $at(15)->setMusic($tune));
same('the website starts after Music', [false, true], [$at(20)->setWeb('a', 'song', $songUid, true), $at(30)->setMusic($tune)]);
same('which plays another song, and has to pause too', true, $at(40)->setMusic(['pid' => 'B1', 'title' => 'Two']));
$at(41)->setMusic(null);
same('it is paused', false, $at(50)->setWeb('a', 'song', $songUid, false));
same('Music starts after the website', [false, false], [$at(60)->setMusic($tune), $at(61)->isOnTheWebsite()]);
same('which has to pause', [true, null], [$at(65)->setWeb('a', 'song', $songUid, false), $at(65)->web()]);
same('another player here', [false, true, false], [
    $at(70)->setWeb('b', 'song', $songUid, true) || $at(71)->setWeb('c', 'song', $songUid, true),
    $at(75)->setWeb('b', 'song', $songUid, false), $at(76)->setWeb('c', 'song', $songUid, false),
]);
$at(77)->stopWeb('b');
same('only the one that plays stops', 'c', $at(78)->web()['id']);
same('a page that was closed without saying it', null, $at(200)->web());
$at(210)->setMusic($tune);
same('and that comes back while Music plays', true, $at(215)->setWeb('c', 'song', $songUid, false));
@unlink("$files/nowplaying.json");
@unlink("$files/webplaying.json");

// Entry
$useLink = static fn (string $c): Response => $app->handle(new Request(
    '/music/listen/', method: 'POST', form: ['code' => $c], headers: ['host' => 'example.com']
));
same('the link only shows a button', [], visit('listen/', query: ['code' => $adaCode])->cookies);
same('the button enters', [$adaCode, '/music/'], [$useLink($adaCode)->cookies[Listening::COOKIE], $useLink($adaCode)->headers['Location']]);
same('with a wrong code it does not', [[], '/music/listen/?wrong'], [$useLink('1-x')->cookies, $useLink('1-x')->headers['Location']]);
same('and it leaves', '', $useLink('')->cookies[Listening::COOKIE]);
panel('listeners/', ['action' => 'renew', 'id' => (string) $ada['id'], 'token' => token()]);
same('a new link ends the old one', 403, $listen()->status);
panel('listeners/', ['action' => 'delete', 'id' => (string) $bo['id'], 'token' => token()]);
same('and so does deleting the person', [403, ['Ada']], [visit("audio/$songUid", $cookie($boCode))->status, array_column($listeners->listeners(), 'name')]);
foreach (['', '?code=x', '?wrong'] as $query) {
    parse_str(ltrim($query, '?'), $asked);
    same("page to enter $query", 200, visit('listen/', query: $asked)->status);
}
edit('listeners/', ['action' => 'settings', 's' => ['listen.on' => '0']]);
