<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** Something that the search finds: a page, or a text that is on a page. */
final class SearchEntry
{
    /**
     * @param string $kind of the page that the result opens: one of SearchIndex::KINDS
     * @param int $id of that page in its table
     * @param list<string> $names of the page itself. Only when the entry is the page, not a text on it
     * @param list<string> $related names that also lead to it, such as the artist of a song
     * @param list<array{0: string, 1: string, 2?: string}> $details field (one of the texts "fields."), value,
     *     and other ways of saying the value, which are not shown
     * @param string $text long text, without HTML
     * @param int $popularity between two results that are alike, the larger goes first
     * @param string $language of the text, when only the pages in that language show it
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $id,
        public readonly array $names = [],
        public readonly array $related = [],
        public readonly array $details = [],
        public readonly string $text = '',
        public readonly int $popularity = 0,
        public readonly string $language = '',
    ) {
    }
}
