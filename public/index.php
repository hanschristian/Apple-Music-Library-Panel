<?php
/**
 * Entry of the website. For development, from the project folder:
 *
 *   php -S localhost:8000 public/index.php
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Install\Installer;
use MusicLibrary\Render\App;
use MusicLibrary\Render\Request;

require dirname(__DIR__) . '/src/autoload.php';

ini_set('display_errors', '0');
ini_set('zlib.output_compression', '0');
$config = new Config();
$app = $config->isInstalled() ? new App($config) : new Installer(dirname(__DIR__));
$request = Request::current();
try {
    $response = $app->handle($request);
} catch (Throwable $error) {
    error_log((string) $error);
    $response = $app->failure($request);
}
$response->send($app->base());
