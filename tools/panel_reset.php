<?php
/**
 * Deletes the account of the control panel, with its passkeys and sessions, when nobody can enter any
 * more. The next visit to the panel creates a new one. The website and its settings stay as they are.
 *
 *   php tools/panel_reset.php [--database=FILE]
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Storage\AccountStore;
use MusicLibrary\Storage\Db;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

$database = getopt('', ['database:'])['database'] ?? (new Config())->get('storage', 'database');
if (!is_file($database)) {
    fwrite(STDERR, 'The database does not exist.' . PHP_EOL);
    exit(2);
}
$db = new Db($database);
$db->migrate(dirname(__DIR__) . '/sql/sqlite');
(new AccountStore($db))->clear();
echo 'The account is deleted. Visit the control panel to create a new one.' . PHP_EOL;
