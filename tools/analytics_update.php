<?php
/**
 * Adds the new lines of the access log to the visits that the control panel shows. For a cron job of
 * the server (docs/analytics.md). It writes nothing when everything goes well, unless --verbose is given.
 *
 *   php tools/analytics_update.php [--verbose] [--own=ADDRESS]
 *
 * --own leaves out the visits from an IP address, and can be repeated. The address is not kept.
 */
declare(strict_types=1);

use MusicLibrary\Analytics\AccessLog;
use MusicLibrary\Analytics\Collector;
use MusicLibrary\Analytics\Countries;
use MusicLibrary\Config;
use MusicLibrary\Storage\CommentStore;
use MusicLibrary\Storage\ComparisonStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\ReactionStore;
use MusicLibrary\Storage\RecommendationStore;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Storage\VisitStore;
use MusicLibrary\Storage\VoteStore;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require "$root/src/autoload.php";

$config = new Config();
$file = $config->get('storage', 'analytics');
$log = $config->get('storage', 'access_log');
if ($file === '' || $log === '') {
    fwrite(STDERR, 'Set analytics and access_log in the section [storage] of config.ini.' . PHP_EOL);
    exit(2);
}
// Only one at a time.
$lock = fopen("$file.lock", 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}
$now = time();
$library = new Db($config->get('storage', 'database'));
$library->migrate("$root/sql/sqlite");
$settings = (new SettingsStore($library))->all();
foreach ([CommentStore::class, VoteStore::class, RecommendationStore::class, ReactionStore::class, ComparisonStore::class] as $store) {
    (new $store($library))->purge($now);
}
$search = new SearchIndex($library);
$db = new Db($file);
$db->migrate("$root/sql/analytics");
$visits = new VisitStore($db);

// The list of countries changes every month. If it cannot be brought, the one that there is goes on.
$places = dirname($file) . '/countries.mmdb';
$isOld = !is_file($places) || gmdate('Y-m', (int) filemtime($places)) < gmdate('Y-m', $now);
if ($isOld && (int) $visits->get('countries_at') < $now - 86400) {
    $visits->set('countries_at', $now);
    if (!Countries::download($places, $now)) {
        fwrite(STDERR, 'The list of countries could not be downloaded. It is tried again tomorrow.' . PHP_EOL);
    }
}

$options = getopt('', ['verbose', 'own:']);
try {
    $added = (new Collector(
        $visits,
        new AccessLog(
            $log,
            $config->get('storage', 'access_log_archive'),
            $config->get('storage', 'access_log_rotated')
        ),
        is_file($places) ? new Countries($places) : null,
        $config->get('site', 'base_path', '/music/'),
        (string) parse_url($config->get('site', 'base_url'), PHP_URL_HOST),
        new DateTimeZone($settings['site.timezone'] ?? 'UTC'),
        $search->count(...),
        (array) ($options['own'] ?? [])
    ))->run($now, (int) ($settings['analytics.retention_months'] ?? 12));
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
if (isset($options['verbose'])) {
    foreach ($added as $name => $total) {
        printf("%-10s %d\n", $name, $total);
    }
}
