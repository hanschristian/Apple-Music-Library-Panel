<?php
/** Tests of the visits. run.php loads this file, which uses its functions and the ones of panel.php. */
declare(strict_types=1);

use MusicLibrary\Analytics\AccessLog;
use MusicLibrary\Analytics\Collector;
use MusicLibrary\Analytics\Countries;
use MusicLibrary\Analytics\Reports;
use MusicLibrary\Analytics\UserAgent;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Storage\VisitStore;

const SAFARI = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/18.0 Safari/605.1.15';
const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0';
const PHONE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36';

/** A small MaxMind DB file: 192.0.2.0/24 is in Spain and 2001:db8::/32 in Japan. */
function countriesFile(int $bits): string
{
    $text = static fn (string $t): string => chr(2 << 5 | strlen($t)) . $t;
    $number = static fn (int $n): string => chr(6 << 5 | 4) . pack('N', $n);
    $map = static fn (int $size): string => chr(7 << 5 | $size);
    $values = $map(1) . $text('country') . $map(1) . $text('iso_code') . $text('ES');
    $japan = strlen($values);
    // The keys are pointers to the ones of the first value.
    $values .= $map(1) . "\x20\x01" . $map(1) . "\x20\x0A" . $text('JP');
    $tree = [[null, null]];
    foreach ([[inet_pton('::192.0.2.0'), 120, 0], [inet_pton('2001:db8::'), 32, $japan]] as [$address, $length, $value]) {
        $node = 0;
        for ($i = 0; $i < $length; $i++) {
            $side = ord($address[$i >> 3]) >> (7 - ($i & 7)) & 1;
            if ($i === $length - 1) {
                $tree[$node][$side] = "v$value";
            } elseif ($tree[$node][$side] === null) {
                $tree[] = [null, null];
                $tree[$node][$side] = count($tree) - 1;
            }
            $node = $tree[$node][$side];
        }
    }
    $total = count($tree);
    $nodes = '';
    foreach ($tree as $sides) {
        [$left, $right] = array_map(static fn (int|string|null $side): int => match (true) {
            $side === null => $total,
            is_string($side) => $total + 16 + (int) substr($side, 1),
            default => $side,
        }, $sides);
        $nodes .= match ($bits) {
            24 => substr(pack('N', $left), 1) . substr(pack('N', $right), 1),
            28 => substr(pack('N', $left), 1) . chr($left >> 24 << 4 | $right >> 24) . substr(pack('N', $right), 1),
            32 => pack('NN', $left, $right),
        };
    }
    return $nodes . str_repeat("\0", 16) . $values . "\xAB\xCD\xEFMaxMind.com" . $map(3)
        . $text('node_count') . $number($total) . $text('record_size') . $number($bits) . $text('ip_version') . $number(6);
}

/** A line of the access log. */
function logLine(int $time, string $target, string $agent = SAFARI, int $status = 200, string $address = '192.0.2.7', string $referrer = '-', string $method = 'GET'): string
{
    return sprintf(
        "%s - - [%s] \"%s %s HTTP/2.0\" %d 512 \"%s\" \"%s\"\n",
        $address, gmdate('d/M/Y:H:i:s +0000', $time), $method, $target, $status, $referrer, $agent
    );
}

// Countries
foreach ([24, 28, 32] as $bits) {
    file_put_contents("$folder/countries.mmdb", countriesFile($bits));
    $countries = new Countries("$folder/countries.mmdb");
    same("countries with $bits bits", ['ES', null, 'JP', null, null], array_map($countries->find(...), [
        '192.0.2.200', '198.51.100.1', '2001:db8::1', '2001:db9::1', 'not an address',
    ]));
}

// Programs
$programs = [
    SAFARI => [null, 'desktop', 'Safari', 'macOS'], PHONE => [null, 'mobile', 'Chrome', 'Android'],
    'Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) Safari/604.1' => [null, 'tablet', 'Safari', 'iOS'],
    'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0 Safari/537.36 Edg/130.0' => [null, 'desktop', 'Edge', 'Windows'],
];
foreach ($programs as $text => $expected) {
    $agent = new UserAgent($text);
    same("program: $text", $expected, [$agent->bot(), $agent->device(), $agent->browser(), $agent->system()]);
}
foreach (['Mozilla/5.0 (compatible; Googlebot/2.1)' => 'Googlebot', 'curl/8.0' => 'curl', '-' => '(no user agent)'] as $text => $name) {
    same("bot: $text", $name, (new UserAgent($text))->bot());
}

