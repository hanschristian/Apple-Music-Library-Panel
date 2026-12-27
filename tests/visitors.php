<?php
/** Tests of the comments and the votes of the visitors. panel.php loads this file, with the session of the panel open. */
declare(strict_types=1);

use MusicLibrary\Render\Comments;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Render\Visitors;
use MusicLibrary\Storage\CommentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\OwnStore;
use MusicLibrary\Storage\VoteStore;

/** Sends a form as the browser of an address does. */
function guest(string $path, array $form, string $address = '198.51.100.7', string $origin = 'https://example.com'): Response
{
    global $app;
    return $app->handle(new Request(
        "/music/$path",
        method: 'POST',
        form: $form,
        headers: ['host' => 'example.com', 'origin' => $origin],
        address: $address
    ));
}

$store = new CommentStore($library);
$votes = new VoteStore($library);
$visitorOf = static fn (string $address): string => Visitors::code(new Request('/', address: $address), PANEL_SECRET, time());
/** The mark of a form that was asked for some seconds ago. */
$mark = static fn (string $page, int $to = 0, int $age = 60, string $address = '198.51.100.7'): string =>
    (new Comments($store, PANEL_SECRET, $visitorOf($address), time() - $age))->mark($page === 'about/' ? 'own:1' : (new OwnStore($library))->key($page), $to);
/** Writes a comment and gives where the visitor goes, or the status when the form comes back. */
$write = static function (string $page, array $form = [], string $address = '198.51.100.7') use ($mark): string {
    $form += ['name' => 'Ada', 'email' => 'ada@example.com', 'text' => 'I love it', 'to' => '0'];
    $form += ['on' => $page, 'mark' => $mark($page, (int) $form['to'], address: $address)];
    $response = guest('comments/', $form, $address);
    return $response->headers['Location'] ?? (string) $response->status;
};
$last = static fn (): array => $library->rows('SELECT * FROM comments ORDER BY id DESC LIMIT 1')[0] ?? ['state' => null, 'reason' => null];
$artist = 'artist/the-lanterns/';
$sent = '/music/comments/?sent&on=' . rawurlencode($artist);

// The visitors
same('another code for each address', false, $visitorOf('192.0.2.1') === $visitorOf('192.0.2.2'));
same('one for each home', true, $visitorOf('2001:db8:1:2::1') === $visitorOf('2001:db8:1:2:ffff::2'));
same('another one each day', false, Visitors::code(new Request('/', address: '192.0.2.1'), PANEL_SECRET, 0)
    === Visitors::code(new Request('/', address: '192.0.2.1'), PANEL_SECRET, 86400));

// The form
$page = visit($artist)->body;
$list = $library->value('SELECT path FROM playlists WHERE path IS NOT NULL AND kind <> \'folder\' LIMIT 1');
$commented = [$artist, 'album/the-lanterns/harbour-lights/', 'song/the-lanterns/paper-boats/', 'genre/bossa-nova/', $list, 'about/'];
$others = ['', 'albums/', 'artists/', 'genres/', 'stats/', 'votes/', 'recommend/', 'date/', 'country/', 'language/', 'playlist/', 'charts/'];
$canComment = static fn (string $path): array => [substr_count(visit($path)->body, 'id="comment-on"'), visit('comments/', query: ['on' => $path])->status];
same('pages that can be commented', array_fill(0, count($commented), [1, 200]), array_map($canComment, $commented));
same('and the others', array_fill(0, count($others), [0, 404]), array_map($canComment, $others));
same('nor with what is sent', '404', $write('albums/'));
same('the form is not on them', false, str_contains($page, 'name="mark"'));
$form = visit('comments/', query: ['on' => $artist]);
same('it is given to who asks for it', [200, true, true, 'no-store'], [
    $form->status, str_contains($form->body, 'name="mark"'), str_contains($form->body, 'content="noindex'), $form->headers['Cache-Control'],
]);
same('only for a page', [404, 404], [
    visit('comments/', query: ['on' => 'nothing/'])->status, visit('comments/', query: ['on' => 'https://example.org/'])->status,
]);

