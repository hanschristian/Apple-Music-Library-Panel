<?php
/** Tests of what is taken from one copy of the website to another one. run.php loads this file. */
declare(strict_types=1);

use MusicLibrary\Panel\Transfer;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\OwnStore;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Sync\Importer;

$copies = [];
foreach (['here', 'there'] as $name) {
    $place = "$folder/transfer-$name";
    mkdir("$place/own", recursive: true);
    $copy = new Db("$place/library.db");
    $copy->migrate("$root/sql/sqlite");
    (new Importer($copy))->import("$root/sample");
    $copies[$name] = [$copy, new SettingsStore($copy), new OwnStore($copy), new Transfer($copy, $place), $place];
}
[$hereDb, $hereSettings, $hereOwn, $here, $herePlace] = $copies['here'];
[$thereDb, $thereSettings, $thereOwn, $there, $therePlace] = $copies['there'];

$face = ['file' => 'font-own-0a.woff2', 'weight' => '400', 'range' => ''];
$hereSettings->edit('site.title', 'Mine');
$hereSettings->edit('paging.table_rows', 150);
$hereSettings->edit('blocks.home', ['rows' => []]);
$hereSettings->edit('fonts.installed', ['Own' => [$face], 'Not used' => [['file' => 'font-no.woff2']]]);
$hereSettings->edit('theme.fonts.title', 'Own');
$thereSettings->edit('site.title', 'Theirs');
$thereSettings->edit('site.icon', 'their-icon');
$hereOwn->setImage($hereOwn->key('artist/the-lanterns/'), 'abc', 1);
$hereOwn->setBackground($hereOwn->key('artist/the-lanterns/'), 'page', ['file' => 'back-a.jpg', 'author' => 'A', 'license' => '', 'source' => ''], 1);
foreach (['font-own-0a.woff2', 'abc.jpg', 'abc-300.jpg', 'abc-full.jpg', 'back-a.jpg', 'small-back-a.jpg'] as $file) {
    file_put_contents("$herePlace/own/$file", $file);
}
$hereOwn->writePage($hereOwn->addPage('about-me/', 1), 'en', ['title' => 'About me', 'html' => '<p>Hello</p>'], 1);
$playlist = $hereDb->rows("SELECT uid, path FROM playlists WHERE uid = 'C000000000000002'")[0];
$hereDb->run("UPDATE playlists SET description = 'Written here' WHERE uid = ?", [$playlist['uid']]);

$hereDb->run("UPDATE playlists SET own_image = 'chosen.jpg' WHERE uid = ?", [$playlist['uid']]);
file_put_contents("$herePlace/own/chosen.jpg", 'chosen');

$station = $hereDb->rows('SELECT * FROM stations WHERE path IS NOT NULL ORDER BY position')[0];
$radios = new LibraryStore($hereDb);
$radios->saveStation($station['uid'], json_decode($station['imported'], true), ['city' => 'Milan', 'genre' => 'House/Techno'], $station['position']);
$radios->saveStation('web-mine', null, ['name' => 'Mine', 'stream' => 'https://example.com/mine', 'enabled' => 1], 99);
$hereDb->run("UPDATE stations SET own_image = 'logo.jpg' WHERE uid = ?", [$station['uid']]);
file_put_contents("$herePlace/own/logo.jpg", 'logo');
$thereDb->run("UPDATE stations SET own_image = 'old-logo.jpg' WHERE uid = ?", [$station['uid']]);
file_put_contents("$therePlace/own/old-logo.jpg", 'old');

$names = ['station:*', "cover:{$playlist['path']}", 'site.title', 'paging.*', 'blocks.*', 'theme.*', 'image:artist/the-lanterns/', 'page:about-me/', "playlist:{$playlist['path']}"];
$here->pack($names, "$folder/taken");
$before = contents($thereDb);
$plan = $there->plan("$folder/taken");
$states = array_column($plan['changes'], 'state', 'name');
same('what was set up there is told apart', ['replaces', 'new', 'new'], [
    $states['site.title'], $states['paging.table_rows'], $states['page:about-me/'],
]);
same('a plan changes nothing', $before, contents($thereDb));

