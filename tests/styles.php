<?php
/** Tests of how the styles are written, which docs/styles.md explains. run.php loads this file, which uses its functions. */
declare(strict_types=1);

use MusicLibrary\Render\Assets;

$files = [];
foreach (glob("$root/public/assets/css/*/*.css") as $file) {
    $files[] = substr($file, strlen("$root/public/assets/"));
}
$used = array_unique([...Assets::PANEL, ...Assets::EDITOR]);
same('every file of styles is used, and exists', [], [...array_diff($files, $used), ...array_diff($used, $files)]);

$letters = static fn (string $selector): string => trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($selector)));
foreach ([...array_map(Assets::path(...), $files), "$root/docs/site.css"] as $file) {
    $name = substr($file, strlen("$root/"));
    $problems = $properties = [];
    $isOpen = false;
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $i => $line) {
        $isRight = true;
        if (preg_match('~^/\* @(group .+|end) \*/$~', $line, $match)) {
            $isRight = $isOpen === ($match[1] === 'end');
            $isOpen = !$isOpen;
        } elseif (preg_match('/^\t+([a-z-][\w-]*): \S.*;$/', $line, $match)) {
            // Variables first, and the prefix of a browser does not count.
            $properties[] = str_starts_with($match[1], '--') ? "0$match[1]" : '1' . preg_replace('/^-webkit-/', '', $match[1]);
            $isRight = count($properties) < 2 || strcmp($properties[count($properties) - 2], end($properties)) <= 0;
        } elseif (preg_match('/^\t*([^\t@].*) \{$/', $line, $match)) {
            $selectors = array_map($letters, preg_split('/(\((?:[^()]|(?1))*\))(*SKIP)(*F)|, /', $match[1]));
            $sorted = $selectors;
            sort($sorted, SORT_STRING);
            $isRight = $isOpen && $selectors === $sorted;
            $properties = [];
        } else {
            $isRight = preg_match('~^(\t*(@.+ \{|/\* .+ \*/|[\w%, ]+ \{ .+; \})|\t+\})?$~', $line) === 1;
        }
        if (!$isRight) {
            $problems[] = $i + 1;
        }
    }
    same("style of $name, lines", [], $problems);
    same("groups of $name", false, $isOpen);
}
