<?php
/** Tests of what changes in the playlists, folders and stations of Music. panel.php loads this file, after songs.php. */
declare(strict_types=1);

$list = static fn (string $uid): array => $library->rows('SELECT * FROM playlists WHERE uid = ?', [$uid])[0];
[$moods, $manual, $smart] = ['C000000000000001', 'C000000000000002', 'C000000000000003'];
$waiting = static fn (): array => array_map(
    static fn (array $order): array => [$order['kind'], $order['uid'], (array) $order['values']],
    $orders->waiting(100)
);
$answer([]);

// A playlist of Music
$old = $list($smart);
same('new name of a playlist', true, edit("playlists/?id=$smart", ['action' => 'change', 'name' => 'Small Hours'])['ok']);
same('its page moves', [200, 301], [visit('playlist/moods/small-hours/')->status, visit($old['path'])->status]);
same('the Mac is asked for it', [['list', $smart, ['name' => 'Small Hours']]], $waiting());
$import();
same('the import does not bring the old name', 'Small Hours', $list($smart)['name']);
$undo = static fn (): array => edit('songs/?tab=changes', ['action' => 'undo', 'batch' => (string) $lastBatch()]);
$undo();
same('undone before the Mac did it', ['Late Night', []], [$list($smart)['name'], $waiting()]);
edit("playlists/?id=$smart", ['action' => 'change', 'parent_uid' => '']);
same('out of its folder', [null, [['list', $smart, ['folder' => null]]]], [$list($smart)['parent_uid'], $waiting()]);
$answer(['folder' => $moods]);
$undo();
same('back into it', [$moods, [['list', $smart, ['folder' => $moods]]]], [$list($smart)['parent_uid'], $waiting()]);
$answer([]);
edit("playlists/?id=$manual", ['action' => 'change', 'description' => 'Another text']);
same('description', true, str_contains(visit($list($manual)['path'])->body, 'Another text'));
same('it goes to Music', [['list', $manual, ['description' => 'Another text']]], $waiting());
same('only one change', false, $orders->changeList($manual, ['description' => 'Another text'], 9));
same('what changed is named', true, str_contains(panel('songs/?tab=changes')->body, 'Another text'));
$undo();

// A folder
edit("playlists/?id=$moods", ['action' => 'change', 'description' => 'For the <evening>']);
same('description of a folder', true, str_contains(visit($list($moods)['path'])->body, 'For the &lt;evening&gt;'));
same('it is only on the website', [], $waiting());
same('a folder is not inside of itself', false, edit("playlists/?id=$moods", ['action' => 'change', 'parent_uid' => $moods])['ok']);
edit('playlists/', ['action' => 'folder', 'name' => 'Seasons', 'parent_uid' => $moods]);
same('new folder', [['folder', null, ['name' => 'Seasons', 'folder' => $moods]]], $waiting());
$answer(['pid' => 'C0000000000000FF']);
$undo();
same('it is taken away', [['playlist-removal', null, ['name' => 'Seasons', 'pid' => 'C0000000000000FF', 'kind' => 'folder']]], $waiting());
$answer([]);
edit("playlists/?id=$moods", ['action' => 'change', 'description' => '']);

// A radio station
$station = $library->rows("SELECT * FROM stations WHERE uid = 'B000000000000001'")[0];
edit("radios/?id=$station[uid]", ['action' => 'save', 'name' => 'Harbour Radio', 'city' => 'Aveiro']);
$comment = static fn (string $city): string => implode("\n", array_filter(["$city, $station[country]", $station['language'], $station['website']]));
same('what Music has no field for goes in the comments', [['station', $station['uid'], [
    'name' => 'Harbour Radio', 'comment' => $comment('Aveiro'),
]]], $waiting());
$answer(['name' => 'Name in Music', 'comment' => null]);
$undo();
same('station undone', [$station['name'], $station['city']], array_values($library->rows('SELECT name, city FROM stations WHERE uid = ?', [$station['uid']])[0]));
same('in Music too', [['station', $station['uid'], ['name' => $station['name'], 'comment' => $comment((string) $station['city'])]]], $waiting());
$answer([]);
edit("radios/?id=$station[uid]", ['action' => 'save', 'genre' => 'Pop, Electronic, Deep House']);
same('genres of a station as in the songs', ['genre' => 'Deep House/ Electronic/ Pop'], $waiting()[0][2]);
$undo();
same('every station in Music', true, edit('radios/', ['action' => 'copy'])['ok']);
$copied = array_column($waiting(), 2, 1);
same('all that the website has', [$station['name'], $comment((string) $station['city'])], [$copied[$station['uid']]['name'], $copied[$station['uid']]['comment']]);
same('the changes say so', 200, panel('songs/?tab=changes')->status);
$undo();
same('undoing it changes nothing', [[], $station], [$waiting(), $library->rows('SELECT * FROM stations WHERE uid = ?', [$station['uid']])[0]]);

