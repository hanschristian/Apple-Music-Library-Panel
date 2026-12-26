<?php
/**
 * Makes an encrypted backup in the folder of the section [backup] of config.ini, and deletes the oldest
 * ones. For a cron job of the server (docs/publishing.md). It writes nothing when everything goes well,
 * unless --verbose is given.
 *
 *   php tools/backup.php [--verbose]
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Sync\Backup;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

ini_set('memory_limit', '512M');
try {
    $file = Backup::make(new Config(), time());
} catch (Throwable $error) {
    fwrite(STDERR, 'There is no new backup. ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
if (isset(getopt('', ['verbose'])['verbose'])) {
    printf("%s  %.1f MB\n", $file, filesize($file) / 1048576);
}