// A comment
same('it is sent', $sent, $write($artist, ['text' => "I <b>love</b> it\r\n\r\n\r\n\r\nReally\u{200B}"]));
same('it waits', ['waiting', "I <b>love</b> it\n\nReally", null, 0], [$last()['state'], $last()['text'], $last()['reason'], $last()['is_owner']]);
same('the visitor knows it', true, str_contains(visit('comments/', query: ['on' => $artist, 'sent' => ''])->body, 'as soon as I have read it'));
same('nobody sees it', false, str_contains(visit($artist)->body, 'Really'));
$write($artist, ['text' => "I <b>love</b> it\n\nReally"]);
same('sent twice, it is there once', 1, array_sum($store->counts()));
$ask = static fn (array $form, string $address = '198.51.100.7'): int => (int) $write($artist, $form, $address);
same('what is missing or wrong', [422, 422, 422, 422, 422, 422, 422], [
    $ask(['name' => ' ']), $ask(['text' => "\u{200B}\n"]), $ask(['text' => str_repeat('a', Comments::TEXT + 1)]),
    $ask(['mark' => $mark($artist, age: 0)]), $ask(['mark' => $mark($artist, age: 90000)]),
    $ask(['mark' => $mark('albums/')]), $ask(['mark' => $mark($artist, address: '198.51.100.8')]),
]);
$response = guest('comments/', ['on' => $artist, 'to' => '0', 'name' => 'Ada "A"', 'text' => 'Kept', 'mark' => 'x']);
same('what was written is still there', [true, true], [str_contains($response->body, 'Ada &quot;A&quot;'), str_contains($response->body, 'Kept</textarea>')]);
same('from another website', 422, guest('comments/', [
    'on' => $artist, 'to' => '0', 'name' => 'Ada', 'email' => 'ada@example.com', 'text' => 'Hi', 'mark' => $mark($artist),
], origin: 'https://example.org')->status);
same('email and website that are missing or wrong', array_fill(0, 9, 422), [
    $ask(['email' => '']), $ask(['email' => 'ada']), $ask(['email' => str_repeat('a', 60) . '@' . str_repeat('b.', 100) . 'example.com']),
    $ask(['email' => "ada@example.com\nx"]), $ask(['url' => 'example.com']), $ask(['url' => 'javascript:alert(1)']), $ask(['url' => 'ftp://example.com']),
    $ask(['url' => 'https://user:word@example.com']), $ask(['url' => 'https://example.com/' . str_repeat('a', 300)]),
]);
same('none of them was saved', 1, array_sum($store->counts()));

// Spam
edit('comments/', ['action' => 'settings', 's' => ['comments.blocked' => "Casino\r\n\r\ncheap pills"]]);
same('blocked words', ['Casino', 'cheap pills'], $settings->get('comments.blocked'));
$suspicious = [
    'trap' => ['subject' => 'x', 'text' => 'One'], 'links' => ['text' => 'http://a.example https://b.example'],
    'code' => ['text' => 'See [url=x]this[/url]'], 'word' => ['text' => 'The best CASINO', 'url' => 'https://ada.example.com'],
];
$n = 20;
foreach ($suspicious as $reason => $written) {
    $write($artist, $written, '198.51.100.' . ++$n);
    same("spam: $reason", ['spam', $reason], [$last()['state'], $last()['reason']]);
}
$write($artist, ['text' => 'Something else'], "198.51.100.$n");
same('the same visitor again', ['spam', 'known'], [$last()['state'], $last()['reason']]);
$write($artist, ['name' => 'www.example.com', 'text' => 'Hello'], '198.51.100.30');
same('a link in the name', 'links', $last()['reason']);
$write($artist, ['text' => 'My address', 'url' => 'https://casino.example.com'], '198.51.100.32');
same('a blocked word in the website', 'word', $last()['reason']);
$write($artist, ['text' => 'It is at https://a.example/song', 'url' => 'https://ada.example.com/?a=1&b="2"'], '198.51.100.31');
same('one link is not spam', 'waiting', $last()['state']);
for ($i = 1; $i <= 6; $i++) {
    $write($artist, ['text' => "Many $i"], '198.51.100.40');
}
same('too many in an hour', [422, 'Many 6'], [$ask(['text' => 'Many 7'], '198.51.100.40'), $last()['text']]);

