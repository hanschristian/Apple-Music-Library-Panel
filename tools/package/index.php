<?php
/**
 * Opens the program, which is outside the public folder. This file has to work with any version of PHP.
 *
 * It looks for the folder of the program beside each of the folders that this one is inside of.
 * If you change its name, write the new one here.
 */
$name = 'music-library-panel';
$program = '';
for ($folder = __DIR__; $program === '' && dirname($folder) !== $folder; $folder = dirname($folder)) {
    if (@is_file(dirname($folder) . "/$name/app/public/index.php")) {
        $program = dirname($folder) . "/$name/app/public/index.php";
    }
}
if ($program === '' || PHP_VERSION_ID < 80100) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/not-ready.html');
    exit;
}
require $program;
