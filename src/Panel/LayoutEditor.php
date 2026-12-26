<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\Render\Layout;

/** Changes of the rows and blocks of a page. A row that loses its last block goes away. */
final class LayoutEditor
{
    /** @var list<array{size: string, columns: list<list<array<string, mixed>>>, own?: bool, isNew: bool}> isNew: it had no blocks */
    private array $rows;

    /** @param list<array{size: string, columns: list<list<array<string, mixed>>>}> $rows from Layout::withTexts() */
    public function __construct(array $rows)
    {
        $this->rows = array_map(
            static fn (array $row): array => $row + ['isNew' => array_filter($row['columns']) === []],
            $rows
        );
    }

    /** @return list<array{size: string, columns: list<list<array<string, mixed>>>, own?: bool}> */
    public function rows(): array
    {
        $rows = array_filter($this->rows, static fn (array $r): bool => $r['isNew'] || array_filter($r['columns']));
        return array_values(array_map(static fn (array $r): array => array_diff_key($r, ['isNew' => true]), $rows));
    }

    /**
     * Puts a block in a place, wherever it was before.
     *
     * @param array<string, mixed> $new the block, when it is not on the page yet
     */
    public function place(string $block, int $row, int $column, int $index, array $new = []): void
    {
        if (!isset($this->rows[$row]['columns'][$column])) {
            return;
        }
        $item = $this->remove($block) ?? ($new + ['block' => $block]);
        $place = &$this->rows[$row]['columns'][$column];
        array_splice($place, max(0, min($index, count($place))), 0, [$item]);
    }

    /** Puts a block in a row of its own. @param array<string, mixed> $new */
    public function placeAlone(string $block, int $row, array $new = []): void
    {
        $item = $this->remove($block) ?? ($new + ['block' => $block]);
        unset($item['half']);
        $this->addRow($row, [$item]);
    }

    /** Puts a block under the header, in its column or in a row of its own. @param array<string, mixed> $new */
    public function add(string $block, array $new = []): void
    {
        [$row, $column, $index] = $this->find('header') ?? [-1, 0, 0];
        if ($row >= 0 && $this->rows[$row]['size'] !== Layout::FULL) {
            $this->place($block, $row, $column, $index + 1, $new);
        } else {
            $this->placeAlone($block, $row + 1, $new);
        }
    }

    /** @return array<string, mixed>|null the block, when it was on the page */
    public function remove(string $block): ?array
    {
        $place = $this->find($block);
        return $place === null ? null : array_splice($this->rows[$place[0]]['columns'][$place[1]], $place[2], 1)[0];
    }

    /** Up or down in its column and, at its end, to the same column of the next row. @param int $by -1 is up and 1 is down */
    public function move(string $block, int $by): void
    {
        [$row, $column, $index] = $this->find($block) ?? [0, 0, 0];
        $inside = isset($this->rows[$row]['columns'][$column][$index + $by]);
        if ($inside) {
            $this->place($block, $row, $column, $index + $by);
        } elseif (isset($this->rows[$row + $by])) {
            $column = min($column, count($this->rows[$row + $by]['columns']) - 1);
            $this->place($block, $row + $by, $column, $by > 0 ? 0 : PHP_INT_MAX);
        }
    }

    /** Moves a block to the end of the next column of its row. */
    public function cross(string $block): void
    {
        [$row, $column] = $this->find($block) ?? [0, 0];
        $this->place($block, $row, ($column + 1) % max(1, count($this->rows[$row]['columns'] ?? [])), PHP_INT_MAX);
    }

    /** Whether a block shares the width of its column, when it is wide, or takes all of it. */
    public function toggleHalf(string $block): void
    {
        [$row, $column, $index] = $this->find($block) ?? [-1, 0, 0];
        if ($row >= 0) {
            $item = &$this->rows[$row]['columns'][$column][$index];
            $item = isset($item['half']) ? array_diff_key($item, ['half' => true]) : $item + ['half' => true];
        }
    }

    public function set(string $block, string $name, int $value): void
    {
        $place = $this->find($block);
        if ($place !== null) {
            $this->rows[$place[0]]['columns'][$place[1]][$place[2]][$name] = $value;
        }
    }

    /** @return array{0: int, 1: int, 2: int}|null row, column and position */
    public function find(string $block): ?array
    {
        foreach ($this->rows as $row => ['columns' => $columns]) {
            foreach ($columns as $column => $items) {
                $index = array_search($block, array_column($items, 'block'), true);
                if ($index !== false) {
                    return [$row, $column, $index];
                }
            }
        }
        return null;
    }

    // Rows

    /** @param list<array<string, mixed>> $blocks */
    public function addRow(int $at, array $blocks = []): void
    {
        $row = ['size' => Layout::FULL, 'columns' => [$blocks], 'isNew' => $blocks === []];
        array_splice($this->rows, max(0, min($at, count($this->rows))), 0, [$row]);
    }

    public function removeRow(int $row): void
    {
        if (isset($this->rows[$row])) {
            array_splice($this->rows, $row, 1);
        }
    }

    /** Moves a row to the gap before the row $to. */
    public function moveRow(int $row, int $to): void
    {
        if (isset($this->rows[$row])) {
            $moved = array_splice($this->rows, $row, 1);
            array_splice($this->rows, max(0, min($to > $row ? $to - 1 : $to, count($this->rows))), 0, $moved);
        }
    }

    /** Changes the columns of a row. The blocks of a row of one column are dealt out among the new ones. */
    public function resize(int $row, string $size): void
    {
        if (!isset($this->rows[$row], Layout::ROWS[$size])) {
            return;
        }
        $columns = $this->rows[$row]['columns'];
        $total = Layout::ROWS[$size];
        if (count($columns) === 1 && $total > 1) {
            $blocks = $columns[0];
            $columns = array_fill(0, $total, []);
            foreach ($blocks as $n => $block) {
                $columns[$n % $total][] = $block;
            }
        }
        $this->rows[$row]['columns'] = Layout::fit($columns, $size);
        $this->rows[$row]['size'] = $size;
    }

    /** Deals out the blocks of a row in another way. @param list<list<string>> $names of the blocks of each column */
    public function arrange(int $row, array $names): void
    {
        $columns = $this->rows[$row]['columns'] ?? [];
        $blocks = array_column(array_merge(...$columns, ...[[]]), null, 'block');
        $all = array_merge(...$names, ...[[]]);
        if (count($names) !== count($columns) || count($all) !== count($blocks) || array_diff_key($blocks, array_flip($all))) {
            return;
        }
        $this->rows[$row]['columns'] = array_map(
            static fn (array $column): array => array_map(static fn (string $name): array => $blocks[$name], $column),
            $names
        );
    }
}
