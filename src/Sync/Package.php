<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use JsonException;
use UnexpectedValueException;

/** Folder with one .jsonl file per kind of record: one JSON object per line. */
final class Package
{
    public function __construct(private readonly string $folder)
    {
    }

    public function has(string $kind): bool
    {
        return is_file($this->file($kind));
    }

    /** @return iterable<array<string, mixed>> nothing when the package does not have the file */
    public function records(string $kind): iterable
    {
        if (!$this->has($kind)) {
            return;
        }
        $handle = fopen($this->file($kind), 'rb');
        try {
            for ($number = 1; ($line = fgets($handle)) !== false; $number++) {
                if (trim($line) === '') {
                    continue;
                }
                try {
                    yield json_decode($line, true, 64, JSON_THROW_ON_ERROR);
                } catch (JsonException $error) {
                    throw new UnexpectedValueException("$kind.jsonl, line $number: {$error->getMessage()}");
                }
            }
        } finally {
            fclose($handle);
        }
    }

    private function file(string $kind): string
    {
        return $this->folder . '/' . $kind . '.jsonl';
    }
}
