<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\Text;

/**
 * What a visitor asks for: words, or phrases between quotes. A word is a list of tokens, because
 * "AC/DC" has two, and a text in Japanese has one for each character.
 */
final class SearchQuery
{
    private const MAX_WORDS = 10;

    /** Words of one letter, and those in quotes, are looked for whole. The others can be the start of a word. */
    private const SHORT = 2;

    /** @param list<array{tokens: list<string>, whole: bool}> $words */
    private function __construct(public readonly array $words)
    {
    }

    public static function from(string $text): self
    {
        $words = [];
        preg_match_all('/["“”«»]([^"“”«»]+)["“”«»]|[^\s"“”«»]+/u', $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            $tokens = Text::tokens($match[1] ?? $match[0]);
            if ($tokens) {
                $isShort = mb_strlen(end($tokens)) < self::SHORT;
                $words[implode(' ', $tokens)] ??= ['tokens' => $tokens, 'whole' => isset($match[1]) || $isShort];
            }
        }
        return new self(array_slice(array_values($words), 0, self::MAX_WORDS));
    }

    public function isEmpty(): bool
    {
        return !$this->words;
    }

    /** The words, one after another, as they are in SearchEntry names. */
    public function text(): string
    {
        return implode(' ', array_map(self::plain(...), $this->words));
    }

    /** @param array{tokens: list<string>, whole: bool} $word */
    public static function plain(array $word): string
    {
        return implode(' ', $word['tokens']);
    }

    /** @param string $operator AND or OR */
    public function match(string $operator = 'AND'): string
    {
        // Tokens only have letters and numbers, so none can end the quotes.
        return implode(" $operator ", array_map(
            static fn (array $word): string => '"' . self::plain($word) . '"' . ($word['whole'] ? '' : ' *'),
            $this->words
        ));
    }

    /** All the words together, or null when there is only one. */
    public function phrase(): ?string
    {
        return count($this->words) > 1 ? "\"{$this->text()}\"" : null;
    }

    /** Whether every word is long enough to look for it inside other words. */
    public function isLong(): bool
    {
        return !array_filter($this->words, static fn (array $w): bool => $w['whole'] || mb_strlen(self::plain($w)) < 3);
    }

    /** @param array<string, string> $changes words by the ones that they take the place of */
    public function corrected(array $changes): self
    {
        return new self(array_map(static function (array $word) use ($changes): array {
            $new = $changes[self::plain($word)] ?? null;
            return $new === null ? $word : ['tokens' => [$new], 'whole' => true];
        }, $this->words));
    }

    /**
     * Where the words are in a text.
     *
     * @param list<string> $tokens of the text, in order
     * @return array<int, int> number of the word by position of the token
     */
    public function positions(array $tokens): array
    {
        $found = [];
        foreach ($this->words as $number => ['tokens' => $word, 'whole' => $isWhole]) {
            $last = count($word) - 1;
            foreach ($tokens as $i => $token) {
                foreach ($word as $j => $part) {
                    $other = $tokens[$i + $j] ?? '';
                    if ($other !== $part && ($isWhole || $j < $last || !str_starts_with($other, $part))) {
                        continue 2;
                    }
                }
                for ($j = 0; $j <= $last; $j++) {
                    $found[$i + $j] ??= $number;
                }
            }
        }
        return $found;
    }

    /** Whether a short text has every word. */
    public function isIn(string $text): bool
    {
        return count(array_unique($this->positions(Text::tokens($text)))) === count($this->words);
    }
}
