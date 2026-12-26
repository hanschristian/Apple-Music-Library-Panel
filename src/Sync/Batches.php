<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use MusicLibrary\Storage\AgentStore;

/** The records of one synchronisation of the agent. */
final class Batches implements Source
{
    /** @var array<string, list<int>> numbers of the batches by kind */
    private readonly array $parts;

    public function __construct(private readonly AgentStore $store, private readonly string $sync)
    {
        $this->parts = $store->batches($sync);
    }

    public function has(string $kind): bool
    {
        return isset($this->parts[$kind]);
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_map(strval(...), array_keys($this->parts));
    }

    public function count(): int
    {
        return array_sum(array_map(count(...), $this->parts));
    }

    public function records(string $kind): iterable
    {
        foreach ($this->parts[$kind] ?? [] as $part) {
            foreach (explode("\n", (string) gzdecode($this->store->batch($this->sync, $part))) as $line) {
                if ($line !== '') {
                    yield json_decode($line, true, 64, JSON_THROW_ON_ERROR);
                }
            }
        }
    }
}
