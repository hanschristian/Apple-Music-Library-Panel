<?php
/**
 * Creates the database, or applies the schema files it does not have yet.
 *
 *   php tools/db_install.php [--database=FILE]
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Storage\Db;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

$file = getopt('', ['database:'])['database'] ?? (new Config())->get('storage', 'database');
$applied = (new Db($file))->migrate(dirname(__DIR__) . '/sql/sqlite');
echo $applied ? 'Applied: ' . implode(', ', $applied) : 'The database is up to date', PHP_EOL;
