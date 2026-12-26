<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

/** Changes of the blocks of a page. */
final class LayoutEditor
{
    /** @param array{left: list<array<string, mixed>>, right: list<array<string, mixed>>} $columns */
    public function __construct(public array $columns)
    {
    }

    /**
     * Puts a block in a place, wherever it was before.
     *
     * @param array<string, mixed> $new the block, when it is not on the page yet
     */
    public function place(string $block, string $column, int $index, array $new = []): void
    {
        $item = $this->remove($block) ?? ($new + ['block' => $block, 'enabled' => true]);
        array_splice($this->columns[$column], max(0, min($index, count($this->columns[$column]))), 0, [$item]);
    }

    /** @return array<string, mixed>|null the block, when it was on the page */
    public function remove(string $block): ?array
    {
        $place = $this->find($block);
        return $place === null ? null : array_splice($this->columns[$place[0]], $place[1], 1)[0];
    }

    /** @param int $by -1 is up and 1 is down */
    public function move(string $block, int $by): void
    {
        $place = $this->find($block);
        if ($place !== null) {
            $this->place($block, $place[0], $place[1] + $by);
        }
    }

    /** Moves a block to the end of the other column. */
    public function cross(string $block): void
    {
        $place = $this->find($block);
        if ($place !== null) {
            $this->place($block, $place[0] === 'left' ? 'right' : 'left', PHP_INT_MAX);
        }
    }

    public function set(string $block, string $name, int|bool $value): void
    {
        $place = $this->find($block);
        if ($place !== null) {
            $this->columns[$place[0]][$place[1]][$name] = $value;
        }
    }

    /** @return array{0: string, 1: int}|null */
    private function find(string $block): ?array
    {
        foreach ($this->columns as $column => $items) {
            $index = array_search($block, array_column($items, 'block'), true);
            if ($index !== false) {
                return [$column, $index];
            }
        }
        return null;
    }
}
