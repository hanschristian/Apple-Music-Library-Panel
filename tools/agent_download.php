<?php
/**
 * Writes the download of the Mac agent, the same one that the control panel gives. It has the token inside.
 *
 *   php tools/agent_download.php [--language=en] FILE
 */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\I18n\Translator;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Sync\Download;
use MusicLibrary\Sync\Token;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

$options = getopt('', ['language:'], $next);
$file = $argv[$next] ?? null;
$config = new Config();
$secret = $config->get('security', 'session_secret');
if ($file === null || strlen($secret) < 32) {
    fwrite(STDERR, 'Usage: php tools/agent_download.php [--language=en] FILE' . PHP_EOL . 'session_secret has to be set.' . PHP_EOL);
    exit(2);
}
$db = new Db($config->get('storage', 'database'));
$db->migrate(dirname(__DIR__) . '/sql/sqlite');
umask(0077);
file_put_contents($file, Download::make(
    rtrim($config->get('site', 'base_url'), '/') . $config->get('site', 'base_path', '/music/'),
    (new Token(new AgentStore($db), $secret))->value(),
    (new Translator($options['language'] ?? $config->get('site', 'default_language', 'en')))->section('panel.program.'),
    time()
));
