<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\Sync\Text;

/**
 * The search page: it looks into every text of the public pages, and orders what it finds.
 *
 * The suggestions, which only look for names, are in SearchStore. See docs/search.md.
 */
final class SearchIndex
{
    /** What it looks into, by name. To add a kind of content, write its class and add it here. */
    public const SOURCES = [
        'library' => LibrarySource::class, 'texts' => TextSource::class, 'pages' => OwnPageSource::class,
        'comments' => CommentSource::class,
    ];

    /** Kinds of pages, in the order of the results when they are alike. */
    public const KINDS = [
        'artist', 'album', 'song', 'playlist', 'genre', 'grouping', 'country', 'language', 'decade', 'year', 'radio', 'page',
    ];

    /** Weight of the columns of search_texts: names, related, details and text. */
    private const WEIGHTS = '12, 5, 2, 1';

    /** A name without spaces or signs is found too: "dont" finds "Don't". */
    private const JOINED = "/[\\p{L}\\p{N}]+(?:['’.&][\\p{L}\\p{N}]+)+/u";
    private const SIGNS = "/([\\p{L}\\p{N}])['’.&](?=[\\p{L}\\p{N}])/u";

    /** Results when no page has every word. */
    private const PARTIAL = 100;

    /** Length of a word from which one or two wrong letters are corrected. */
    private const CORRECTED = [4 => 1, 7 => 2];

    public function __construct(private readonly Db $db)
    {
    }

    /** Makes everything follow the library. The import does it at the end. */
    public function fill(): void
    {
        foreach (array_keys(self::SOURCES) as $source) {
            $this->refresh($source);
        }
    }

    /** Whether nothing has been written yet, as after an update of the program. */
    public function isEmpty(): bool
    {
        return $this->db->value('SELECT 1 FROM search_entries LIMIT 1') === false;
    }

    /** Makes the entries of one source follow its content. To call after any change of it. */
    public function refresh(string $source): void
    {
        $this->db->transaction(function () use ($source): void {
            $old = [];
            $rows = $this->db->each('SELECT id, kind, item_id, language, popularity, hash FROM search_entries
                 WHERE source = ' . $this->db->quote($source) . ' ORDER BY id');
            foreach ($rows as $row) {
                $old["{$row['kind']}:{$row['item_id']}:{$row['language']}"][] = [$row['id'], $row['popularity'], $row['hash']];
            }
            $class = self::SOURCES[$source];
            $last = (int) $this->db->value('SELECT MAX(id) FROM search_entries');
            foreach ((new $class())->entries($this->db) as $entry) {
                $page = "$entry->kind:$entry->id:$entry->language";
                [$id, $popularity, $before] = isset($old[$page]) ? array_shift($old[$page]) ?? [null, 0, ''] : [null, 0, ''];
                $hash = self::hash($entry);
                if ($hash !== $before) {
                    if ($id !== null) {
                        $this->remove($id);
                    }
                    $this->add($source, $id ?? ++$last, $entry, $hash);
                } elseif ($popularity !== $entry->popularity) {
                    $this->db->run('UPDATE search_entries SET popularity = ? WHERE id = ?', [$entry->popularity, $id]);
                }
            }
            foreach (array_merge(...array_values($old)) as [$id]) {
                $this->remove($id);
            }
        });
    }

    /** Of everything that is written but the popularity, and of the program that writes it. */
    private static function hash(SearchEntry $entry): string
    {
        static $program = null;
        $program ??= hash_file('xxh128', __FILE__) . hash_file('xxh128', dirname(__DIR__) . '/Sync/Text.php');
        return hash('xxh128', $program . serialize([$entry->names, $entry->related, $entry->details, $entry->text]));
    }

    private function remove(int $id): void
    {
        $this->db->run('DELETE FROM search_texts WHERE rowid = ?', [$id]);
        $this->db->run('DELETE FROM search_entries WHERE id = ?', [$id]);
    }

    private function add(string $source, int $id, SearchEntry $entry, string $hash): void
    {
        $names = $entry->names;
        foreach ($entry->names as $name) {
            $names[] = (string) preg_replace(self::SIGNS, '$1', $name);
        }
        $names = array_unique(array_map(static fn (string $n): string => implode(' ', Text::tokens($n)), $names));
        $details = array_values(array_filter($entry->details, static fn (array $d): bool => $d[1] !== ''));
        $this->db->run(
            'INSERT INTO search_entries (id, source, kind, item_id, language, key, details, text, popularity, hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id, $source, $entry->kind, $entry->id, $entry->language,
                implode("\n", $names),
                json_encode(
                    array_map(static fn (array $d): array => array_slice($d, 0, 2), $details),
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
                ),
                $entry->text, $entry->popularity, $hash,
            ]
        );
        $this->db->run('INSERT INTO search_texts (rowid, names, related, details, text) VALUES (?, ?, ?, ?, ?)', [
            $id,
            self::indexed(implode(' / ', $entry->names)),
            self::indexed(implode(' / ', $entry->related)),
            self::indexed(implode(' / ', array_map(static fn (array $d): string => $d[2] ?? $d[1], $details))),
            self::indexed($entry->text),
        ]);
    }

