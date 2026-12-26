<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

/** Records of docs/import-format.md, by kind. */
interface Source
{
    public function has(string $kind): bool;

    /** @return iterable<array<string, mixed>> nothing when there are none of the kind */
    public function records(string $kind): iterable;
}