// The panel
$ids = $library->pairs('SELECT text, id FROM comments');
$first = $ids["I <b>love</b> it\n\nReally"];
$panel = panel('comments/')->body;
same('the panel shows them as text', [true, false], [str_contains($panel, 'I &lt;b&gt;love&lt;/b&gt; it'), str_contains($panel, '<b>love')]);
same('and how many wait', 8, $store->counts()['waiting']);
same('the email and the website are for the owner', [true, false], [
    str_contains($panel, 'ada@example.com'), str_contains($panel, 'href="https://ada.example.com'),
]);
same('spam is in another list', true, str_contains(panel('comments/?tab=removed')->body, 'The best CASINO'));
same('published', true, edit('comments/', ['action' => 'publish', 'id' => (string) $first])['ok']);
$page = visit($artist)->body;
same('it is on the page', [true, true, true], [
    str_contains($page, "id=\"comment-$first\""), str_contains($page, 'I &lt;b&gt;love&lt;/b&gt; it'), str_contains($page, '1 comment<'),
]);
same('only there', false, str_contains(visit('albums/')->body, "id=\"comment-$first\""));
edit('comments/', ['action' => 'publish', 'id' => (string) $ids['It is at https://a.example/song']]);
$page = visit($artist)->body;
same('the name has the website', true, str_contains($page, 'rel="nofollow ugc noopener" title="Website of Ada">Ada</a>'));
same('nobody sees the email', false, str_contains($page, 'ada@example.com'));
same('links are text', false, str_contains(visit($artist)->body, 'href="https://a.example'));
edit('comments/', ['action' => 'spam', 'id' => (string) $ids['Many 1']]);
edit('comments/', ['action' => 'reject', 'id' => (string) $ids['Many 2']]);
same('spam and rejected', ['spam', 'deleted'], [$store->find($ids['Many 1'])['state'], $store->find($ids['Many 2'])['state']]);
$ask(['text' => 'Many 1', 'name' => 'Bo'], '198.51.100.41');
same('the same text on that page is not saved again', false, $last()['name'] === 'Bo');
$write('genre/bossa-nova/', ['text' => 'Many 1'], '198.51.100.41');
same('nor welcome on another one', 'known', $last()['reason']);

// Answers
same('a visitor answers', $sent, $write($artist, ['text' => 'Me too', 'to' => (string) $first], '198.51.100.50'));
$reply = $last();
same('it knows whom', $first, $reply['parent_id']);
same('the panel says it', true, str_contains(panel('comments/')->body, 'Answers Ada'));
same('the owner publishes it and answers', true, edit('comments/', ['action' => 'answer', 'id' => (string) $reply['id'], 'text' => 'Thank you both'])['ok']);
same('both are under the first one', [$first, $first, 1], [$last()['parent_id'], $store->find($reply['id'])['parent_id'], $last()['is_owner']]);
same('on the page', ['Me too', 'Thank you both'], array_column($store->of((new OwnStore($library))->key($artist))[1 - 1]['replies'], 'text'));
$write($artist, ['text' => 'An answer to an answer', 'to' => (string) $reply['id'], 'mark' => $mark($artist, address: '198.51.100.51')], '198.51.100.51');
same('an answer cannot be answered', null, $last()['parent_id']);
$form = ['on' => $artist, 'to' => '0', 'name' => 'Me', 'text' => 'From the owner http://a.example http://b.example'];
$key = (new OwnStore($library))->key($artist);
$response = $app->handle(new Request(
    '/music/comments/',
    method: 'POST',
    form: $form + ['mark' => (new Comments($store, PANEL_SECRET, $visitorOf('192.0.2.1'), time()))->mark($key, 0)],
    cookies: [MusicLibrary\Panel\Access::COOKIE => $session],
    headers: ['host' => 'example.com', 'origin' => 'https://example.com'],
    address: '192.0.2.1'
));
same('the owner needs no permission', ["/music/$artist#comment-{$last()['id']}", 'published', 1], [
    $response->headers['Location'], $last()['state'], $last()['is_owner'],
]);
same('and the page changes at once', true, str_contains(visit($artist)->body, 'From the owner'));

// Search
$found = static fn (string $words): string => visit('search/', query: ['q' => $words])->body;
same('the search finds the published ones', true, str_contains($found('love really'), "/music/$artist"));
same('and not the others', false, str_contains($found('casino'), "/music/$artist"));
same('nor by the email', false, str_contains($found('ada@example.com'), "/music/$artist"));
$write('about/', ['text' => 'Zanzibar everywhere'], '198.51.100.52');
edit('comments/', ['action' => 'publish', 'id' => (string) $last()['id']]);
same('on a page of the owner', true, substr_count($found('zanzibar'), '"/music/about/"') > substr_count($found('nothingatall'), '"/music/about/"'));
edit('comments/', ['action' => 'reject', 'id' => (string) $last()['id']]);
same('until it is removed', substr_count($found('nothingatall'), '"/music/about/"'), substr_count($found('zanzibar'), '"/music/about/"'));