    private static function indexed(string $text): string
    {
        if ($text === '') {
            return '';
        }
        $words = implode(' ', Text::tokens($text));
        preg_match_all(self::JOINED, $text, $joined);
        foreach (array_unique($joined[0]) as $word) {
            $words .= ' ' . implode(' ', Text::tokens((string) preg_replace(self::SIGNS, '$1', $word)));
        }
        return $words;
    }

    /**
     * Looks for the pages that have every word. If there are none, it corrects the words that are
     * nowhere, and if that is not enough, it looks for the pages that have some of the words.
     *
     * @return array{query: SearchQuery, corrected: ?string, partial: bool,
     *     results: list<array{kind: string, id: int, score: float}>} the best first
     */
    public function find(string $text, string $language): array
    {
        $query = SearchQuery::from($text);
        $answer = ['query' => $query, 'corrected' => null, 'partial' => false, 'results' => []];
        if ($query->isEmpty()) {
            return $answer;
        }
        $answer['results'] = $this->results($query, $language);
        if ($answer['results']) {
            return $answer;
        }
        foreach ($this->corrections($query) as $changes) {
            $other = $query->corrected($changes);
            $results = $this->results($other, $language);
            if (count($results) > count($answer['results'])) {
                $answer = ['query' => $other, 'corrected' => $other->text(), 'results' => $results] + $answer;
            }
        }
        if (!$answer['results'] && count($query->words) > 1) {
            $answer['partial'] = true;
            $answer['results'] = array_slice($this->results($query, $language, 'OR'), 0, self::PARTIAL);
        }
        return $answer;
    }

    /** How many pages have every word, as they are written. */
    public function count(string $text): int
    {
        $query = SearchQuery::from($text);
        return $query->isEmpty() ? 0 : count($this->results($query, ''));
    }

    /**
     * @param list<array{kind: string, id: int, score: float}> $results
     * @return list<array{kind: string, id: int, score: float}> the best first, and each page once
     */
    private static function ordered(array $results): array
    {
        $pages = [];
        foreach ($results as $result) {
            $page = "{$result['kind']}:{$result['id']}";
            if ($result['score'] > ($pages[$page]['score'] ?? -INF)) {
                $pages[$page] = $result;
            }
        }
        $order = array_flip(self::KINDS);
        $pages = array_values($pages);
        usort($pages, static fn (array $a, array $b): int => [$b['score'], $order[$a['kind']] ?? 99, $a['id']]
            <=> [$a['score'], $order[$b['kind']] ?? 99, $b['id']]);
        return $pages;
    }

    /** @return list<array{kind: string, id: int, score: float}> */
    private function results(SearchQuery $query, string $language, string $operator = 'AND'): array
    {
        $rows = $this->db->rows(
            'SELECT e.id, e.kind, e.item_id, e.key, e.popularity, bm25(search_texts, ' . self::WEIGHTS . ") AS rank
             FROM search_texts JOIN search_entries e ON e.id = search_texts.rowid
             WHERE search_texts MATCH ? AND e.language IN ('', ?)",
            [$query->match($operator), $language]
        );
        $phrase = $query->phrase();
        $together = $phrase === null || !$rows ? [] : $this->db->pairs(
            'SELECT rowid, 1 FROM search_texts WHERE search_texts MATCH ?',
            [$phrase]
        );
        $results = [];
        foreach ($rows as $row) {
            $results[] = [
                'kind' => $row['kind'], 'id' => $row['item_id'],
                'score' => self::score($row, $query, isset($together[$row['id']])),
            ];
        }
        if ($operator === 'AND' && $query->isLong()) {
            // Names that have the words inside other words go last.
            foreach ((new SearchStore($this->db))->matches(Text::words($query->text())) as $row) {
                $results[] = [
                    'kind' => $row['kind'], 'id' => $row['item_id'], 'score' => log(1 + $row['popularity']) - 50,
                ];
            }
        }
        return self::ordered($results);
    }

