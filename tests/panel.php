<?php
/** Tests of the control panel. run.php loads this file after website.php, whose database it uses. */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\I18n\Languages;
use MusicLibrary\Panel\Access;
use MusicLibrary\Panel\GoogleFonts;
use MusicLibrary\Panel\HtmlCleaner;
use MusicLibrary\Panel\Passkey;
use MusicLibrary\Panel\Totp;
use MusicLibrary\Render\App;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Sync\Importer;

const PANEL_SECRET = 'a-secret-for-the-tests-of-the-panel';
const PANEL_JSON = ['accept' => 'application/json'];

/** Visits the panel, and keeps the cookie of the session as a browser does. */
function panel(string $path = '', ?array $form = null, array $headers = [], array $cookies = [], array $files = []): Response
{
    global $app, $session;
    [$path, $query] = explode('?', $path, 2) + ['', ''];
    parse_str($query, $query);
    $response = $app->handle(new Request(
        "/music/admin/$path",
        $query,
        $form === null ? 'GET' : 'POST',
        $form ?? [],
        $cookies + ($session === '' ? [] : [Access::COOKIE => $session]),
        $headers + ['host' => 'example.com', 'origin' => 'https://example.com'],
        $files,
        '192.0.2.1'
    ));
    $session = $response->cookies[Access::COOKIE]['value'] ?? $session;
    return $response;
}

/** The token that the forms of a page have. */
function token(): string
{
    preg_match('/name="token" value="(\w+)"/', panel()->body, $match);
    return $match[1] ?? '';
}

/** Sends a form of a page of the panel, as panel.js does when one field changes. @return array<string, mixed> */
function edit(string $path, array $form): array
{
    return json_decode(panel($path, $form + ['token' => token()], PANEL_JSON)->body, true) ?? [];
}

/** The answer of a passkey, signed with its key. */
function sign(OpenSSLAsymmetricKey $key, string $type, string $challenge, int $counter, string $origin, int $flags = 5): array
{
    $client = json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin]);
    $data = hash('sha256', 'example.com', true) . chr($flags) . pack('N', $counter);
    openssl_sign($data . hash('sha256', $client, true), $signature, $key, OPENSSL_ALGO_SHA256);
    return [
        'id' => 'passkey-of-the-tests', 'challenge' => $challenge, 'client' => Passkey::encode($client),
        'data' => Passkey::encode($data), 'signature' => Passkey::encode($signature),
    ];
}

/** What the page gives to the browser to make or use a passkey. */
function passkeyOptions(string $html): array
{
    preg_match('/data-options="([^"]*)"/', $html, $match);
    return json_decode(html_entity_decode($match[1] ?? '{}'), true);
}

$session = '';

// Without a secret, the panel is closed
same('no secret', 503, panel()->status);
putenv('MUSIC_SECURITY_SESSION_SECRET=' . PANEL_SECRET);
putenv("MUSIC_STORAGE_ANALYTICS=$folder/analytics.db");
$app = new App(new Config("$folder/project"));

// First account
$account = ['email' => 'owner@example.com', 'new' => 'a long password'];
same('setup is shown', true, str_contains(panel()->body, 'name="key"'));
same('no section before the account', 303, panel('site/')->status);
same('setup needs the secret', 422, panel('', ['action' => 'setup', 'key' => 'x'] + $account)->status);
same('setup needs a long password', 422, panel('', ['action' => 'setup', 'key' => PANEL_SECRET, 'new' => 'short'] + $account)->status);
same('setup from another website', 403, panel('', ['action' => 'setup', 'key' => PANEL_SECRET] + $account, ['origin' => 'https://example.org'])->status);
$response = panel('', ['action' => 'setup', 'key' => PANEL_SECRET] + $account);
same('setup', [303, ''], [$response->status, $response->cookies[Access::COOKIE]['path']]);
same('inside', true, str_contains(panel()->body, 'id="library-h"'));
$first = $session;
same('cookie and database are different', 0, $library->value('SELECT COUNT(*) FROM sessions WHERE id = ?', [$first]));

// Entry
$session = '';
same('login is shown', true, str_contains(panel('site/')->body, 'name="password"'));
same('wrong password', 422, panel('', ['action' => 'login', 'email' => 'owner@example.com', 'password' => 'x'])->status);
same('unknown address', 422, panel('', ['action' => 'login', 'email' => 'x@example.com', 'password' => 'x'])->status);
$enter = ['action' => 'login', 'email' => 'OWNER@example.com', 'password' => 'a long password'];
$response = panel('', $enter + ['to' => 'site/']);
same('entry goes to the page', '/music/admin/site/', $response->headers['Location']);
$response = panel('', $enter + ['to' => '//example.org/']);
same('a session is not a login form', 403, $response->status);