$refused = static function (callable $work): bool {
    try {
        $work();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
};
same('another code is refused', true, $refused(static fn () => $there->apply("$folder/taken", 'other', 2)));
unlink("$folder/taken/abc.jpg");
same('without a file, nothing changes', [true, $before], [
    $refused(static fn () => $there->apply("$folder/taken", $plan['code'], 2)), contents($thereDb),
]);
$here->pack($names, "$folder/taken");
same('changes made', count($plan['changes']), $there->apply("$folder/taken", $plan['code'], 2));
same('settings', ['Mine', 150, ['rows' => []], 'Own', 'their-icon'], array_map(
    $thereSettings->get(...),
    ['site.title', 'paging.table_rows', 'blocks.home', 'theme.fonts.title', 'site.icon']
));
same('only the font in use', ['Own' => [$face]], $thereSettings->get('fonts.installed'));
same('images', [true, true, 'abc', 'A'], [
    is_file("$therePlace/own/font-own-0a.woff2"), is_file("$therePlace/own/small-back-a.jpg"),
    $thereOwn->images()['artist/the-lanterns/'], $thereOwn->backgrounds($thereOwn->key('artist/the-lanterns/'))['page']['author'],
]);
same('a draft is still a draft', [[false, 'About me']], array_map(
    static fn (array $p): array => [$p['published'], $p['versions']['en']['title']],
    array_values($thereOwn->pages())
));
same('the Mac is asked for the description', ['Written here', '{"description":"Written here"}'], [
    $thereDb->value('SELECT description FROM playlists WHERE uid = ?', [$playlist['uid']]),
    $thereDb->value("SELECT new FROM orders WHERE kind = 'list' AND uid = ?", [$playlist['uid']]),
]);
same('image of a playlist', ['chosen.jpg', true], [
    $thereDb->value('SELECT own_image FROM playlists WHERE uid = ?', [$playlist['uid']]), is_file("$therePlace/own/chosen.jpg"),
]);
same('radio stations', [['Milan', 'House/Techno', 'logo.jpg', $station['path']], ['Mine', 'radio/mine/'], true, false], [
    array_values($thereDb->rows('SELECT city, genre, own_image, path FROM stations WHERE uid = ?', [$station['uid']])[0]),
    array_values($thereDb->rows("SELECT name, path FROM stations WHERE uid = 'web-mine'")[0]),
    is_file("$therePlace/own/logo.jpg"), is_file("$therePlace/own/old-logo.jpg"),
]);
same('Music is not asked for the stations', 0, $thereDb->value("SELECT COUNT(*) FROM orders WHERE kind = 'station'"));
same('nothing is left to change', [], $there->plan("$folder/taken")['changes']);
// Translations: only what is missing
$aboutThere = array_key_first($thereOwn->pages());
$aboutHere = array_key_first($hereOwn->pages());
$text = $hereOwn->addText('page:', 77);
$thereOwn->addText('page:', 5);
$textThere = $thereOwn->addText('page:', 77);
foreach (['en' => 'Hi', 'es' => 'Hola'] as $language => $words) {
    $hereOwn->writeText($text, $language, ['title' => $words, 'html' => "<p>$words</p>"], 1);
    $hereOwn->writePage($aboutHere, $language, ['title' => $words, 'html' => "<p>$words</p>"], 3);
}
$thereOwn->writeText($textThere, 'en', ['title' => 'Written there', 'html' => ''], 1);
$here->pack(['translations:', 'translations:about-me/'], "$folder/translated");
$plan = $there->plan("$folder/translated");
same('missing translations', [['new', 'translations:'], ['new', 'translations:about-me/']], array_map(
    static fn (array $c): array => [$c['state'], $c['name']],
    $plan['changes']
));
$there->apply("$folder/translated", $plan['code'], 4);
same('what was there stays', [['en' => 'Written there', 'es' => 'Hola'], ['en' => 'About me', 'es' => 'Hola']], [
    array_map(static fn (array $v): string => $v['title'], array_column($thereOwn->texts('page:'), 'versions', 'id')[$textThere]),
    array_map(static fn (array $v): string => $v['title'], $thereOwn->pages()[$aboutThere]['versions']),
]);
same('no translation is missing', [], $there->plan("$folder/translated")['changes']);
$thereOwn->deleteText($textThere, 5);
same('a text that is not there any more', true, $refused(static fn () => $there->plan("$folder/translated")));
foreach (['translations:no/', 'site.icon', 'library.updated_at', 'agent.*', 'fonts.installed', 'other:x', 'image:artist/the-lanterns', 'page:no/', 'station:no/'] as $name) {
    same("$name cannot be taken", true, $refused(static fn () => $here->pack([$name], "$folder/refused")));
}
mkdir("$folder/forged");
file_put_contents("$folder/forged/things.json", '[{"kind":"setting","name":"site.icon","value":"x"}]');
same('nor brought', true, $refused(static fn () => $there->plan("$folder/forged")));