    /** @param array<string, mixed> $row */
    private static function score(array $row, SearchQuery $query, bool $isTogether): float
    {
        $asked = $query->text();
        $best = 0;
        foreach (explode("\n", $row['key']) as $name) {
            $has = count(array_filter(
                $query->words,
                static fn (array $word): bool => str_contains(" $name", ' ' . SearchQuery::plain($word))
            )) / count($query->words);
            $best = max($best, match (true) {
                $name === '' => 0,
                $name === $asked => 100,
                str_starts_with("$name ", "$asked ") => 60,
                str_contains(" $name ", " $asked ") => 50,
                default => ($has === 1 ? 25 : 12 * $has)
                    // The more of the name the words are, the closer it is.
                    + 10 * $has * min(1, strlen($asked) / strlen($name)),
            });
        }
        return $best + ($isTogether ? 12 : 0) + min(30, -$row['rank']) + 1.5 * log(1 + $row['popularity']);
    }

    /**
     * The words that are nowhere, written as the closest ones in the names. When all of them are
     * somewhere, one of them can still be wrong, so each one is tried.
     *
     * @return list<array<string, string>> what to try: words by the ones that they take the place of
     */
    private function corrections(SearchQuery $query): array
    {
        $unknown = $others = [];
        foreach ($query->words as $word) {
            $text = SearchQuery::plain($word);
            $isKnown = $this->db->value(
                'SELECT 1 FROM search_vocabulary WHERE term >= ? AND term < ? LIMIT 1',
                [$text, "$text\u{10FFFF}"]
            ) !== false;
            $closest = count($word['tokens']) > 1 ? null : $this->closest($text);
            if ($closest !== null && !$isKnown) {
                $unknown[$text] = $closest;
            } elseif ($closest !== null) {
                $others[] = [$text => $closest];
            }
        }
        return $unknown ? [$unknown] : $others;
    }

    /** The most similar word of the names, if there is one that is similar enough. */
    private function closest(string $text): ?string
    {
        $length = strlen($text);
        if ($length < min(array_keys(self::CORRECTED)) || $length > 40) {
            return null;
        }
        $most = $length < max(array_keys(self::CORRECTED)) ? min(self::CORRECTED) : max(self::CORRECTED);
        $words = $this->db->rows(
            "SELECT term, SUM(doc) AS pages FROM search_vocabulary
             WHERE col IN ('names', 'related') AND LENGTH(CAST(term AS BLOB))
                 BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER) GROUP BY term",
            [$length - $most, $length + $most]
        );
        $best = $found = null;
        foreach ($words as ['term' => $term, 'pages' => $pages]) {
            $term = (string) $term;
            $distance = levenshtein($text, $term);
            if ($distance === 2 && $length === strlen($term) && self::isSwapped($text, $term)) {
                $distance = 1;
            }
            $rank = [$distance, $text[0] === $term[0] ? 0 : 1, -$pages];
            if ($distance > 0 && $distance <= $most && ($best === null || $rank < $best)) {
                [$best, $found] = [$rank, $term];
            }
        }
        return $found;
    }

    private static function isSwapped(string $a, string $b): bool
    {
        $i = strspn($a ^ $b, "\0");
        return substr($a, 0, $i) . ($a[$i + 1] ?? '') . $a[$i] . substr($a, $i + 2) === $b;
    }

    /**
     * What the results page shows below a name.
     *
     * @param list<int> $ids
     * @return array<int, list<array{details: list<array{0: string, 1: string}>, text: string}>> by ID of the page
     */
    public function texts(string $kind, array $ids, string $language): array
    {
        $rows = $this->db->rows(
            "SELECT item_id, details, text FROM search_entries
             WHERE kind = ? AND language IN ('', ?) AND item_id IN (SELECT value FROM json_each(?)) ORDER BY id",
            [$kind, $language, json_encode($ids)]
        );
        $texts = [];
        foreach ($rows as $row) {
            $texts[$row['item_id']][] = ['details' => json_decode($row['details'], true), 'text' => $row['text']];
        }
        return $texts;
    }

    /** The combination of genre, decade, country and language that the words name, when all of them do. */
    public function combination(string $text): array
    {
        $tokens = Text::tokens($text);
        $names = [];
        $rows = $this->db->rows(
            "SELECT e.kind, e.key, COALESCE(t.path, 'date/' || e.item_id || 's/') AS path FROM search_entries e
             LEFT JOIN terms t ON t.id = e.item_id AND t.kind = e.kind
             WHERE e.kind IN ('genre', 'decade', 'country', 'language') AND e.source = 'library'"
        );
        foreach ($rows as $row) {
            foreach (explode("\n", $row['key']) as $name) {
                $names[$name][$row['kind']] ??= basename($row['path']);
            }
        }
        $found = [];
        for ($i = 0; $i < count($tokens); $i += $length) {
            for ($length = count($tokens) - $i; $length > 0; $length--) {
                $free = array_diff_key($names[implode(' ', array_slice($tokens, $i, $length))] ?? [], $found);
                if ($free) {
                    $found[array_key_first($free)] = reset($free);
                    continue 2;
                }
            }
            return [];
        }
        return count($found) > 1 ? $found : [];
    }
}
