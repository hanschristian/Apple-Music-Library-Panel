<?php
/**
 * Opens a backup in a new folder, and checks that its databases are sound. Nothing that is in use changes.
 *
 *   php tools/backup_restore.php --new-key=FOLDER        makes the key and the certificate, only once
 *   php tools/backup_restore.php --key=FOLDER BACKUP NEW_FOLDER
 */
declare(strict_types=1);

use MusicLibrary\Sync\Backup;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

ini_set('memory_limit', '512M');
$options = getopt('', ['new-key:', 'key:'], $next);
[$file, $folder] = array_slice($argv, $next) + [null, null];
try {
    if (isset($options['new-key'])) {
        Backup::newKey(rtrim($options['new-key'], '/'));
        echo 'Keep a copy of backup-key.pem in a password manager: without it no backup can be opened.', PHP_EOL;
        exit(0);
    }
    if (!isset($options['key']) || $folder === null) {
        fwrite(STDERR, 'Usage: php tools/backup_restore.php --key=FOLDER BACKUP NEW_FOLDER' . PHP_EOL);
        exit(2);
    }
    $key = rtrim($options['key'], '/');
    $names = Backup::restore($file, "$key/backup-key.pem", "$key/backup-certificate.pem", rtrim($folder, '/'));
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
printf("%d files, and the databases are sound.\n", count($names));