// Forms need the token of the session, and only change what they have
$settings = new SettingsStore($library);
same('without token', 403, panel('site/', ['action' => 'settings', 's' => ['site.title' => 'x']])->status);
same('one field', true, edit('site/', ['action' => 'settings', 's' => ['site.title' => 'My music']])['ok']);
same('it is saved', 'My music', $settings->get('site.title'));
same('it is on the website', true, str_contains(visit('')->body, 'My music'));
same('empty title', 's[site.title]', edit('site/', ['action' => 'settings', 's' => ['site.title' => '']])['field']);
same('unknown setting', false, edit('site/', ['action' => 'settings', 's' => ['library.updated_at' => '1']])['ok']);
$bots = static fn (string ...$names): array => edit('analytics/', ['action' => 'settings', 's' => ['site.blocked_bots' => $names]]);
same('bots to block', true, $bots('', 'GPTBot', 'KeenableBot, gptbot')['ok']);
same('they are saved once', ['GPTBot', 'KeenableBot'], $settings->get('site.blocked_bots'));
same('a blocked bot', 403, visit('', headers: ['user-agent' => 'KeenableBot/1.0'])->status);
same('a browser cannot be blocked', 's[site.blocked_bots]', $bots('Chrome')['field']);
same('a blocked bot is in the list', true, str_contains(panel('analytics/')->body, 'value="KeenableBot" checked'));
same('none is blocked', [true, null], [$bots('')['ok'], $settings->get('site.blocked_bots') ?: null]);
same('wrong time zone', false, edit('site/', ['action' => 'settings', 's' => ['site.timezone' => 'Mars']])['ok']);
$form = ['action' => 'settings', 'token' => token(), 's' => ['site.tagline' => 'All of it', 'site.languages.detect' => '0']];
same('without JavaScript', '/music/admin/site/', panel('site/', $form)->headers['Location']);
same('several fields', ['All of it', false], [$settings->get('site.tagline'), $settings->get('site.languages.detect')]);
same('the message is shown', true, str_contains(panel('site/')->body, $reference['panel.done.saved']));
same('only once', false, str_contains(panel('site/')->body, '>' . $reference['panel.done.saved'] . '<'));
edit('site/', ['action' => 'settings', 's' => ['site.languages.detect' => '1', 'site.footer' => '<p onclick="x()">Hi <script>x</script><b>there</b></p>']]);
same('a default value is not kept', null, $settings->get('site.languages.detect'));
$titles = static fn (): array => preg_match_all('~name="s\[(site\.[\w.-]*title)]"[^>]* value="([^"]*)"~', panel('site/')->body, $m) ? array_combine($m[1], $m[2]) : [];
same('one title for each language, and the general one in the default language', ['My music', '', 7, false], [
    $titles()['site.translations.en.title'], $titles()['site.translations.es.title'], count($titles()), isset($titles()['site.title']),
]);
$write = static fn (string $name, string $text): array => edit('site/', ['action' => 'settings', 's' => ["site.translations.$name" => $text]]);
$footer = $settings->get('site.footer');
$words = static fn (string $language): string => preg_match('~For all|Para todos~', visit('', ['lang' => $language])->body, $m) ? $m[0] : '';
$write('en.footer', 'For all');
same('without a translation, the one of the default language', ['For all', 'For all'], [$words('en'), $words('es')]);
$write('es.footer', 'Para todos');
same('with it', ['For all', 'Para todos', 'For all'], [$words('en'), $words('es'), $words('fr')]);
$write('en.footer', '');
same('an empty one does not come back', ['', 'Para todos', ''], [$words('en'), $words('es'), $words('fr')]);
$write('es.footer', '');
same('the title is needed in the default language', ['s[site.translations.en.title]', true], [$write('en.title', '')['field'], $write('es.title', '')['ok']]);
$settings->edit('site.languages.default', 'en');
$settings->edit('site.title', 'Old');
$settings->edit('site.translations.en.title', 'New');
same('one written before only as a translation', [true, false], [str_contains($french = visit('', ['lang' => 'fr'])->body, 'New'), str_contains($french, 'Old')]);
$settings->edit('site.languages.default', null);
$write('en.title', 'My music');
$settings->edit('site.footer', $footer);
foreach (['style.css', 'site.js'] as $file) {
    same("notice of $file", 1, preg_match('~^/\*! Music Library \| .* MIT License .*' . App::WEBSITE . ' \*/\n~', visit($file)->body));
}
same('licence', [true, true], [str_contains(visit('')->body, App::LICENSE), str_contains(panel()->body, App::LICENSE)]);
same('plays in the dashboard', true, str_contains(
    panel()->body,
    '</a></span> <strong>' . number_format($library->value('SELECT COUNT(*) FROM plays WHERE duplicate = 0')) . '</strong>'
) && str_contains(panel()->body, 'href="/music/stats/"'));
same('version in the panel', true, str_contains(panel()->body, App::VERSION));
same('name of the project in the footer', true, str_contains(visit('')->body, 'Powered by <a href="' . App::WEBSITE . '"'));
same('clean texts', false, str_contains((string) $settings->get('site.footer'), 'x('));
foreach (
    [
        '<h1>A</h1><p>b<h2>c</h2>d' => '<h2>A</h2><p>b</p><h2>c</h2>d',
        '<blockquote><p>a</p></blockquote><h3></h3>' => '<blockquote><p>a</p></blockquote>',
        '<ul><li>a<li>b</ul><table>c</table>' => '<ul><li>a</li><li>b</li></ul>c',
        '<a href="/x/" title="Y" class="z">a</a>' => '<a href="/x/" title="Y">a</a>',
        '<h6><span style="font-weight:700">a</span></h6>' => '<h3>a</h3>',
        '<ul><li>a<ol><li>b<li>c</ol><li>d</ul>' => '<ul><li>a<ol><li>b</li><li>c</li></ol></li><li>d</li></ul>',
    ] as $input => $clean
) {
    same("cleaner: $input", $clean, HtmlCleaner::clean($input));
}
same('paragraphs', '<p>a<br>b</p><p><em>c</em></p><h2>d</h2><blockquote><p>e</p></blockquote><p>f</p>', HtmlCleaner::paragraphs("a\nb\n\n<em>c</em><h2>d</h2><blockquote><p>e</p></blockquote>f"));
foreach (
    [
        '<a href="javascript:alert(1)">x</a>', '<img src=x onerror=alert(1)>', '<svg><script>alert(1)</script></svg>',
        '<a href=" jav&#x09;ascript:alert(1)">x</a>', '<style>*{}</style>', '<p style="x:alert(1)">',
    ] as $input
) {
    same("cleaner: $input", 0, preg_match('/alert|<img|<style|<svg/', str_replace('>alert(1)<', '><', HtmlCleaner::clean($input))));
}