// Off
edit('comments/', ['action' => 'settings', 's' => ['comments.on' => '0']]);
same('off: the published ones stay, without the form', [true, false, 404], [
    str_contains(visit($artist)->body, "id=\"comment-$first\""), str_contains(visit($artist)->body, 'comment-on'),
    visit('comments/', query: ['on' => $artist])->status,
]);
edit('comments/', ['action' => 'settings', 's' => ['comments.on' => '1']]);

// What is kept
$library->run('UPDATE comments SET created_at = ?', [time() - VoteStore::MEMORY - 1]);
$library->run("UPDATE comments SET changed_at = ? WHERE text = 'Many 1'", [time() - 31 * 86400]);
$store->purge(time());
same('nobody knows who wrote', 0, $library->value('SELECT COUNT(*) FROM comments WHERE visitor IS NOT NULL'));
same('old spam is deleted', null, $store->find($ids['Many 1']));
edit('comments/', ['action' => 'empty']);
same('the bin is emptied', 0, $store->counts()['removed']);

// Votes
$boats = 'a0000000-0000-4000-8000-000000000001';
$tide = 'a0000000-0000-4000-8000-000000000002';
$vote = static fn (string $song, string $address = '198.51.100.7', array $more = []): string => explode('/votes/', guest('votes/', ['song' => $song] + $more, $address)->headers['Location'])[1];
same('a vote', '?vote=done', $vote($boats));
same('once a day', '?vote=again', $vote($boats));
same('another visitor', '?vote=done&q=paper%20boats', $vote($boats, '198.51.100.8', ['q' => 'paper boats']));
same('and another song', '?vote=done', $vote($tide));
same('a song that is not there', '?vote=none', $vote('x'));
same('a vote from another website', '/music/votes/?vote=none', guest('votes/', ['song' => $tide], '198.51.100.9', 'https://example.org')->headers['Location']);
$catalog = new MusicLibrary\Storage\CatalogStore($library);
$waiting = static fn (): array => array_column($votes->waiting($catalog, 10), 'value', 'uid');
same('the most voted first', [$boats => 2, $tide => 1], $waiting());
same('the page says them', [true, true], [
    str_contains(visit('votes/')->body, 'aria-label="Vote for Paper Boats (2 votes)"'), str_contains(visit('votes/', query: ['vote' => 'done'])->body, 'Your vote counts'),
]);
same('songs are found to vote for them', true, str_contains(visit('votes/', query: ['q' => 'paper'])->body, $boats));
same('the page of a song has the button', true, str_contains(visit('song/the-lanterns/paper-boats/')->body, "value=\"$boats\""));
$songs = array_column($library->rows('SELECT uid FROM songs WHERE path IS NOT NULL'), 'uid');
for ($i = 0; $i < 20; $i++) {
    $library->run('INSERT INTO votes (song_uid, visitor, created_at) VALUES (?, ?, ?)', ["x$i", $visitorOf('198.51.100.60'), time()]);
}
same('votes of a day', '?vote=many', $vote($boats, '198.51.100.60'));
$library->run("DELETE FROM votes WHERE song_uid LIKE 'x%'");

// Their playlist
$playlist = static fn (): array => array_column($library->rows(
    "SELECT s.uid FROM playlist_items i JOIN playlists p ON p.id = i.playlist_id JOIN songs s ON s.id = i.song_id
     WHERE p.uid = 'web:most-voted' ORDER BY i.position"
), 'uid');
same('the playlist is made', true, edit('votes/', ['action' => 'voted_playlist', 'name' => 'Voted', 'most' => '10'])['ok']);
same('with the songs in their order', [$boats, $tide], $playlist());
$agentStore = new MusicLibrary\Storage\AgentStore($library);
$inMusic = $agentStore->lists();
same('for Music', [['web:most-voted', null, 'Voted', null, [$boats, $tide]]], array_map(
    static fn (array $l): array => [$l['uid'], $l['pid'], $l['name'], $l['folder'], $l['songs']],
    $inMusic
));
$agentStore->setList('web:most-voted', 'C0000000000000AA');
same('its ID changes nothing', $agentStore::mark($inMusic), $agentStore::mark($agentStore->lists()));
$import();
same('an import keeps it', [$boats, $tide], $playlist());
same('its form of rules sends to the votes', true, str_contains(panel('playlists/?id=web:most-voted')->body, 'admin/votes/"'));
edit('playlists/?id=web:most-voted', ['action' => 'save', 'name' => 'Voted songs']);
same('a new name keeps the songs', [$boats, $tide], $playlist());
edit('votes/', ['action' => 'voted_playlist', 'name' => 'Voted', 'most' => '1']);
same('made again', [$boats], $playlist());

