<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** Order of a list: a column and a direction, written "plays-desc" in the addresses. */
final class Order
{
    /** Columns of each list that can be sorted, with what they have: it says which direction goes first. */
    public const COLUMNS = [
        'songs' => [
            'title' => 'text', 'artist' => 'text', 'album' => 'text', 'year' => 'date', 'time' => 'number',
            'plays' => 'number', 'heard' => 'date',
        ],
        'albums' => ['added' => 'date', 'year' => 'date', 'name' => 'text', 'artist' => 'text', 'plays' => 'number'],
        'artists' => ['name' => 'text', 'albums' => 'number', 'songs' => 'number', 'plays' => 'number'],
        'countries' => ['name' => 'text', 'artists' => 'number', 'plays' => 'number'],
        'loved' => [
            'title' => 'text', 'artist' => 'text', 'album' => 'text', 'year' => 'date', 'time' => 'number', 'plays' => 'number',
            'heard' => 'date', 'source' => 'text',
        ],
        'playlist' => ['position' => 'place'],
        'stations' => ['name' => 'text', 'plays' => 'number', 'listened' => 'number', 'heard' => 'date'],
        'terms' => ['name' => 'text', 'songs' => 'number', 'plays' => 'number'],
    ];

    /** What is sorted from the largest or newest to the smallest or oldest first. */
    private const LARGEST_FIRST = ['date', 'number'];

    /** @param string $kind text, date, number or place */
    private function __construct(
        public readonly string $column,
        public readonly string $kind,
        public readonly bool $descending,
    ) {
    }

    /**
     * @param array<string, string> $columns some of COLUMNS
     * @param bool|null $descending null: the direction that goes first
     */
    public static function by(string $column, array $columns, ?bool $descending = null): self
    {
        $kind = $columns[$column];
        return new self($column, $kind, $descending ?? in_array($kind, self::LARGEST_FIRST, true));
    }

    /** @param array<string, string> $columns @return list<self> every order of these columns, each one first in its usual direction */
    public static function all(array $columns): array
    {
        $orders = [];
        foreach (array_keys($columns) as $column) {
            $order = self::by($column, $columns);
            array_push($orders, $order, self::by($column, $columns, !$order->descending));
        }
        return $orders;
    }

    /**
     * @param string $text such as plays-desc
     * @param array<string, string> $columns
     */
    public static function from(string $text, array $columns): ?self
    {
        return preg_match('~^([a-z]+)-(asc|desc)$~', $text, $match) && isset($columns[$match[1]])
            ? self::by($match[1], $columns, $match[2] === 'desc')
            : null;
    }

    /** The order that a press on a column asks for: the other direction when it is already sorted by it. */
    public function pressed(string $column, array $columns): self
    {
        return self::by($column, $columns, $column === $this->column ? !$this->descending : null);
    }

    public function direction(): string
    {
        return $this->descending ? 'desc' : 'asc';
    }

    public function __toString(): string
    {
        return "$this->column-{$this->direction()}";
    }

    /** @param string $sql with %1$s where the direction goes */
    public function sql(string $sql): string
    {
        return sprintf($sql, strtoupper($this->direction()));
    }
}
