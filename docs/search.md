# Search

There are two searches, and both work with the same words:

- **Suggestions**, while the visitor types. They only look for names, so that they answer at once. `src/Storage/SearchStore.php` finds them.
- **The results page**, `search/?q=…`, which opens with Enter. It looks into every public text of the website. `src/Storage/SearchIndex.php` finds the results and `src/Render/SearchPage.php` prepares the page.

## What the results page finds

| Where | What |
|---|---|
| Names | Artists, albums, songs, playlists, genres, groupings, countries, languages, decades, years and radio stations |
| Data | Album, composer, label, credits, genre, year, country and language of each song, among others |
| Long texts | Lyrics, biographies of artists, notes of albums and descriptions of playlists and radio stations |
| [Texts of the owner](editing.md#texts) | The ones on any page, in the language in which the website is being read. |
| [Pages of the owner](editing.md#pages) | Title and content of the published ones |
| [Comments](visitors.md#comments) | Name and text of the published ones, on the page where they are |

- Every word has to be somewhere on the page, in any order. The end of a word can be left out, and accents, capitals and signs do not matter.
- Words between quotation marks have to be together.
- Countries and languages are found by their name in every language of the website.
- A word that is nowhere is changed for the most similar one in the names, and the page says so.
- If no page has all the words, the ones that have some of them are shown, and the page says so too.
- When the words name a genre, a decade, a country or a language, and there are at least two, the page offers their [combination](website.md#combinations).

The name of the page counts more than its related names, those more than the data, and the data more than the long texts. Between two results that are alike, the most played goes first.

`in` shows only one kind of result, and `page` its other pages: `search/?q=blue&in=song&page=2`. The results are not kept in the cache, and search engines are asked not to index them.

## How to add a kind of content

1. Write a class that implements `SearchSource`. Its method `entries()` returns a `SearchEntry` for each text that is public. When the text is on the page of something else, such as a comment on an album, the kind and the ID are those of the album, `names` is empty and the words go in `text`. `TextSource` is an example.
2. Add it to `SearchIndex::SOURCES`, with a name.
3. After each change of that content, call `(new SearchIndex($db))->refresh('<name>')`. It writes again only the entries of that source. The import writes them all.

If the text is only shown in one language, say which one in `language`.

A new kind of page also needs its name in `SearchIndex::KINDS`, how to read it in `SearchStore::items()`, its row in `templates/partials/results.php`, and the texts `search.kinds.<kind>` and `kind.<kind>`.

## Tables

`sql/sqlite/006_search.sql` has `search_entries`, with what each result shows, and `search_texts`, the index of its words. They can be deleted at any time: when they are empty, the next search writes them again.