// Played after the vote
$heard = $library->value('SELECT h.id FROM heard h JOIN songs s ON s.id = h.song_id WHERE s.uid = ?', [$boats]);
$library->run('UPDATE votes SET created_at = created_at - 100');
$library->run("INSERT INTO plays (played_at, heard_id, source) VALUES (?, ?, 'lastfm')", [time() - 50, $heard]);
same('it does not wait any more', [[$tide => 1], [$boats]], [$waiting(), array_column($votes->played($catalog, 10), 'uid')]);
same('and the page says that it was listened to', true, str_contains(visit('votes/')->body, 'Listened to thanks to you'));
$library->run("DELETE FROM plays WHERE played_at = ? AND heard_id = ?", [$library->value('SELECT MAX(played_at) FROM plays'), $heard]);
edit('votes/', ['action' => 'forget', 'id' => $tide]);
same('the owner removes the votes of a song', false, isset($waiting()[$tide]));
$library->run('UPDATE votes SET created_at = ?', [time() - VoteStore::MEMORY - 1]);
$votes->purge(time());
same('nobody knows who voted', 0, $library->value('SELECT COUNT(*) FROM votes WHERE visitor IS NOT NULL'));
edit('votes/', ['action' => 'forget', 'id' => $boats]);
same('without votes there is no playlist', false, edit('votes/', ['action' => 'voted_playlist', 'name' => 'Voted', 'most' => '1'])['ok']);
edit('playlists/?id=web:most-voted', ['action' => 'delete']);
edit('votes/', ['action' => 'settings', 's' => ['votes.on' => '0']]);
same('off', ['?vote=none', false], [$vote($boats), str_contains(visit('song/the-lanterns/paper-boats/')->body, 'name="song"')]);
edit('votes/', ['action' => 'settings', 's' => ['votes.on' => '1']]);

// The blocks that were saved before 0.20.0 get the new ones
$before = new Db(':memory:');
$until = "$folder/before";
mkdir($until);
foreach (glob("$root/sql/sqlite/*.sql") as $file) {
    if (basename($file) < '014') {
        copy($file, "$until/" . basename($file));
    }
}
$before->migrate($until);
$rows = static fn (string ...$blocks): string => json_encode(['rows' => [['size' => 'full', 'columns' => [array_map(static fn (string $b): array => ['block' => $b], $blocks)]]]]);
foreach (['home' => $rows('header'), 'song' => $rows('cover', 'header'), 'albums' => '{"left":[],"right":[{"block":"header"}]}', 'songs' => $rows('header', 'table'), 'own' => $rows('content')] as $type => $value) {
    $before->run('INSERT INTO settings (name, value) VALUES (?, ?)', ["blocks.$type", $value]);
}
$before->run('INSERT INTO settings (name, value) VALUES (?, ?)', ['layouts.album.left', '[{"block":"cover","enabled":true}]']);
$before->migrate("$root/sql/sqlite");
$after = new MusicLibrary\Render\Layout((new MusicLibrary\Storage\SettingsStore($before))->all());
$names = static fn (string $type): array => array_map(
    static fn (array $row): array => array_column(array_merge(...$row['columns']), 'block'),
    $after->arrangement($type)
);
same('saved home page', [['header'], ['votes']], $names('home'));
same('saved song page', [['cover', 'react', 'vote', 'header'], ['comments']], $names('song'));
same('saved album page, before 0.11.0', ['cover', 'react'], array_slice($names('album')[0], 0, 2));
same('saved in the older format', ['header'], array_merge(...$names('albums')));
same('comments leave the pages that have none, and nothing else changes', [
    '{"rows":[{"size":"full","columns":[[{"block":"header"},{"block":"table"}]]}]}', '{"left":[],"right":[{"block":"header"}]}', [['content'], ['comments']],
], [
    $before->value("SELECT value FROM settings WHERE name = 'blocks.songs'"), $before->value("SELECT value FROM settings WHERE name = 'blocks.albums'"), $names('own'),
]);
