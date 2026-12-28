<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

/** Changes of the links of a menu: see Render\Menu. A link is known by its place: 0.2 is the third one of the first column. */
final class MenuEditor
{
    /** The links that are not in a column, instead of its number. */
    public const LINE = 'line';

    /** What the list of pages gives for an address that is not in it. */
    public const OTHER = 'other';

    private const MOST_COLUMNS = 6;
    private const MOST_LINKS = 60;

    /** @param array{columns: list<array<string, mixed>>, line: list<array<string, mixed>>} $data from Menu::data() */
    public function __construct(public array $data, private readonly string $language)
    {
    }

    /**
     * Writes the titles of the columns, and the pages and the texts of the links. An empty text is the default one.
     *
     * @param array<mixed> $form
     * @param array<string, string> $targets pages that can be linked, from Menu::targets()
     */
    public function write(array $form, array $targets): void
    {
        foreach ($this->data['columns'] as $i => $column) {
            $this->setText($this->data['columns'][$i]['titles'], $form['title'][$i] ?? null);
        }
        foreach ($this->lists() as $list) {
            $links = &$this->list($list);
            foreach (array_keys($links) as $j) {
                $this->setText($links[$j]['texts'], $form['text'][$list][$j] ?? null);
                $to = $form['to'][$list][$j] ?? null;
                $links[$j]['to'] = is_string($to) && isset($targets[$to]) ? $to : $links[$j]['to'];
            }
            unset($links);
        }
    }

    /** @param string $do name of the change and what it is about, separated by colons */
    public function apply(string $do): void
    {
        [$name, $what, $list, $index] = explode(':', $do) + ['', '', '', ''];
        [$from, $at] = explode('.', $what) + ['', ''];
        $from = (string) $from;
        if (in_array($name, ['left', 'right', 'drop'], true)) {
            $this->changeColumn($name, (int) $from);
            return;
        }
        if (!$this->isList($from) || !isset($this->list($from)[(int) $at])) {
            return;
        }
        $at = (int) $at;
        $lists = $this->lists();
        $place = array_search($from, $lists, true);
        if ($name === 'remove') {
            array_splice($this->list($from), $at, 1);
        } elseif ($name === 'place' && $this->isList($list)) {
            $this->move($from, $at, $list, (int) $index);
        } elseif ($name === 'up' && ($at > 0 || $place > 0)) {
            // From the top of a column, a link goes to the end of the one before.
            $at > 0 ? $this->move($from, $at, $from, $at - 1) : $this->move($from, $at, $lists[$place - 1], PHP_INT_MAX);
        } elseif ($name === 'down') {
            $isLast = $at === count($this->list($from)) - 1;
            if (!$isLast || isset($lists[$place + 1])) {
                $isLast ? $this->move($from, $at, $lists[$place + 1], 0) : $this->move($from, $at, $from, $at + 1);
            }
        }
    }

    public function addColumn(string $title): bool
    {
        if (count($this->data['columns']) >= self::MOST_COLUMNS) {
            return false;
        }
        $this->data['columns'][] = ['name' => null, 'titles' => $title === '' ? [] : [$this->language => $title], 'links' => []];
        return true;
    }

    public function addLink(string $list, string $to, string $text): bool
    {
        $total = array_sum(array_map(fn (string $l): int => count($this->list($l)), $this->lists()));
        if (!$this->isList($list) || $total >= self::MOST_LINKS) {
            return false;
        }
        $this->list($list)[] = ['to' => $to, 'texts' => $text === '' ? [] : [$this->language => $text]];
        return true;
    }

    private function changeColumn(string $name, int $i): void
    {
        if (!isset($this->data['columns'][$i])) {
            return;
        }
        $column = array_splice($this->data['columns'], $i, 1);
        if ($name !== 'drop') {
            array_splice($this->data['columns'], max(0, $name === 'left' ? $i - 1 : $i + 1), 0, $column);
        }
    }

    private function move(string $from, int $at, string $to, int $index): void
    {
        $link = array_splice($this->list($from), $at, 1);
        $list = &$this->list($to);
        array_splice($list, max(0, min($index, count($list))), 0, $link);
    }

    /** @return list<string> */
    private function lists(): array
    {
        return [...array_map(strval(...), array_keys($this->data['columns'])), self::LINE];
    }

    private function isList(string $list): bool
    {
        return in_array($list, $this->lists(), true);
    }

    /** @return list<array<string, mixed>> */
    private function &list(string $list): array
    {
        if ($list === self::LINE) {
            return $this->data['line'];
        }
        return $this->data['columns'][(int) $list]['links'];
    }

    /** @param array<string, string> $texts by language */
    private function setText(array &$texts, mixed $text): void
    {
        if (!is_string($text)) {
            return;
        }
        $text = (new Field('text', null, 0, 100))->read($text);
        if ($text === '') {
            unset($texts[$this->language]);
        } else {
            $texts[$this->language] = $text;
        }
    }
}
