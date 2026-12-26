<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use InvalidArgumentException;

/**
 * The importers. Each one reads one kind of file and gives its records in the import format, so the rest
 * of the program does not know where they come from. Described in docs/import-format.md.
 */
final class Sources
{
    /** Importer by the extension of the file. A folder is a package. */
    private const FILES = ['csv' => CsvFile::class, 'json' => LastfmFile::class];

    public static function open(string $path): Source
    {
        if (is_dir($path)) {
            return new Package($path);
        }
        if (!is_file($path)) {
            throw new InvalidArgumentException("Not found: $path");
        }
        $importer = self::FILES[strtolower(pathinfo($path, PATHINFO_EXTENSION))]
            ?? throw new InvalidArgumentException("No importer reads this file: $path");
        return new $importer($path);
    }
}
