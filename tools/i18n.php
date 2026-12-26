<?php
/**
 * Writes languages/<language>.php, which the website reads, from languages/<language>.po, and checks
 * the texts: en.po has all of them, so the other languages must have the same ones, with the same
 * {placeholders}. It ends with an error when something is wrong.
 *
 *   php tools/i18n.php           writes the files
 *   php tools/i18n.php --check   only checks, also that the files are up to date
 */
declare(strict_types=1);

use MusicLibrary\I18n\Languages;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require "$root/src/autoload.php";

$errors = [];

/** @return array<string, string|list<string>> */
function texts(string $file): array
{
    $entries = [];
    $key = $field = null;
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $number => $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (!preg_match('/^(?:(msgid|msgid_plural|msgstr|msgstr\[(\d)])\s+)?(".*")$/', $line, $match)) {
            throw new RuntimeException("$file:" . $number + 1 . ': not understood');
        }
        $text = json_decode($match[3], false, 2, JSON_THROW_ON_ERROR);
        $field = $match[1] ?: $field;
        if ($match[1] === 'msgid') {
            $key = $text;
        } elseif ($field === 'msgstr' && $key !== '') {
            $entries[$key] = ($entries[$key] ?? '') . $text;
        } elseif (str_starts_with((string) $field, 'msgstr[')) {
            $form = (int) $field[7];
            $entries[$key][$form] = ($entries[$key][$form] ?? '') . $text;
        }
    }
    return $entries;
}

/** @return list<string> */
function placeholders(string|array $text): array
{
    $forms = (array) $text;
    preg_match_all('/{\w+}/', end($forms), $match);
    sort($match[0]);
    return array_values(array_unique($match[0]));
}

$onlyCheck = in_array('--check', $argv, true);
$reference = texts("$root/languages/en.po");
foreach (array_keys(Languages::ALL) as $language) {
    $texts = texts("$root/languages/$language.po");
    foreach (array_diff_key($reference, $texts) as $key => $text) {
        $errors[] = "$language: missing $key";
    }
    foreach (array_diff_key($texts, $reference) as $key => $text) {
        $errors[] = "$language: not in en.po: $key";
    }
    foreach (array_intersect_key($texts, $reference) as $key => $text) {
        if (in_array('', (array) $text, true)) {
            $errors[] = "$language: empty $key";
        } elseif (placeholders($text) !== placeholders($reference[$key])) {
            $errors[] = "$language: other placeholders in $key";
        }
    }
    $code = "<?php\n// Written by tools/i18n.php from $language.po. Do not edit.\nreturn " . var_export($texts, true) . ";\n";
    $file = "$root/languages/$language.php";
    if (!$onlyCheck) {
        file_put_contents($file, $code);
    } elseif (!is_file($file) || file_get_contents($file) !== $code) {
        $errors[] = "$language: $language.php is not up to date";
    }
}
echo implode('', array_map(static fn (string $error): string => "$error\n", $errors));
printf("%d texts, %d languages, %d errors\n", count($reference), count(Languages::ALL), count($errors));
exit($errors ? 1 : 0);