// Every page in every language, with no text left out
$wrong = [];
$pages = ['', 'playlists/', 'playlists/?id=new', 'radios/', 'radios/?id=new', 'names/', 'names/?tab=credits',
    'names/?tab=countries', 'discogs/', 'discogs/?list=none', 'discogs/?list=chosen', 'site/', 'menus/', 'theme/', 'seo/', 'analytics/',
    'account/', 'agent/', 'help/', 'nothing/'];
foreach ($library->rows('SELECT uid FROM playlists') as $row) {
    $pages[] = 'playlists/?id=' . rawurlencode($row['uid']);
}
foreach ($library->rows('SELECT uid FROM stations') as $row) {
    $pages[] = 'radios/?id=' . rawurlencode($row['uid']);
}
foreach (array_keys($reference) as $key) {
    if (preg_match('/^panel\.attention\.(\w+)$/', $key, $match) && !str_ends_with($key, '_help')) {
        $pages[] = "?list=$match[1]";
    }
}
foreach (array_keys(Languages::ALL) as $language) {
    foreach ($pages as $page) {
        $response = panel($page, cookies: ['lang' => $language]);
        if ($response->status !== ($page === 'nothing/' ? 404 : 200) || !str_contains($response->body, "<html lang=\"$language\"")) {
            $wrong[] = "$language $page: $response->status";
        }
        $text = preg_replace('/(href|src|value|name|data-options|for|id)="[^"]*"/', '', $response->body);
        if (preg_match('/[>"\s](panel\.[a-z_.-]+)/', $text, $match) && !str_starts_with($match[1], 'panel.css')) {
            $wrong[] = "$language $page: $match[1]";
        }
    }
}
same('pages of the panel', [], $wrong);

// Agent
$store = new AgentStore($library);
$zip = static function (): array {
    $file = panel('agent/?file=agent');
    $names = [];
    for ($at = 0; substr($file->body, $at, 4) === "PK\x03\x04"; $at += 30 + $h['name'] + $h['size']) {
        $h = unpack('Vsum/Vsize/Vfull/vname', $file->body, $at + 14);
        $name = substr($file->body, $at + 30, $h['name']);
        $names[basename($name)] = gzinflate(substr($file->body, $at + 30 + $h['name'], $h['size']));
    }
    return [$file->headers['Content-Type'], $names];
};
[$type, $files] = $zip();
$config = json_decode($files['config.json'], true);
same('download of the agent', ['application/zip', 'https://example.com/music/', true], [$type, $config['address'], isset($files['agent.py'], $files['song_ids.py'], $files['texts.sh'])]);
same('texts of its menu', true, str_contains($files['texts.sh'], "T_close='" . $reference['panel.program.close'] . "'"));
$state = static fn (string $token): int => visit('api/state', headers: ['x-agent-token' => $token])->status;
same('the token of the file works', 200, $state($config['token']));
same('the agent is connected', true, str_contains(panel('agent/')->body, $reference['panel.agent.connected']));
edit('agent/', ['action' => 'token']);
same('the token is replaced', [401, 200], [$state($config['token']), $state(json_decode($zip()[1]['config.json'], true)['token'])]);
edit('agent/', ['action' => 'job', 'kind' => 'discogs']);
same('a job is asked for', 'waiting', $store->jobs()['discogs']['state']);
same('the library is refreshed from the first page', [true, 'waiting'], [
    str_contains(panel()->body, 'value="refresh"') && edit('', ['action' => 'refresh'])['ok'], $store->jobs()['sync']['state'],
]);
same('an unknown job', false, edit('agent/', ['action' => 'job', 'kind' => 'x'])['ok']);
edit('agent/', ['action' => 'pause']);
same('pause', true, $store->get('paused'));
edit('agent/', ['action' => 'resume']);
same('wrong key', 'key', edit('agent/', ['action' => 'fanart', 'key' => 'x'])['field']);
foreach (
    [
        ['sync', 'failed', ['code' => 'many_missing', 'n' => 5, 'total' => 9], 'value="accept"'],
        ['sync', 'done', ['songs' => 1234, 'changed' => 2, 'removed' => 0, 'left_out' => 3], '1,234'],
        ['photos', 'running', ['checked' => 5, 'found' => 1], $reference['panel.agent.running']],
        ['discogs', 'running', ['step' => 'read', 'file' => 'masters', 'percent' => 7], 'masters: 7'],
        ['discogs', 'done', ['date' => '2026-12-01', 'albums' => 1, 'review' => 2, 'none' => 3, 'artists' => 4], '2026'],
        ['discogs-full', 'failed', ['code' => 'disk_space', 'need' => 13.5, 'free' => 2], '13.5'],
        ['links', 'failed', ['code' => 'unexpected', 'message' => '<b>'], '&lt;b&gt;'],
    ] as [$kind, $how, $detail, $text]
) {
    $store->report($kind, $how, $detail, time());
    $body = panel('agent/')->body;
    same("state of $kind: $how", [true, false], [str_contains($body, $text), (bool) preg_match('/\{\w+\}/', $body)]);
}

// Texts that no page of the tests shows
$needed = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src/Panel")) as $file) {
    if ($file->isFile()) {
        $code = (string) file_get_contents((string) $file);
        preg_match_all("/Outcome::(done|error)\(\s*'(\w+)'/", $code, $match, PREG_SET_ORDER);
        foreach ($match as [, $kind, $key]) {
            $needed[] = ($kind === 'done' ? 'done.' : 'errors.') . $key;
        }
        preg_match_all("/InvalidValue\('(\w+)'/", $code, $match);
        foreach ($match[1] as $key) {
            $needed[] = "errors.$key";
        }
    }
}
foreach (['forms', 'panel', 'edit'] as $script) {
    preg_match_all('/TEXTS\.(\w+)|tool\(\'(\w+)/', (string) file_get_contents("$root/public/assets/$script.js"), $match);
    foreach (array_filter([...$match[1], ...$match[2]]) as $key) {
        $needed[] = "js.$key";
    }
}
same('texts of the panel', [], array_values(array_filter($needed, static fn (string $k): bool => !isset($reference["panel.$k"]))));

