<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\SearchQuery;
use MusicLibrary\Sync\Text;

/** The part of a page that has the words of a search, with the words marked. */
final class Excerpt
{
    /** Words around the ones that are looked for. */
    private const LENGTH = 24;

    /** @var list<array{0: string, 1: int}> words of the text, with where they start */
    private readonly array $tokens;

    /** @var array<int, int> number of the word of the search by position */
    private readonly array $found;

    private readonly int $words;

    /** @param string $text plain */
    public function __construct(private readonly string $text, private readonly SearchQuery $query)
    {
        preg_match_all(Text::wordPattern(), $text, $match, PREG_OFFSET_CAPTURE);
        $this->tokens = $match[0];
        $this->found = $query->positions(array_map(static fn (array $m): string => Text::words($m[0]), $match[0]));
        $this->words = count(array_unique($this->found));
    }

    /** How many of the words of the search it has. */
    public function words(): int
    {
        return $this->words;
    }

    public function html(): string
    {
        [$first, $last] = $this->part();
        $start = $first === 0 ? 0 : $this->tokens[$first][1];
        $isEnd = $last === count($this->tokens) - 1;
        $end = $isEnd ? strlen($this->text) : $this->tokens[$last][1] + strlen($this->tokens[$last][0]);
        $html = $first === 0 ? '' : '… ';
        $marked = false;
        $at = $start;
        for ($i = $first; $i <= $last; $i++) {
            [$word, $from] = $this->tokens[$i];
            if (isset($this->found[$i]) !== $marked) {
                $html .= View::e(substr($this->text, $at, $from - $at)) . ($marked ? '' : '<mark>');
                $at = $from;
            }
            $marked = isset($this->found[$i]);
            if ($marked && !isset($this->found[$i + 1])) {
                $html .= View::e(substr($this->text, $at, $from + strlen($word) - $at)) . '</mark>';
                $at = $from + strlen($word);
                $marked = false;
            }
        }
        return $html . View::e(substr($this->text, $at, max(0, $end - $at))) . ($isEnd ? '' : ' …');
    }

    /** @return array{0: int, 1: int} the part with more of the words: first and last position */
    private function part(): array
    {
        $most = 0;
        $best = 0;
        foreach (array_keys($this->found) as $start) {
            $here = [];
            for ($i = $start; $i < $start + self::LENGTH; $i++) {
                if (isset($this->found[$i])) {
                    $here[$this->found[$i]] = true;
                }
            }
            if (count($here) > $most) {
                [$most, $best] = [count($here), $start];
            }
        }
        $first = max(0, $best - 5);
        return [$first, min(count($this->tokens) - 1, $first + self::LENGTH)];
    }
}
