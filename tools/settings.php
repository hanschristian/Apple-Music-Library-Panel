<?php
/**
 * Takes settings, images, pages and descriptions of the owner from one copy of the website to another one,
 * without its database. tools/publish.sh --settings uses it (docs/publishing.md).
 *
 *   php tools/settings.php pack <folder> <thing>...   writes them in a folder. See src/Panel/Transfer.php
 *   php tools/settings.php plan <folder>              shows what that folder would change here
 *   php tools/settings.php apply <folder> <code>      changes it. The code is the one that plan gives
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Panel\Transfer;
use MusicLibrary\Render\PageCache;
use MusicLibrary\Storage\Db;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

ini_set('memory_limit', '512M');
$short = static function (mixed $value): string {
    $text = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return mb_strlen($text) > 160 ? mb_substr($text, 0, 159) . '…' : $text;
};
[, $do, $folder] = $argv + ['', '', ''];
$config = new Config();
try {
    $transfer = new Transfer(new Db($config->get('storage', 'database')), $config->get('storage', 'images'));
    if ($do === 'pack' && count($argv) > 3) {
        $transfer->pack(array_slice($argv, 3), $folder);
    } elseif ($do === 'plan' && $folder !== '') {
        ['changes' => $changes, 'code' => $code] = $transfer->plan($folder);
        foreach ($changes as $change) {
            printf("%-9s %s\n%s          now   %s\n", $change['state'], $change['name'],
                $change['old'] === null ? '' : "          was   {$short($change['old'])}\n", $short($change['new']));
        }
        echo $changes ? count($changes) . " changes. Code: $code" : 'Nothing would change.', PHP_EOL;
    } elseif ($do === 'apply' && count($argv) === 4) {
        $count = $transfer->apply($folder, $argv[3], time());
        (new PageCache($config->get('storage', 'cache')))->clear();
        echo "$count changes made.", PHP_EOL;
    } else {
        fwrite(STDERR, 'Usage: pack <folder> <thing>... | plan <folder> | apply <folder> <code>' . PHP_EOL);
        exit(1);
    }
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
