<?php
/** Tests of the recommendations, the reactions and the comparisons. panel.php loads this file after visitors.php. */
declare(strict_types=1);

use MusicLibrary\Render\Comparison;
use MusicLibrary\Render\Lastfm;
use MusicLibrary\Render\Recommendations;
use MusicLibrary\Storage\ComparisonStore;
use MusicLibrary\Storage\ReactionStore;
use MusicLibrary\Storage\RecommendationStore;
use MusicLibrary\Storage\VoteStore;
use MusicLibrary\Storage\YearStore;

// Recommendations
$recommended = new RecommendationStore($library);
$token = static fn (string $address, int $age = 60): string => (new Recommendations($recommended, PANEL_SECRET, $visitorOf($address), time() - $age))->mark();
$recommend = static function (array $form, string $address = '198.51.100.70') use ($token): string {
    $response = guest('recommend/', $form + ['title' => 'New Song', 'artist' => 'Somebody', 'text' => '', 'mark' => $token($address)], $address);
    return $response->headers['Location'] ?? (string) $response->status;
};
$newest = static fn (): array => $library->rows('SELECT * FROM recommendations ORDER BY id DESC LIMIT 1')[0] ?? [];
same('the page gives the form only when it is asked for', [false, true, 'no-store'], [
    str_contains(visit('recommend/')->body, 'name="mark"'), str_contains(visit('recommend/', query: ['write' => ''])->body, 'name="mark"'),
    visit('recommend/', query: ['write' => ''])->headers['Cache-Control'],
]);
same('a recommendation', '/music/recommend/?sent', $recommend(['text' => 'The <i>best</i> one']));
same('it waits', ['waiting', false], [$newest()['state'], str_contains(visit('recommend/')->body, 'New Song')]);
same('the visitor knows it', true, str_contains(visit('recommend/', query: ['sent' => ''])->body, 'Thank you for your recommendation'));
$recommend(['title' => 'NEW SONG!', 'artist' => 'somebody']);
same('the same song is there once', 1, array_sum($recommended->counts()));
same('what is missing or wrong', array_fill(0, 5, '422'), [
    $recommend(['title' => ' ']), $recommend(['artist' => '']), $recommend(['text' => str_repeat('a', Recommendations::TEXT + 1)]),
    $recommend(['mark' => $token('198.51.100.70', 0)]), $recommend(['mark' => $token('198.51.100.71')]),
]);
same('from another website', 422, guest('recommend/', ['title' => 'A', 'artist' => 'B', 'mark' => $token('198.51.100.70')], '198.51.100.70', 'https://example.org')->status);
foreach (['trap' => ['website' => 'x'], 'links' => ['title' => 'www.example.com'], 'word' => ['text' => 'casino']] as $reason => $form) {
    $recommend($form + ['title' => "Spam $reason"], '198.51.100.' . (80 + strlen($reason)));
    same("spam: $reason", ['spam', $reason], [$newest()['state'], $newest()['reason']]);
}
$recommend(['title' => 'Paper boats', 'artist' => 'The Lanterns'], '198.51.100.72');
$boatsAsked = $newest()['id'];
for ($i = 1; $i <= 6; $i++) {
    $recommend(['title' => "Many $i"], '198.51.100.73');
}
same('too many in an hour', '422', $recommend(['title' => 'Many 7'], '198.51.100.73'));
$first = $library->value("SELECT id FROM recommendations WHERE title = 'New Song'");
same('the panel shows them as text', [true, false], [
    str_contains(panel('recommendations/')->body, 'The &lt;i&gt;best&lt;/i&gt; one'), str_contains(panel('recommendations/')->body, '<i>best'),
]);
same('spam is in another list', true, str_contains(panel('recommendations/?tab=removed')->body, 'Spam trap'));
same('accepted', [true, true], [
    edit('recommendations/', ['action' => 'accept', 'id' => (string) $first])['ok'], edit('recommendations/', ['action' => 'accept', 'id' => (string) $boatsAsked])['ok'],
]);
$page = visit('recommend/')->body;
same('they are on the page', [true, true], [str_contains($page, 'New Song'), str_contains($page, 'The &lt;i&gt;best&lt;/i&gt; one')]);
same('with a link when the song is in the library', 1, substr_count($page, 'In my library'));
same('and to its page', true, str_contains($page, '/music/song/the-lanterns/paper-boats/'));
edit('recommendations/', ['action' => 'reject', 'id' => (string) $first]);
same('rejected', false, str_contains(visit('recommend/')->body, 'New Song'));
$library->run('UPDATE recommendations SET created_at = ?', [time() - VoteStore::MEMORY - 1]);
$recommended->purge(time());
same('nobody knows who recommended', 0, $library->value('SELECT COUNT(*) FROM recommendations WHERE visitor IS NOT NULL'));
edit('recommendations/', ['action' => 'empty']);
same('the bin is emptied', 0, $recommended->counts()['removed']);
edit('recommendations/', ['action' => 'settings', 's' => ['recommend.on' => '0']]);
same('off: the accepted ones stay, without the form', [true, false, 404], [
    str_contains(visit('recommend/')->body, 'Paper Boats'), str_contains(visit('recommend/')->body, 'name="write"'),
    visit('recommend/', query: ['write' => ''])->status,
]);
edit('recommendations/', ['action' => 'settings', 's' => ['recommend.on' => '1']]);