// Reading of the log
$zone = new DateTimeZone('Atlantic/Azores');
$noon = (new DateTimeImmutable('2026-03-10 12:00', $zone))->getTimestamp();
$log = "$folder/access.log";
$visits = new Db(':memory:');
$visits->migrate("$root/sql/analytics");
$store = new VisitStore($visits);
$search = new SearchIndex($library);
$collector = new Collector(
    $store,
    new AccessLog($log, "$folder/access-{month}.gz", "$log.bkup"),
    new Countries("$folder/countries.mmdb"),
    '/music/',
    'www.example.com',
    $zone,
    $search->count(...),
    ['203.0.113.9']
);
$none = ['pageviews' => 0, 'searches' => 0, 'notfound' => 0, 'bots' => 0];
file_put_contents("$folder/access-Mar-2026.gz", gzencode(
    logLine($noon - 90000, '/music/albums/', referrer: 'https://www.example.org/list')
    . logLine($noon - 89999, '/music/nowplaying.json', status: 404)
    . "not a line\n"
));
file_put_contents($log, implode('', [
    logLine($noon, '/music/', referrer: 'https://example.com/music/albums/'),
    logLine($noon + 1, '/music/site.js?lang=ja&v=1'),
    logLine($noon + 2, '/music/nowplaying'),
    logLine($noon + 3, '/music/search/?q=lan&format=json'),
    logLine($noon + 5, '/music/search/?q=lanterns&format=json'),
    logLine($noon + 6, '/music/search/?q=lanterns'),
    // Another page of the same results is a page, not a search. Another order of a list is neither.
    logLine($noon + 7, '/music/search/?q=lanterns&in=song&page=2'),
    logLine($noon + 8, '/music/songs/?sort=plays-desc'),
    // Neither is what is played from a list
    logLine($noon + 9, '/music/song/the-lanterns/paper-boats/?play=1'),
    logLine($noon + 1700, '/music/songs/', status: 304),
    logLine($noon + 4000, '/music/songs/'),
    logLine($noon + 10, '/music/', PHONE, address: '2001:db8::5'),
    logLine($noon + 11, '/music/search/?q=no+such+thing', PHONE, address: '2001:db8::5'),
    logLine($noon + 12, '/music/nowplaying', PHONE, address: '2001:db8::5'),
    logLine($noon + 12, '/music/nothing/', status: 404),
    // A bot that says that it is a browser, and the owner
    logLine($noon + 12, '/music/albums/', FIREFOX, address: '198.51.100.3'),
    logLine($noon + 12, '/music/site.js?lang=de', FIREFOX, address: '198.51.100.3'),
    logLine($noon + 13, '/music/search/?q=lan', FIREFOX, address: '198.51.100.3'),
    logLine($noon + 14, '/music/radio/', FIREFOX),
    logLine($noon + 15, '/music/nowplaying?own', FIREFOX),
    logLine($noon + 16, '/music/charts/', FIREFOX),
    logLine($noon + 17, '/music/charts/', FIREFOX, address: '203.0.113.9'),
    logLine($noon + 18, '/music/nowplaying', FIREFOX, address: '203.0.113.9'),
    logLine($noon + 13, '/music/', 'Mozilla/5.0 (compatible; Googlebot/2.1)'),
    logLine($noon + 14, '/music/artists', status: 301),
    logLine($noon + 15, '/music/preferences', status: 303, method: 'POST'),
    logLine($noon + 16, '/music/admin/analytics/'),
    logLine($noon + 17, '/music/api/state', 'AppleMusicLibraryPanelAgent/1.0'),
    logLine($noon + 18, '/other/'),
    logLine($noon + 5000, '/music/genres/'),
]));
$now = $noon + 5030;
same('first reading', ['pageviews' => 8, 'searches' => 2, 'notfound' => 1, 'bots' => 1], $collector->run($now, 12));
same('the last minute waits', [], $visits->rows("SELECT 1 FROM dict WHERE value = '/music/genres/'"));
same('a line counts once', $none, $collector->run($now, 12));
same('days', [
    ['day' => 20260309, 'pageviews' => 1, 'visitors' => 1, 'sessions' => 1, 'bot_hits' => 0, 'notfound' => 0],
    ['day' => 20260310, 'pageviews' => 7, 'visitors' => 2, 'sessions' => 3, 'bot_hits' => 3, 'notfound' => 1],
], $visits->rows('SELECT * FROM daily'));
same('no address is kept', [], array_filter(
    $visits->rows('SELECT value FROM dict UNION ALL SELECT query FROM search UNION ALL SELECT value FROM state'),
    static fn (array $row): bool => (bool) preg_match('/192\.0\.2|2001:db8/', $row['value'])
));

