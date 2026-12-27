<?php
/** Tests of what changes in the playlists, folders and stations of Music. panel.php loads this file, after songs.php. */
declare(strict_types=1);

$list = static fn (string $uid): array => $library->rows('SELECT * FROM playlists WHERE uid = ?', [$uid])[0];
[$moods, $manual, $smart] = ['C000000000000001', 'C000000000000002', 'C000000000000003'];
$waiting = static fn (): array => array_map(
    static fn (array $order): array => [$order['kind'], $order['uid'], (array) $order['values']],
    $orders->waiting(100)
);
$agentStore = new MusicLibrary\Storage\AgentStore($library);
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
same('only what Music has', [['station', $station['uid'], ['name' => 'Harbour Radio']]], $waiting());
$answer(['name' => $station['name']]);
$undo();
same('station undone', [$station['name'], 'Aveiro'], array_values($library->rows('SELECT name, city FROM stations WHERE uid = ?', [$station['uid']])[0]));
$answer([]);
edit("radios/?id=$station[uid]", ['action' => 'save', 'city' => $station['city']]);

// A playlist of rules in Music
$mark = $agentStore::mark($agentStore->lists());
edit('playlists/?id=new', [
    'action' => 'create', 'name' => 'Old Songs', 'in_music' => '1', 'parent_uid' => $moods, 'rules' => ['year_to' => '1990', 'sort' => 'year'],
]);
$inMusic = $agentStore->lists();
same('playlist for Music', ['web:old-songs', null, 'Old Songs', $moods], [$inMusic[0]['uid'], $inMusic[0]['pid'], $inMusic[0]['name'], $inMusic[0]['folder']]);
same('with its songs in order', array_column($library->rows(
    "SELECT s.uid FROM playlist_items i JOIN songs s ON s.id = i.song_id JOIN playlists p ON p.id = i.playlist_id
     WHERE p.uid = 'web:old-songs' ORDER BY i.position"
), 'uid'), $inMusic[0]['songs']);
$agentStore->setList('web:old-songs', 'C0000000000000AA');
same('its ID changes nothing', $agentStore::mark($inMusic), $agentStore::mark($agentStore->lists()));
edit('playlists/?id=web:old-songs', ['action' => 'save', 'in_music' => '0']);
same('not in Music any more', $mark, $agentStore::mark($agentStore->lists()));
edit('playlists/?id=web:old-songs', ['action' => 'delete']);