// Reactions
$song = 'song/the-lanterns/paper-boats/';
$album = 'album/the-lanterns/harbour-lights/';
$react = static fn (string $on, string $kind, string $address = '198.51.100.7', string $origin = 'https://example.com'): string =>
    guest('react/', ['on' => $on, 'kind' => $kind], $address, $origin)->headers['Location'] ?? 'none';
visit($song);
same('a reaction', "/music/$song?reacted=done#react", $react($song, 'love'));
same('the page that was in the cache has it', true, str_contains(visit($song)->body, 'aria-label="I love it (1 reaction)"'));
same('once a day', "/music/$song?reacted=again#react", $react($song, 'love'));
same('another kind, and another visitor', [true, true], [str_contains($react($song, 'dance'), 'done'), str_contains($react($song, 'love', '198.51.100.8'), 'done')]);
same('an album too', [true, true], [str_contains($react($album, 'moved'), 'done'), str_contains(visit($album)->body, 'aria-label="It moves me (1 reaction)"')]);
$page = visit($song, query: ['reacted' => 'done'])->body;
same('the page thanks for it', [true, true, true], [
    str_contains($page, 'I love it (2 reactions)'), str_contains($page, 'Thank you for your reaction.'), str_contains($page, 'content="noindex'),
]);
same('a kind that is not there', "/music/$song?reacted=none#react", $react($song, 'hate'));
same('from another website', "/music/$song?reacted=none#react", $react($song, 'moved', origin: 'https://example.org'));
same('only songs and albums', 'none', $react('albums/', 'love'));
for ($i = 0; $i < 60; $i++) {
    $library->run('INSERT INTO reactions (page, kind, visitor, created_at) VALUES (?, ?, ?, ?)', ["x$i", 'love', $visitorOf('198.51.100.60'), time()]);
}
same('reactions of a day', "/music/$song?reacted=many#react", $react($song, 'love', '198.51.100.60'));
$library->run('UPDATE reactions SET created_at = ?', [time() - VoteStore::MEMORY - 1]);
(new ReactionStore($library))->purge(time());
same('nobody knows who reacted', 0, $library->value('SELECT COUNT(*) FROM reactions WHERE visitor IS NOT NULL'));
edit('votes/', ['action' => 'settings', 's' => ['reactions.on' => '0']]);
same('off', ['none', false], [$react($song, 'love'), str_contains(visit($song)->body, 'id="react"')]);
edit('votes/', ['action' => 'settings', 's' => ['reactions.on' => '1']]);