require __DIR__ . '/editing.php';

// Theme
edit('theme/', ['action' => 'settings', 's' => ['theme.light.accent' => '#112233']]);
same('colour', true, str_contains(visit('style.css')->body, '--accent:#112233'));
same('wrong colour', false, edit('theme/', ['action' => 'settings', 's' => ['theme.light.accent' => 'red;}']])['ok']);
edit('site/', ['action' => 'settings', 's' => ['paging.list_rows' => '12']]);
same('rows of the lists', [true, 12], [str_contains(panel('site/')->body, 'name="s[paging.list_rows]"'), substr_count(visit('songs/')->body, '<tr><th scope="row">')]);
edit('site/', ['action' => 'settings', 's' => ['paging.list_rows' => '10']]);
// Fonts
$styles = <<<'CSS'
/* devanagari */
@font-face { font-family: 'X'; font-weight: 400; src: url(https://fonts.gstatic.com/s/x/a.woff2) format('woff2'); unicode-range: U+0900-097F; }
/* latin */
@font-face {
  font-family: 'X';
  font-weight: 400 700;
  src: url(https://fonts.gstatic.com/s/x/v1/b-1_2.woff2) format('woff2');
  unicode-range: U+0000-00FF, U+0131;
}
/* latin-ext */
@font-face { font-family: 'X'; font-weight: 400; src: url(https://example.org/c.woff2) format('woff2'); unicode-range: U+0100-02BA; }
@font-face { font-family: 'X'; font-weight: 400; src: url(https://fonts.gstatic.com/s/x/d.woff2) format('woff2'); unicode-range: U+4E00; }
CSS;
same('files of a font', [
    ['address' => 'https://fonts.gstatic.com/s/x/v1/b-1_2.woff2', 'weight' => '400 700', 'range' => 'U+0000-00FF,U+0131'],
], GoogleFonts::faces($styles));
same('nothing from an error', [], GoogleFonts::faces('<!DOCTYPE html>'));
$own = getenv('MUSIC_STORAGE_IMAGES') . '/own';
is_dir($own) || mkdir($own, 0700, true);
file_put_contents("$own/font-x-abc.woff2", 'wOF2');
$settings->edit('fonts.installed', ['X' => [['file' => 'font-x-abc.woff2', 'weight' => '400 700', 'range' => 'U+0000-00FF']]]);
same('font of the device', true, edit('theme/', ['action' => 'fonts', 'title' => 'Georgia'])['ok']);
same('unknown font', false, edit('theme/', ['action' => 'fonts', 'body' => 'x;}'])['ok']);
same('a font with another name', false, edit('theme/', ['action' => 'font-install', 'name' => "a'}"])['ok']);
$css = visit('style.css')->body;
same('styles with fonts', [true, false, true], [
    str_contains($css, '--font-title:Georgia,'), str_contains($css, '@font-face'), str_contains(panel('panel.css')->body, '@font-face'),
]);
edit('theme/', ['action' => 'fonts', 'body' => 'X']);
$css = visit('style.css')->body;
same('installed font', [true, true], [
    str_contains($css, 'src:url(/music/own/font-x-abc.woff2)'), str_contains($css, '--font-body:"X",'),
]);
same('its file', ['font/woff2', 200], [visit('own/font-x-abc.woff2')->headers['Content-Type'], visit('own/font-x-abc.woff2')->status]);
edit('theme/', ['action' => 'font-remove', 'name' => 'X']);
same('removed font', [null, null, false], [
    $settings->get('fonts.installed'), $settings->get('theme.fonts.body'), is_file("$own/font-x-abc.woff2"),
]);
edit('theme/', ['action' => 'reset']);
same('original fonts', null, $settings->get('theme.fonts.title'));
same('original colours', null, $settings->get('theme.light.accent'));

// Names, countries, stations and playlists are still there after an import
$import = static fn (bool $replace = false): mixed => (new Importer($library))->import("$root/sample", ...($replace ? ['replace' => true] : []));
$artist = $library->value("SELECT name FROM artists WHERE path LIKE 'artist/the-lanterns/'");
$countryOf = static fn (): ?string => $library->value(
    'SELECT t.name FROM artists a JOIN terms t ON t.id = a.country_id WHERE a.name = ?',
    [$artist]
);
$before = $countryOf();
same('unknown country', 'country', edit('names/?tab=countries', ['action' => 'country', 'artist' => $artist, 'country' => 'Atlantis'])['field']);
same('country', true, edit('names/?tab=countries', ['action' => 'country', 'artist' => $artist, 'country' => 'Iceland'])['ok']);
$import();
same('country after an import', 'Iceland', $countryOf());
edit('names/?tab=countries', ['action' => 'country-delete', 'artist' => $artist]);
// The same, in the list of the ones without a country
$library->run('UPDATE artists SET country_id = NULL WHERE name = ?', [$artist]);
$id = $library->value('SELECT id FROM artists WHERE name = ?', [$artist]);
$page = panel('?list=artists_country')->body;
same('a country for each artist', [true, false], [
    str_contains($page, 'name="countries[' . $id . ']"'), str_contains($page, $reference['panel.detail_column']),
]);
$other = $library->value('SELECT id FROM artists WHERE id <> ? AND path IS NOT NULL AND own_country IS NULL ORDER BY id LIMIT 1', [$id]);
$countries = static fn (string $one, string $two): array => ['action' => 'countries', 'countries' => [$id => $one, $other => $two]];
$wrong = panel('?list=artists_country', $countries('Atlantis', 'Francia') + ['token' => token()]);
same('an unknown one is explained once, and what was written stays', [422, 1, true], [
    $wrong->status, substr_count($wrong->body, "id=\"error-$id\""), str_contains($wrong->body, 'value="Atlantis"'),
]);
$owned = static fn (int $artist): ?string => $library->rows('SELECT own_country FROM artists WHERE id = ?', [$artist])[0]['own_country'];
same('none is saved then', [null, null], [$owned($id), $owned($other)]);
same('several at once, in any language', true, edit('?list=artists_country', $countries('Islandia', 'Francia'))['ok']);
same('they are saved', ['Iceland', 'Iceland', 'France'], [$countryOf(), $owned($id), $owned($other)]);
same('the empty ones change nothing', [true, 'Iceland'], [edit('?list=artists_country', $countries('', ''))['ok'], $owned($id)]);
$library->run('UPDATE artists SET own_country = NULL WHERE id = ?', [$other]);
edit('names/?tab=countries', ['action' => 'country-delete', 'artist' => $artist]);
same('country of the import again', $before, $countryOf());
edit('names/', ['action' => 'alias', 'kind' => 'artist', 'name' => 'Lanterns', 'variants' => "The Lanterns"]);
$import();
same('unified name', 1, $library->value("SELECT COUNT(*) FROM artists WHERE name = 'Lanterns'"));
edit('names/', ['action' => 'alias-delete', 'kind' => 'artist', 'old' => 'Lanterns', 'name' => 'Lanterns', 'variants' => 'x']);
same('original name', 1, $library->value("SELECT COUNT(*) FROM artists WHERE name = 'The Lanterns' AND path IS NOT NULL"));

$station = $library->rows('SELECT * FROM stations ORDER BY position LIMIT 1')[0];
$address = 'radios/?id=' . rawurlencode($station['uid']);
edit($address, ['action' => 'save', 'city' => 'Reykjavik']);
$import();
same('station after an import', 'Reykjavik', $library->value('SELECT city FROM stations WHERE uid = ?', [$station['uid']]));
same('wrong address', 'stream', edit($address, ['action' => 'save', 'stream' => 'file:///etc/passwd'])['field']);
edit($address, ['action' => 'save', 'city' => '']);
same('station of the import again', $station['city'], $library->value('SELECT city FROM stations WHERE uid = ?', [$station['uid']]));
edit('radios/?id=new', ['action' => 'create', 'name' => 'Radio Nova', 'stream' => 'https://radio.example.com/nova']);
$new = $library->rows("SELECT * FROM stations WHERE name = 'Radio Nova'")[0];
same('new station', 200, visit((string) $new['path'])->status);
$before = contents($library);
$import();
same('a station leaves the library as an import does', $before, contents($library));
edit("radios/?id={$new['uid']}", ['action' => 'save', 'name' => 'Radio Vega']);
same('station with another name', [200, 301], [visit('radio/radio-vega/')->status, visit((string) $new['path'])->status]);
same('station found by its new name', [1, 0], array_map(static fn (string $word): int => (int) $library->value(
    "SELECT COUNT(*) FROM search_entries e JOIN stations s ON s.id = e.item_id WHERE e.kind = 'radio' AND s.uid = ? AND e.key LIKE '%' || ? || '%'", [$new['uid'], $word]
), ['vega', 'nova']));
edit("radios/?id={$new['uid']}", ['action' => 'save', 'name' => 'Radio Nova']);

// The city, the country and the genres of a station
$address = "radios/?id={$new['uid']}";
$place = static fn (): array => $library->rows('SELECT city, country, genre FROM stations WHERE uid = ?', [$new['uid']])[0];
$save = static fn (string $city, string $country): array => edit($address, ['action' => 'save', 'city' => $city, 'country' => $country]);
$map = static fn (): string => preg_match('~<section class="card map".*?</section>~s', visit('radio/')->body, $match) ? $match[0] : '';
$save('Milan', 'Italia');
same('country in another language', ['Milan', 'Italy'], array_slice(array_values($place()), 0, 2));
same('on the map', true, str_contains($map(), '<title>Milan, Italy: Radio Nova</title>'));
$save('Milan, Italy', '');
same('city with its country', ['Milan', 'Italy'], array_slice(array_values($place()), 0, 2));
$save('La Clusaz', '');
same('the only city with that name', ['La Clusaz', 'France'], array_slice(array_values($place()), 0, 2));
same('country that does not exist', 'country', $save('Milan', 'Narnia')['field']);
$save('Springfield', 'United States');
same('several cities with that name', [false, true], [
    str_contains($map(), 'Springfield'), str_contains(panel($address)->body, 'name="city" value="Springfield, Missouri, United States"'),
]);
$save('Springfield, Missouri, United States', 'United States');
same('one of them', ['Springfield, Missouri', true], [$place()['city'], str_contains($map(), 'Springfield, Missouri, United States: Radio Nova')]);
$save('Nowhere at all', 'France');
same('unknown city', ['Nowhere at all', false], [$place()['city'], str_contains($map(), 'Nowhere')]);
$cities = json_decode(panel('radios/?file=cities&q=mil&country=Italia')->body, true);
same('suggested cities', 'Milan', array_key_first($cities));
same('with their country', 'New York City, United States', array_key_first(json_decode(panel('radios/?file=cities&q=nueva+york')->body, true)));
$genre = $library->value("SELECT name FROM terms WHERE kind = 'genre' LIMIT 1");
edit($address, ['action' => 'save', 'genre' => mb_strtolower($genre) . ", Radio drama,$genre, "]);
same('several genres', "$genre/Radio drama", $place()['genre']);
edit('edit/', ['page' => 'radio/', 'action' => 'blocks', 'do' => 'add:genre-radio-drama:0:0']);
same('block of a genre', 1, preg_match('~<h2 id="genre-radio-drama-h">Radio drama</h2>.*?<ul class="stations">(.*?)</ul>~s', visit('radio/')->body, $match));
same('with its stations only', 1, substr_count($match[1], '<li'));
same('written with commas', true, str_contains(panel($address)->body, 'value="' . htmlspecialchars($genre) . ', Radio drama"'));
edit($address, ['action' => 'save', 'genre' => '']);
$was = $library->rows('SELECT uid, imported, own, position FROM stations WHERE imported IS NOT NULL LIMIT 1')[0];
$imported = ['genre' => 'Imported genre'] + json_decode($was['imported'], true);
$library_store = new MusicLibrary\Storage\LibraryStore($library);
$library_store->saveStation($was['uid'], $imported, [], $was['position']);
$imported_address = 'radios/?id=' . $was['uid'];
edit($imported_address, ['action' => 'save', 'genre' => '']);
same('the genres of Music can be removed', '', $library->value('SELECT genre FROM stations WHERE uid = ?', [$was['uid']]));
same('and they are not in the form', false, str_contains(panel($imported_address)->body, 'Imported genre'));
$library_store->changeStation($was['uid'], ['name' => 'Another name']);
same('they stay removed', '', $library->value('SELECT genre FROM stations WHERE uid = ?', [$was['uid']]));
$library_store->saveStation($was['uid'], json_decode($was['imported'], true), json_decode($was['own'] ?? '[]', true), $was['position']);
same('a genre without stations shows nothing', false, str_contains(visit('radio/')->body, 'genre-radio-drama'));
preg_match_all('~<li class="inner" data-station>.*?class="title"[^>]*>([^<]+)<~s', visit('radio/')->body, $match);
$names = $match[1];
sort($names, SORT_FLAG_CASE | SORT_STRING);
same('stations from A to Z', $names, $match[1]);
// Their order, in the list of every station and in the one of a genre
$listed = static function (string $block, array $query) : array {
    $body = visit('radio/', query: $query)->body;
    preg_match('~<form class="list" id="' . $block . '-list".*?</form>~s', $body, $part);
    preg_match_all('~class="title"[^>]*>([^<]+)<~', $part[0] ?? '', $match);
    return $match[1];
};
$uids = $library->pairs('SELECT name, uid FROM stations WHERE path IS NOT NULL');
$library->run('UPDATE stations SET music_most = NULL');
foreach ($names as $i => $name) {
    $library_store->countStation($uids[$name], ['play_count' => $i + 1, 'last_played_at' => 1766000000 + $i]);
    $library_store->addStationTime($uids[$name], '', 1766000000, 3600 * ($i + 1));
}
foreach (['name', 'plays', 'listened', 'heard'] as $column) {
    same("stations by $column", [$names, array_reverse($names)], array_map(
        static fn (string $direction): array => $listed('stations', ['stations-sort' => "$column-$direction"]), ['asc', 'desc']
    ));
}
$sorted = visit('radio/', query: ['stations-sort' => 'plays-desc'])->body;
same('another order of the stations is not for the search engines', true, str_contains($sorted, 'content="noindex'));
same('nor kept', $names, $listed('stations', []));
edit('edit/', ['page' => 'radio/', 'action' => 'blocks', 'do' => 'save', 'order' => ['stations' => 'plays-desc']]);
same('the owner chooses the usual order', array_reverse($names), $listed('stations', []));
edit('edit/', ['page' => 'radio/', 'action' => 'blocks', 'do' => 'save', 'order' => ['stations' => 'name-asc']]);
foreach ($names as $name) {
    edit('radios/?id=' . rawurlencode($uids[$name]), ['action' => 'save', 'genre' => 'Radio drama']);
}
same('the order of the stations of a genre', array_reverse($names), $listed('genre-radio-drama', ['genre-radio-drama-sort' => 'listened-desc']));
same('the other lists keep theirs', $names, $listed('stations', ['genre-radio-drama-sort' => 'listened-desc']));
// Loved stations, and one that goes to Music
$orders = new MusicLibrary\Storage\OrderStore($library);
$library->run('DELETE FROM orders');
$love = static fn (string $uid): int => $library->value('SELECT loved FROM stations WHERE uid = ?', [$uid]);
$known = $library->rows("SELECT uid, path FROM stations WHERE imported IS NOT NULL AND path IS NOT NULL AND uid NOT LIKE 'web-%' LIMIT 1")[0];
same('no heart for the visitors', false, str_contains(visit($known['path'])->body, 'value="love"'));
edit('edit/', ['page' => $known['path'], 'action' => 'love', 'do' => 'love']);
same('loved on its page', [1, ['loved' => true]], [$love($known['uid']), (array) $orders->waiting(9)[0]['values']]);
same('with its heart', [true, true], [str_contains(visit($known['path'])->body, 'class="love"'), $orders->isLoving($known['uid'])]);
$orders->undo($library->value('SELECT MAX(batch) FROM orders'), 9);
same('undone', [0, []], [$love($known['uid']), $orders->waiting(9)]);
edit('radios/?id=' . rawurlencode($known['uid']), ['action' => 'save', 'loved' => '1']);
same('loved in the panel', [1, 1], [$love($known['uid']), count($orders->waiting(9))]);
$orders->answer($orders->waiting(9)[0]['id'], ['loved' => false], null, 9);
edit($address, ['action' => 'save', 'loved' => '1', 'city' => 'Milan', 'country' => 'Italy']);
same('the ones of the panel only on the website', [1, []], [$love($new['uid']), $orders->waiting(9)]);
$own_page = $library->value('SELECT path FROM stations WHERE uid = ?', [$new['uid']]);
$library->run('DELETE FROM station_time WHERE station = ?', [$new['uid']]);
$library->run('INSERT INTO station_time (station, at, seconds) VALUES (?, 1000, 90), (?, 2000, 5)', [$new['uid'], $new['uid']]);
edit($address, ['action' => 'to-music']);
edit($address, ['action' => 'to-music']);
$asked = $orders->waiting(9);
same('a new station for Music, once', [1, 'station-new', 'Radio Nova', 'https://radio.example.com/nova', true], [
    count($asked), $asked[0]['kind'], $asked[0]['values']->name, $asked[0]['values']->stream, $asked[0]['values']->loved,
]);
same('with its place in the comments', true, str_contains($asked[0]['values']->comment, 'Milan, Italy'));
same('it is being made', true, str_contains(panel($address)->body, 'The Mac has been asked'));
$pid = 'C00000000000000A';
$orders->answer($asked[0]['id'], null, ['code' => 'playing', 'message' => ''], 9);
same('and its form says why it is not there', true, str_contains(panel($address)->body, 'Something was playing in Music'));
same('not while Music plays', $new['uid'], $library->value("SELECT uid FROM stations WHERE name = 'Radio Nova'"));
$orders->retry($library->value('SELECT MAX(batch) FROM orders'), 9);
$library_store->updateStation($pid, ['name' => 'Radio Nova', 'stream' => 'https://radio.example.com/nova'], 'x');
$orders->answer($asked[0]['id'], ['pid' => $pid], null, 9);
(new MusicLibrary\Sync\Importer($library))->rebuildStations();
same('one station, with the ID of Music, its page and its data', [[$pid, $own_page, 'Milan', 1]], array_map(
    array_values(...), $library->rows("SELECT uid, path, city, loved FROM stations WHERE name = 'Radio Nova'")
));
same('its page is there', 200, visit($own_page)->status);
same('its plays go to Music', [1000], array_column((new MusicLibrary\Storage\PlayerStore($library))->waiting(9), 'at'));
same('and its time stays', 95, (int) $library->value('SELECT SUM(seconds) FROM station_time WHERE station = ?', [$pid]));
same('what is in Music is not undone', 0, $orders->batches(1, 0, 9)[0]['canUndo']);
same('the changes say so', true, str_contains(panel('songs/?tab=changes')->body, 'Radio Nova'));
$library->run('DELETE FROM plays_for_music');
$library->run('DELETE FROM orders');
$library->run('DELETE FROM station_time WHERE station = ?', [$pid]);
$library->run('UPDATE stations SET loved = 0 WHERE uid = ?', [$known['uid']]);
$library->run('UPDATE stations SET uid = ?, imported = NULL WHERE uid = ?', [$new['uid'], $pid]);
edit('radios/?id=' . rawurlencode($new['uid']), ['action' => 'delete']);
same('station deleted', 0, $library->value("SELECT COUNT(*) FROM stations WHERE name = 'Radio Nova'"));

$rules = ['year_from' => '1900', 'sort' => 'year'];
same('playlist without rules', false, edit('playlists/?id=new', ['action' => 'create', 'name' => 'x', 'rules' => ['sort' => 'year']])['ok']);
same('songs are counted', 200, panel('playlists/?id=new', ['action' => 'count', 'token' => token(), 'rules' => $rules])->status);
edit('playlists/?id=new', ['action' => 'create', 'name' => 'Everything', 'rules' => $rules]);
$import();
$playlist = $library->rows("SELECT * FROM playlists WHERE uid = 'web:everything'")[0];
same('playlist of rules', 200, visit((string) $playlist['path'])->status);
edit('playlists/?id=web:everything', ['action' => 'save', 'rules' => ['limit' => '2']]);
same('one rule', ['year_from' => 1900, 'sort' => 'year', 'limit' => 2], json_decode($library->value("SELECT rules FROM playlists WHERE uid = 'web:everything'"), true));
edit('playlists/?id=web:everything', ['action' => 'delete']);
same('playlist deleted', 'archived', $library->value('SELECT state FROM urls WHERE path = ?', [$playlist['path']]));

require __DIR__ . '/songs.php';
require __DIR__ . '/listening.php';
require __DIR__ . '/lists.php';
require __DIR__ . '/visitors.php';
require __DIR__ . '/taking_part.php';

// Images
$picture = imagecreatetruecolor(700, 500);
imagepng($picture, "$folder/picture.png");
$file = ['name' => 'x.png', 'tmp_name' => "$folder/picture.png", 'error' => 0, 'size' => filesize("$folder/picture.png")];
file_put_contents("$folder/no-picture.png", '<?php echo 1;');
$bad = ['tmp_name' => "$folder/no-picture.png"] + $file;
same('not an image', 422, panel('site/', ['action' => 'icon', 'token' => token()], files: ['icon' => $bad])->status);

// Visits
$visits = new Db("$folder/analytics.db");
$visits->migrate("$root/sql/analytics");
$visits->run("INSERT INTO dict (id, kind, value) VALUES (1, 1, '/music/'), (2, 2, 'mobile')");
foreach (['today', 'yesterday', '-40 days'] as $i => $day) {
    [$time, $day] = [strtotime("$day 12:00"), date('Ymd', strtotime("$day 12:00"))];
    $visits->run('INSERT INTO pageview (ts, day, visitor, session, path, device) VALUES (?, ?, 1, ?, 1, 2)', [$time, $day, $i]);
    $visits->run('INSERT INTO daily VALUES (?, 1, 1, 1)', [$day]);
}
foreach (['7d' => 2, '30d' => 2, '12m' => 3, 'all' => 3] as $period => $total) {
    $body = panel("analytics/?period=$period")->body;
    same("visits: $period", [true, true], [str_contains($body, '<figure class="chart">'), str_contains($body, "<strong>$total</strong>")]);
}
$body = panel('analytics/?period=30d')->body;
same('nothing about bots or pages not found', [false, false], [str_contains($body, 'id="list-bots"'), str_contains($body, 'id="list-notfound"')]);
same('without an access log', true, str_contains($body, 'This needs the access log'));
putenv("MUSIC_STORAGE_ACCESS_LOG=$folder/now.log");
same('an access log that is not there', true, str_contains(panel('analytics/')->body, 'This needs the access log'));
foreach ([['7', 'albums/', 'https://forum.example.org/topic/5'], ['8', '', '-']] as [$number, $path, $referrer]) {
    foreach ([[70, $path, $referrer], [69, 'nowplaying', "https://example.com/music/$path"]] as [$seconds, $asked, $from]) {
        file_put_contents("$folder/now.log", sprintf(
            "192.0.2.%s - - [%s] \"GET /music/%s HTTP/2.0\" 200 512 \"%s\" \"Mozilla/5.0 (Macintosh) Safari/605.1.15\"\n",
            $number, gmdate('d/M/Y:H:i:s +0000', time() - $seconds), $asked, $from
        ), FILE_APPEND);
    }
}
$body = panel('analytics/?period=30d')->body;
same('visitors now, in the panel', [true, true, true], array_map(static fn (string $text): bool => str_contains($body, $text), [
    '<strong>2</strong>', '<th scope="row"><a href="/music/albums/"', 'href="https://forum.example.org/topic/5"',
]));
putenv('MUSIC_STORAGE_ACCESS_LOG');
$visits->run("INSERT INTO dict (id, kind, value) VALUES (3, 1, '/music/gone/')");
$visits->run('INSERT INTO notfound VALUES (?, 1, 3, 1, 1)', [date('Ymd')]);
same('a page that a person did not find', true, str_contains(panel('analytics/?period=30d')->body, 'id="list-notfound"'));
same('file of visits', 'text/csv; charset=utf-8', panel('analytics/?file=csv&period=30d')->headers['Content-Type']);

// Passkeys
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$public = preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($key)['key']);
$options = passkeyOptions(panel('account/')->body);
$answer = ['algorithm' => '-7', 'key' => rtrim(strtr($public, '+/', '-_'), '=')];
$add = static fn (array $a): bool => edit('account/', ['action' => 'passkey', 'name' => 'Mac', 'answer' => json_encode($a)])['ok'];
same('passkey of another website', false, $add($answer + sign($key, 'webauthn.create', $options['challenge'], 0, 'https://example.org')));
same('new passkey', true, $add($answer + sign($key, 'webauthn.create', $options['challenge'], 0, 'https://example.com')));
same('a challenge is used once', false, $add(['id' => 'another-passkey-of-the-tests'] + $answer + sign($key, 'webauthn.create', $options['challenge'], 0, 'https://example.com')));
$use = static function (array $answer): int {
    global $session;
    $session = '';
    return panel('', ['action' => 'passkey', 'answer' => json_encode($answer)])->status;
};
$session = '';
$challenge = passkeyOptions(panel()->body)['challenge'];
same('passkey without fingerprint', 422, $use(sign($key, 'webauthn.get', $challenge, 1, 'https://example.com', 1)));
$other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
same('passkey with another key', 422, $use(sign($other, 'webauthn.get', $challenge, 1, 'https://example.com')));
same('entry with a passkey', 303, $use(sign($key, 'webauthn.get', $challenge, 1, 'https://example.com')));
$library->run('DELETE FROM attempts');

// Second step
$html = panel('account/')->body;
preg_match('~<code class="secret">([A-Z2-7 ]+)</code>~', $html, $match);
$secret = str_replace(' ', '', $match[1]);
same('wrong code', 422, panel('account/', ['action' => 'code-on', 'code' => 'x', 'token' => token()])->status);
$step = intdiv(time(), 30);
$html = panel('account/', ['action' => 'code-on', 'code' => Totp::code($secret, $step - 1), 'token' => token()])->body;
same('recovery codes', 8, preg_match_all('~<li><code>(\w{5}-\w{5})</code>~', $html, $codes));
same('the secret is hidden in the database', false, str_contains(json_encode($library->rows('SELECT totp, recovery FROM users')), $secret));
foreach (['app' => Totp::code($secret, $step), 'recovery' => $codes[1][0]] as $case => $code) {
    $session = '';
    panel('', $enter);
    same("$case: the code is asked for", true, str_contains(panel('site/')->body, 'name="code"'));
    same("$case: nothing without it", false, str_contains(panel('site/', ['action' => 'settings', 's' => ['site.title' => 'No']])->body, 'site.title'));
    same("$case: right code", 303, panel('', ['action' => 'code', 'code' => $code])->status);
    $session = '';
    panel('', $enter);
    same("$case: it works once", 422, panel('', ['action' => 'code', 'code' => $code])->status);
}
same('the title is the same', 'My music', $settings->get('site.title'));

// Too many attempts
$session = '';
for ($i = 0; $i < 8; $i++) {
    $response = panel('', ['password' => 'x'] + $enter);
}
same('blocked with the right password', 422, panel('', $enter)->status);
$library->run('DELETE FROM attempts');

// The package wins with --replace
$import(true);
same('replace', false, $settings->get('site.tagline') === 'All of it');
same('the account is kept', 1, $library->value('SELECT COUNT(*) FROM users'));

// Signing out
$session = $first;
panel('logout', ['token' => token()]);
same('signed out', true, str_contains(panel()->body, 'name="password"'));
$session = $first;
same('the cookie is not valid any more', true, str_contains(panel()->body, 'name="password"'));
