<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** A kind of content that the search looks into. The list of them is SearchIndex::SOURCES. */
interface SearchSource
{
    /** @return iterable<SearchEntry> everything that is public now */
    public function entries(Db $db): iterable;
}
