<?php
/**
 * Makes now all the light copies of the images that the pages use, instead of each one on its first visit,
 * and deletes the ones that are no longer needed (docs/website.md). The images themselves do not change.
 *
 *   php tools/image_copies.php
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Render\ImageCopies;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

$config = new Config();
$copies = new ImageCopies(rtrim($config->get('storage', 'images'), '/'), $config->get('storage', 'cache'));
$totals = $copies->makeAll();
echo "{$totals['images']} images, {$totals['made']} copies made, {$totals['deleted']} deleted.\n";