// Who reads slowly counts when the script asks
$late = [logLine($noon + 5031, '/music/date/', FIREFOX, address: '198.51.100.9'), logLine($noon + 5100, '/music/nowplaying', FIREFOX, address: '198.51.100.9')];
file_put_contents($log, $late[0], FILE_APPEND);
same('a page that waits', ['pageviews' => 1] + $none, $collector->run($noon + 5095, 12));
same('it is among the bots', 3, $visits->value(
    "SELECT hits FROM bot JOIN dict ON dict.id = bot.name WHERE day = 20260310 AND value = 'disguised'"
));
file_put_contents($log, $late[1], FILE_APPEND);
same('it counts later', ['pageviews' => 1] + $none, $collector->run($noon + 5200, 12));

// After the day is over, its random value is deleted, but only when all its lines have been read
same('one salt', ['salt.20260310'], array_column($visits->rows("SELECT name FROM state WHERE name LIKE 'salt.%'"), 'name'));
$salt = $store->salt(20260310);
file_put_contents($log, logLine($noon + 5240, '/music/'), FILE_APPEND);
same('second reading', ['pageviews' => 1] + $none, $collector->run($noon + 6000, 12));
same('the same visitor and session', [3, 4], array_values($visits->rows('SELECT visitors, sessions FROM daily WHERE day = 20260310')[0]));
same('the same salt', $salt, $store->salt(20260310));
$collector->run($noon + 86400, 12);
same('no salt after the day', [], $visits->rows("SELECT name FROM state WHERE name = 'salt.20260310'"));
same('nothing waits after the day', [[], []], [$visits->rows('SELECT * FROM waiting'), $visits->rows('SELECT * FROM known')]);

// Reports
$reports = new Reports($visits, 'all', new DateTimeImmutable('2026-03-11', $zone), 'en');
$lists = [
    'pages' => ['/music/' => 3, '/music/songs/' => 2, '/music/albums/' => 1, '/music/date/' => 1, '/music/genres/' => 1, '/music/search/' => 3],
    'entry' => ['/music/' => 2, '/music/albums/' => 1, '/music/date/' => 1, '/music/songs/' => 1],
    'referrers' => ['example.org/list' => 1], 'channels' => ['direct' => 4, 'referral' => 1], 'countries' => ['' => 1, 'ES' => 2, 'JP' => 1], 'languages' => ['en' => 3, 'ja' => 1],
    'devices' => ['desktop' => 9, 'mobile' => 2], 'searches' => ['lanterns' => 1, 'no such thing' => 1],
    'searches_empty' => ['no such thing' => 1], 'notfound' => ['/music/nothing/' => 1], 'bots' => ['Googlebot' => 1, 'disguised' => 2],
];
foreach ($lists as $list => $expected) {
    $rows = array_column($reports->top($list, 15)['rows'], 'total', 'name');
    ksort($rows);
    ksort($expected);
    same("list: $list", $expected, $rows);
}
same('last reading', $noon + 86400, $reports->lastReading());

// Old visits are deleted, with their texts
$collector->run((new DateTimeImmutable('2026-09-10 12:00', $zone))->getTimestamp(), 6);
same('old visits', [20260310], array_column($visits->rows('SELECT day FROM daily'), 'day'));
same('old texts', [], $visits->rows("SELECT 1 FROM dict WHERE value IN ('example.org/list', '/music/albums/')"));