// The answers of Last.fm
same('artists of an account', ['Ada' => 5, '1975' => 2], Lastfm::read(json_encode(['topartists' => ['artist' => [
    ['name' => 'Ada', 'playcount' => '5'], ['name' => '1975', 'playcount' => '2'], ['name' => 'Nobody', 'playcount' => '0'],
]]])));
same('only one artist', ['Ada' => 5], Lastfm::read('{"topartists":{"artist":{"name":"Ada","playcount":"5"}}}'));
same('problems', ['user', 'private', 'down', 'down', 'empty'], [
    Lastfm::read('{"error":6,"message":""}'), Lastfm::read('{"error":17}'), Lastfm::read('{"error":29}'), Lastfm::read('<html>'),
    Lastfm::read('{"topartists":{"artist":[]}}'),
]);
same('names of accounts', [true, false, false], [Lastfm::isUser('Some_one-1'), Lastfm::isUser('a b'), Lastfm::isUser('a&method=x')]);

// Comparisons
$compare = static fn (string $user, string $address = '198.51.100.7', string $origin = 'https://example.com') => guest('compare/', ['user' => $user], $address, $origin);
same('without a key there is no page', [404, 404, false], [visit('compare/')->status, $compare('someone')->status, str_contains(visit('votes/')->body, '/music/compare/')]);
putenv('MUSIC_LASTFM_API_KEY=key-of-the-tests');
$page = visit('compare/');
same('with it there is', [200, true, true], [$page->status, str_contains($page->body, 'name="user"'), str_contains(visit('votes/')->body, '/music/compare/')]);
$years = new YearStore($library, new DateTimeZone('UTC'));
$mine = [];
foreach ($years->artists() as $artists) {
    foreach ($artists as $key => $plays) {
        $mine[$years->artist($key)['artist']] = ($mine[$years->artist($key)['artist']] ?? 0) + $plays;
    }
}
same('the same plays', 1.0, round(Comparison::between($years, array_map(static fn (int $n): int => $n * 3, $mine))['affinity'], 6));
$nobody = Comparison::between($years, ['Nobody Knows' => 9, 'Various Artists' => 100]);
same('nothing in common', [0.0, 0, ['Nobody Knows']], [$nobody['affinity'], $nobody['total'], array_column($nobody['for_me'], 'artist')]);
$some = Comparison::between($years, ['the lanterns' => 10, 'Nobody Knows' => 9]);
same('one in common', [true, ['The Lanterns'], 10], [$some['affinity'] > 0 && $some['affinity'] < 1, array_column($some['common'], 'artist'), $some['common'][0]['yours']]);
same('the visitor could discover the others', false, in_array('The Lanterns', array_column($some['for_you'], 'artist'), true));
// The answer is there already, so Last.fm is not asked.
$comparisons = new ComparisonStore($library);
$comparisons->add('x', Comparison::account('Some_One', PANEL_SECRET, time()), ['The Lanterns' => 10, 'Nobody <Knows>' => 9], time());
$response = $compare('some_one');
same('the page of a comparison', [200, 'no-store', true, true, true], [
    $response->status, $response->headers['Cache-Control'], str_contains($response->body, '1 artist in common'),
    str_contains($response->body, 'Nobody &lt;Knows&gt;'), str_contains($response->body, 'content="noindex'),
]);
same('the name of the account is not saved', false, stripos(json_encode($library->rows('SELECT * FROM comparisons')), 'some_one'));
same('a name that cannot be', [422, true], [$compare('a b')->status, str_contains($compare('a b')->body, 'no user with that name')]);
same('from another website', 422, $compare('some_one', origin: 'https://example.org')->status);
for ($i = 0; $i < 9; $i++) {
    $comparisons->add($visitorOf('198.51.100.7'), 'x', null, time());
}
same('too many in an hour', true, str_contains($compare('some_one')->body, 'too many comparisons'));
$comparisons->purge(time() + 3600);
same('nothing is kept', 0, $library->value('SELECT COUNT(*) FROM comparisons'));
putenv('MUSIC_LASTFM_API_KEY');
