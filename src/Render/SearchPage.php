<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Storage\SearchQuery;
use MusicLibrary\Storage\SearchStore;

/** The results of a search: the best ones and some of each kind, or all the ones of a kind. */
final class SearchPage
{
    /** Results of all kinds that go first. */
    private const BEST = 5;

    /** Results of each kind when all of them are on the page. */
    private const SOME = ['song' => 10, 'album' => 12, 'artist' => 8, 'playlist' => 6, 'radio' => 6];
    private const SOME_OTHERS = 12;

    private const PAGE = 50;

    /** Texts of the names of the details that are not in "fields.". */
    private const LABELS = ['credits' => 'headings.credits', 'decade' => 'kind.decade'];

    public function __construct(
        private readonly View $view,
        private readonly SearchIndex $index,
        private readonly SearchStore $store,
    ) {
    }

    /**
     * @param string $kind one of SearchIndex::KINDS. Any other: all of them
     * @return array<string, mixed> page, as those of Pages
     */
    public function find(string $asked, string $kind, int $number): array
    {
        $text = $this->view->text;
        $found = $this->index->find($asked, $text->language);
        $byKind = [];
        foreach ($found['results'] as $result) {
            $byKind[$result['kind']][] = $result;
        }
        $kind = isset($byKind[$kind]) ? $kind : '';
        $pager = null;
        if ($kind !== '') {
            $last = (int) ceil(count($byKind[$kind]) / self::PAGE);
            $number = min($number, $last);
            $link = fn (int $n): string => self::address($asked, $kind, $n);
            $pager = [
                'number' => $number, 'total' => $last, 'link' => $link,
                'previous' => $number > 1 ? $link($number - 1) : null,
                'next' => $number < $last ? $link($number + 1) : null,
            ];
            $groups = [$kind => array_slice($byKind[$kind], ($number - 1) * self::PAGE, self::PAGE)];
        } else {
            $groups = [];
            foreach ($byKind as $name => $results) {
                $groups[$name] = array_slice($results, 0, self::SOME[$name] ?? self::SOME_OTHERS);
            }
        }
        $best = $kind === '' && count($byKind) > 1 && count($found['results']) > 2 * self::BEST ? array_slice($found['results'], 0, self::BEST) : [];
        $title = $text->t('search.title');
        return [
            'template' => 'search', 'path' => 'search/', 'name' => $title, 'query' => $asked, 'kind' => $kind,
            'title' => $asked === '' ? $title : $text->t('search.title_query', ['q' => $asked]),
            'description' => $text->t('pages.search_description'), 'index' => $asked === '', 'pager' => $pager,
            'return' => self::address($asked, $kind, $number),
            'total' => count($found['results']), 'totals' => array_map(count(...), $byKind),
            'corrected' => $found['corrected'], 'partial' => $found['partial'],
            'combination' => Combination::from($this->index->combination($asked), $this->view->catalog, $this->view->years),
            'best' => $this->rows($best, $found['query']),
            'groups' => array_map(fn (array $results): array => $this->rows($results, $found['query']), $groups),
        ];
    }

    /** @param string $kind empty: all of them */
    public static function address(string $asked, string $kind = '', int $number = 1): string
    {
        $query = http_build_query(array_filter([
            'q' => $asked, 'in' => $kind, 'page' => $number > 1 && $kind !== '' ? (string) $number : '',
        ], static fn (string $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986);
        return 'search/' . ($query === '' ? '' : "?$query");
    }

    /**
     * @param list<array{kind: string, id: int}> $results
     * @return list<array{kind: string, item: array<string, mixed>, excerpt: string}>
     */
    private function rows(array $results, SearchQuery $query): array
    {
        $ids = $items = $texts = [];
        foreach ($results as ['kind' => $kind, 'id' => $id]) {
            $ids[$kind][] = $id;
        }
        foreach ($ids as $kind => $list) {
            $items[$kind] = array_column($this->store->items($kind, $list, $this->view->catalog), null, 'id');
            $texts[$kind] = $this->index->texts($kind, $list, $this->view->text->language);
        }
        $rows = [];
        foreach ($results as ['kind' => $kind, 'id' => $id]) {
            $item = $items[$kind][$id] ?? null;
            if ($item !== null) {
                $rows[] = [
                    'kind' => $kind, 'item' => $item,
                    'excerpt' => $this->excerpt($item, $texts[$kind][$id] ?? [], $query),
                ];
            }
        }
        return $rows;
    }

    /**
     * Where the words are, when they are not all in the names that the result shows.
     *
     * @param array<string, mixed> $item
     * @param list<array{details: list<array{0: string, 1: string}>, text: string}> $texts
     */
    private function excerpt(array $item, array $texts, SearchQuery $query): string
    {
        $shown = [$item['title'] ?? '', $item['name'] ?? '', $item['artist'] ?? '', $item['album'] ?? ''];
        if ($query->isEmpty() || $query->isIn(implode(' / ', $shown))) {
            return '';
        }
        $best = null;
        $label = '';
        foreach ($texts as ['details' => $details, 'text' => $text]) {
            foreach ([...$details, ['', $text]] as [$field, $value]) {
                $excerpt = new Excerpt($this->value($field, $value), $query);
                if ($excerpt->words() > ($best?->words() ?? 0)) {
                    $best = $excerpt;
                    $label = $field === '' ? '' : $this->view->t(self::LABELS[$field] ?? "fields.$field.label") . ': ';
                }
            }
        }
        return $best === null ? '' : $label . $best->html();
    }

    private function value(string $field, string $value): string
    {
        return match ($field) {
            'country', 'language' => $this->view->text->term($field, $value),
            'decade' => $this->view->text->decade($value),
            default => $value,
        };
    }
}
