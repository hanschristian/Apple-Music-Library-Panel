<?php
/**
 * Loads an import package (docs/import-format.md) into the database, which is created if needed.
 *
 *   php tools/db_import.php [--database=FILE] [--replace] FOLDER
 *   php tools/db_import.php sample           the invented library, for development
 *
 * What was changed in the control panel stays. With --replace, the package goes before it.
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Render\PageCache;
use MusicLibrary\Storage\Db;
use MusicLibrary\Sync\Importer;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

// About 110 MB for 9,000 songs and 220,000 plays.
ini_set('memory_limit', '512M');
$options = getopt('', ['database:', 'replace'], $next);
$folder = $argv[$next] ?? null;
if ($folder === null) {
    fwrite(STDERR, 'Usage: php tools/db_import.php [--database=FILE] [--replace] FOLDER' . PHP_EOL);
    exit(2);
}
$config = new Config();
$db = new Db($options['database'] ?? $config->get('storage', 'database'));
$db->migrate(dirname(__DIR__) . '/sql/sqlite');
foreach ((new Importer($db))->import($folder, isset($options['replace'])) as $name => $total) {
    printf("%-14s %d\n", $name, $total);
}
// The pages of the website are written again with the new data.
(new PageCache($config->get('storage', 'cache')))->clear();