// Where visits come from: referrer, address, source that is kept and channel
$sources = [
    ['-', '', '', 'direct'],
    ['https://www.example.com/music/albums/', '', '', 'direct'],
    ['https://example.com/cv/', '', 'example.com/cv', 'referral'],
    ['https://example.com/musicians/', '', 'example.com/musicians', 'referral'],
    ['https://soundcloud.com/', '', 'soundcloud.com', 'referral'],
    ['https://soundcloud.com/', '?utm_source=SoundCloud.com/Some-One/', 'soundcloud.com/Some-One', 'referral'],
    ['-', '?utm_source=newsletter', 'newsletter', 'referral'],
    ['-', '?utm_source=%3Cb%3E', '', 'direct'],
    ['https://forum.example.org/topic/5?user=secret#last', '', 'forum.example.org/topic/5', 'referral'],
    ['https://www.google.co.uk/', '', 'google.co.uk', 'organic'],
    ['https://duckduckgo.com/', '', 'duckduckgo.com', 'organic'],
    ['https://uk.search.yahoo.com/search', '', 'uk.search.yahoo.com/search', 'organic'],
    ['https://mail.google.com/mail/u/0/', '', 'mail.google.com/mail/u/0', 'referral'],
    ['https://google.example.org/', '', 'google.example.org', 'referral'],
    ['android-app://com.google.android.googlequicksearchbox/', '', 'android-app://com.google.android.googlequicksearchbox', 'organic'],
    ['android-app://org.telegram.messenger/', '', 'android-app://org.telegram.messenger', 'referral'],
];
foreach ($sources as $i => [$referrer, $query, $source, $channel]) {
    $db = new Db(':memory:');
    $db->migrate("$root/sql/analytics");
    file_put_contents("$folder/source.log", logLine($noon, "/music/$query", referrer: $referrer)
        . logLine($noon + 1, '/music/nowplaying') . logLine($noon + 2, '/music/songs/', referrer: 'https://example.com/music/'));
    (new Collector(new VisitStore($db), new AccessLog("$folder/source.log"), null, '/music/', 'www.example.com', $zone, $search->count(...)))
        ->run($noon + 100, 12);
    $reports = new Reports($db, 'all', new DateTimeImmutable('2026-03-10', $zone), 'en');
    same("source $i: $referrer$query", [$source === '' ? [] : [$source], [$channel => 1]], [
        array_column($reports->top('referrers', 5)['rows'], 'name'),
        array_column($reports->top('channels', 5)['rows'], 'total', 'name'),
    ]);
}

// The server moves the lines: to the file that waits, and from there to the one of the month
$times = static fn (): array => array_column(iterator_to_array(
    (new AccessLog($log, "$folder/access-{month}.gz", "$log.bkup"))->read('/music/', $noon - 1, $noon + 100),
    false
), 'time');
[$one, $two, $three] = array_map(static fn (int $i): string => logLine($noon + $i, "/music/$i/"), [1, 2, 3]);
$moves = [
    'moved' => ['', $one . $two, $three], 'copied, not emptied yet' => ['', $one . $two, $one . $two . $three],
    'archived' => [$one . $two, '', $three], 'archived, not deleted yet' => [$one . $two, $one . $two, $three],
    'nothing new' => [$one . $two, $three, ''],
];
foreach ($moves as $case => [$month, $waiting, $current]) {
    file_put_contents("$folder/access-Mar-2026.gz", gzencode($month));
    file_put_contents("$log.bkup", $waiting);
    file_put_contents($log, $current);
    same("log: $case", [$noon + 1, $noon + 2, $noon + 3], $times());
}
$error = null;
try {
    foreach ((new AccessLog($log, '', "$log.bkup"))->read('/music/', $noon - 1, $noon + 100) as $request) {
        file_put_contents("$log.bkup", '');
    }
} catch (RuntimeException $exception) {
    $error = $exception::class;
}
same('log moved while it is read', RuntimeException::class, $error);

// A log that cannot be read changes nothing
$before = $store->get('read_until');
unlink($log);
$error = null;
try {
    $collector->run(time(), 12);
} catch (RuntimeException $exception) {
    $error = $exception::class;
}
same('no log', [RuntimeException::class, $before], [$error, $store->get('read_until')]);

// The language of a visitor is in the log once a day
$script = visit('site.js', query: ['lang' => 'es']);
same('script for a day', 1, preg_match('/^public, max-age=(\d+)$/', $script->headers['Cache-Control'], $match));
same('until midnight', true, (int) $match[1] <= 86400 + 3600);
