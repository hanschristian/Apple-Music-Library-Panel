# The website

`public/index.php` answers every request. `src/Render/App.php` decides what to do with the address, `Pages.php` finds the data of the page and `View.php` renders the files in `templates/`. The addresses in `api/` are for the [Mac agent](agent.md), and `src/Sync/Api.php` answers them.

While there is no `config.ini`, `src/Install/Installer.php` answers instead, and every address goes to `install/`. It needs a code that it writes in a file of the server, so only the owner can use it. It never writes over a file, and it does nothing if there is a database. [How to install](install.md).

## Settings

`config.ini` has what depends on the server: addresses, paths and secrets. The rest is in the database, in the table `settings`, and the [control panel](panel.md) edits it.

- **Blocks of each page:** `blocks.<page>`, with a `left` and a `right` column. The owner changes them [on the page itself](editing.md). The names of the blocks are in `src/Render/Layout.php`.
- **Colours, glass and fonts:** `theme.*`, with the names in `src/Render/Theme.php`. The fonts of Google Fonts are installed in the [control panel](panel.md#fonts), and their files are in `fonts.installed`.
- **Languages:** `site.languages.enabled`, `site.languages.default` and `site.languages.detect`. When the last one is `false`, a visitor without a cookie sees the default language instead of that of the browser.
- **Link of each language:** `site.languages.links`. See [Addresses](#addresses).

## Bots

The bots chosen in Analytics, in the control panel, do not get any page, only an error 403. They are in the setting `site.blocked_bots`. The name is looked for in the user agent, so it does not stop the ones that say that they are a browser. The control panel and `api/` always answer, so that a mistake can be undone. The attempts stay in the access log, and the analytics count them among the bots.

## Addresses

A page has the same address in every language. With `?hl=es` after it, it opens in Spanish. The language is, in this order, that of the address, that of the cookie, that of the browser and the default one. The country of the visitor does not count.

The language of the address is kept in the cookie, so the next pages have it too. The choice of the footer is a link to it, and `hreflang` tells the search engines the address of each language. The setting `site.languages.links` turns all this off: then the choice only changes the cookie, and search engines find the default language. The searches and the combinations never have these links, because a robot would ask for each one in every language.

An address that has existed always answers: with its page, with a redirect to the one that took its place, or with a page that says that it is no longer in the library.

## Orders

The name of a column of a table sorts it, and pressing it again turns the order around. The lists of albums have a button for each order instead. The address `?sort=<column>-asc` or `?sort=<column>-desc` answers the whole page, and the script puts only the list in its place, without changing the address of the page. `src/Storage/Order.php` has the columns of each list.

These are buttons and not links, so that search engines do not go through every order of every list. The lists in another order are not kept in the cache, and their canonical address is the one of the usual order.

## Statistics

`stats/` has a block for each chart, with its first values: the largest ones or, in the charts of dates, the most recent ones. How many are shown is changed [on the page itself](editing.md#blocks). Each chart has a page with all of them, such as `stats/genres/`. `src/Render/Statistics.php` has the charts.

## Combinations

`combine/` joins a genre, a decade, a country and a language, or some of them, and shows their songs with their statistics: `combine/?genre=house&decade=1990s`. Each choice only offers what has songs with the others. `src/Storage/Combination.php` reads the address, and its method `scope()` gives the songs to any query of `CatalogStore` and `InsightStore`.

Only `combine/` without anything chosen is in the sitemap. The combinations can be shared, but there are too many to index them or to keep them in the cache.

## Player of a song

A song with its own address on YouTube Music, which the agent looks for, has in its block `listen`, over the links to the services, a button that opens the player of YouTube on the page. Nothing is asked of YouTube until it is pressed, and closing it removes it. YouTube plays nothing without JavaScript, so then the block only has the links. Some songs cannot be played outside YouTube, because their owners do not allow it: YouTube says so in the player.

## Search

The suggestions and the results page are in [Search](search.md).

## Images

The folder of the setting `storage.images` has the same tree as the addresses:

The agent sends covers and photos, and the server makes the images of the playlists from the covers. An image follows its page when the address changes.

| File | Image |
|---|---|
| `album/<artist>/<album>/cover.jpg` and `cover-600.jpg` | Cover, 300 and 600 pixels wide |
| `playlist/<playlist>/cover.jpg` | Image of a playlist |
| `artist/<artist>/photo-300.webp` and `photo-600.webp` | Photo of an artist |
| `radio/<station>/avatar.jpg` | Logo of a radio station |
| `own/` | Images uploaded in the control panel, which go before the others, and the installed fonts |

## Cache

Pages are kept in `storage.cache`, except in development. `tools/db_import.php`, the agent and every change in the control panel delete them. The song that plays now is added on each visit, from the file `nowplaying.json` that the agent writes in that same folder.

## Texts

No text is written in the templates. Each one has a key in `languages/<language>.po`, and `en.po` is the reference. After a change, `php tools/i18n.php` writes the files that the website reads, and fails if a language has a text missing.
