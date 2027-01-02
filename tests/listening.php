<?php
/** Tests of the songs of the Mac on the website. panel.php loads this file after songs.php, with the session of the panel open. */
declare(strict_types=1);

use MusicLibrary\Render\Listening;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\ListenStore;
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