// The address of the stream, from the link of a page
$pages = [
    'https://opml.radiotime.com/Tune.ashx?id=s123&render=json' => ['body' => '{"body":[{"url":"http://a.example/one"},{"url":"https://a.example/two.pls"}]}'],
    'https://tunein.com/someradio/' => ['body' => '<link rel="alternate" href="android-app://tunein.player/tunein/profile/s123"/>'],
    'https://a.example/two.pls' => ['body' => "[playlist]\nFile1=https://a.example/two?DIST=Site&partnertok=abc\n"],
    'https://a.example/two' => ['type' => 'audio/mpeg'],
    'https://radio.garden/api/ara/content/listen/abcd1234/channel.mp3' => ['location' => 'https://b.example/live?x=1&listening-from-radio-garden=99'],
    'https://b.example/live?x=1' => ['type' => 'audio/aac'],
    'https://streema.com/radios/Some_Radio' => ['body' => '<script type="application/json" id="__NUXT_DATA__">[{"encoded_stream_url":1},"'
        . base64_encode(gzcompress('http://c.example/live')) . '"]</script>'],
    'http://c.example/live' => ['type' => 'audio/mpeg'],
    'https://myradiobox.com/pt/radio/some-radio-7' => ['body' => '{\\"url\\":\\"https://d.example/other\\",\\"countrycode\\":\\"pt\\",\\"urlPath\\":\\"other-8\\"},'
        . '{\\"url\\":\\"https://d.example/a?b=1\\\\u0026c=2\\",\\"countrycode\\":\\"pt\\",\\"urlPath\\":\\"some-radio-7\\"}'],
    'https://d.example/a?b=1&c=2' => ['type' => 'audio/mpeg'],
];
$link = new MusicLibrary\Panel\StationLink(static fn (string $address): array => ($pages[$address] ?? ['status' => 0])
    + ['status' => 200, 'type' => 'text/html', 'body' => '', 'location' => '']);
foreach ([
    'https://tunein.com/radio/Some-Radio-s123/' => ['https://a.example/two', ''],
    'https://tunein.com/someradio/' => ['https://a.example/two', ''],
    'https://radio.garden/listen/some-radio/abcd1234' => ['https://b.example/live?x=1', ''],
    'https://streema.com/radios/Some_Radio' => [null, 'link_http'],
    'https://myradiobox.com/pt/radio/some-radio-7' => ['https://d.example/a?b=1&c=2', ''],
    'https://tunein.com/podcasts/Some-Podcast-p123/' => [null, 'link_none'],
    'https://radio.garden/visit/lisbon/xyz' => [null, 'link_none'],
] as $page => $expected) {
    same("stream of $page", $expected, array_slice($link->stream($page), 0, 2));
}
same('a stream of Radio Garden is not a page', null, $link::site('https://radio.garden/api/ara/content/listen/abcd1234/channel.mp3'));
same('another website', null, $link::site('https://nottunein.com/radio/x-s1/'));

// A playlist of rules is only on the website
edit('playlists/?id=new', [
    'action' => 'create', 'name' => 'Old Songs', 'parent_uid' => $moods, 'rules' => ['year_to' => '1990', 'sort' => 'year'],
]);
same('playlist of rules', [200, 'web'], [visit($list('web:old-songs')['path'])->status, $list('web:old-songs')['kind']]);
same('it is not for Music', [], $waiting());
edit('playlists/?id=web:old-songs', ['action' => 'delete']);
