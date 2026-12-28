<?php
/** Tests of the recommendations. panel.php loads this file after visitors.php. */
declare(strict_types=1);

use MusicLibrary\Render\Recommendations;
use MusicLibrary\Storage\RecommendationStore;
use MusicLibrary\Storage\VoteStore;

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
foreach (['trap' => ['subject' => 'x'], 'links' => ['title' => 'www.example.com'], 'word' => ['text' => 'casino']] as $reason => $form) {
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
