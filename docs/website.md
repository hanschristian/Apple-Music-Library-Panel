# The website

`public/index.php` answers every request. `src/Render/App.php` decides what to do with the address, `Pages.php` finds the data of the page and `View.php` renders the files in `templates/`. The addresses in `api/` are for the [Mac agent](agent.md), and `src/Sync/Api.php` answers them.

While there is no `config.ini`, `src/Install/Installer.php` answers instead, and every address goes to `install/`. It needs a code that it writes in a file of the server, so only the owner can use it. It never writes over a file, and it does nothing if there is a database. [How to install](install.md).

## Settings

`config.ini` has what depends on the server: addresses, paths and secrets. The rest is in the database, in the table `settings`, and the [control panel](panel.md) edits it.

- **Blocks of each page:** `blocks.<page>`, with its rows and columns. The owner changes them [on the page itself](editing.md). The names of the blocks are in `src/Render/Layout.php`.
- **Colours, glass and fonts:** `theme.*`, with the names in `src/Render/Theme.php`. The fonts of Google Fonts are installed in the [control panel](panel.md#fonts), and their files are in `fonts.installed`.
- **Languages:** `site.languages.enabled`, `site.languages.default` and `site.languages.detect`. When the last one is `false`, a visitor without a cookie sees the default language instead of that of the browser.
- **Link of each language:** `site.languages.links`. See [Addresses](#addresses).

## Bots

The bots chosen in Analytics, in the control panel, do not get any page, only an error 403. They are in the setting `site.blocked_bots`. The name is looked for in the user agent, so it does not stop the ones that say that they are a browser. The control panel and `api/` always answer, so that a mistake can be undone. The attempts stay in the access log, and the analytics do not count them.

## Addresses

A page has the same address in every language. With `?hl=es` after it, it opens in Spanish. The language is, in this order, that of the address, that of the cookie, that of the browser and the default one. The country of the visitor does not count.

The language of the address is kept in the cookie, so the next pages have it too. The choice of the footer is a link to it, and `hreflang` tells the search engines the address of each language. The setting `site.languages.links` turns all this off: then the choice only changes the cookie, and search engines find the default language. The searches and the combinations never have these links, because a robot would ask for each one in every language.

An address that has existed always answers: with its page, with a redirect to the one that took its place, or with a page that says that it is no longer in the library.

## Orders

The lists of songs, and the ones of all the genres, countries, languages and groupings, have the same buttons as the lists of albums and of artists, one for each order. Artists are sorted by name, albums, songs or plays, and the countries by name, artists or plays. Pressing the one that is on turns the order around. The name of a column of a table does the same. The address `?sort=<column>-asc` or `?sort=<column>-desc` answers the whole page, and the script puts only the list in its place, without changing the address of the page. `src/Storage/Order.php` has the columns of each list.

These are buttons and not links, so that search engines do not go through every order of every list. The lists in another order are not kept in the cache, and their canonical address is the one of the usual order.

## Lists of artists

`artists/` shows each artist with its photo, its albums, its songs and its plays. An artist without a photo has the cover of its most recent album, as on its own page. The owner can make it a table in the [options of the block](editing.md#blocks), which has also the country. The page of a country has the same list with its artists. Various Artists is not an artist, so it is not in these lists nor in their numbers.

A country belongs to the artist, and only on the website: the files and Music have no field for it. `country/` says how many artists each one has. The songs take it from their artist or, when it is not known, from the artist of their album. That gives a country to the song but not to its artist, who is not in the list of that country.

## Lists of albums

`albums/` shows covers. The owner can make it a table, with the album, the artist, the year and the genres, in the [options of the block](editing.md#blocks): every visitor sees the same one. The same choice is in every block that shows albums.

`albums/compilations/` is the same list with only the compilations: the albums by Various Artists, and those with a song that has the mark "Compilation" of Music. It is also the page of Various Artists, so `artist/various-artists/` is a redirect to it. The addresses of its albums and songs do not change. `src/Sync/LibraryBuilder.php` decides which albums are compilations.

The tables of songs have the rows of the setting `paging.list_rows`, the lists of songs of the other pages those of `paging.table_rows`, and every list of albums and artists, with images or as a table, those of `paging.gallery_items`. They are in **Site settings**, in the panel, and each block can have [its own number](editing.md#blocks).

One list of each kind of page has its pages in the address, such as `songs/page/2/`. When a page has another one, its pages are in the query, such as `?albums=2`, and search engines do not index them.

## Statistics

`stats/` has a block for each chart, with its first values: the largest ones or, in the charts of dates, the most recent ones. How many are shown is changed [on the page itself](editing.md#blocks). Each chart has a page with all of them, such as `stats/genres/`. `src/Render/Statistics.php` has the charts.

It also shows how the music changes year by year: the place of each artist and of each album among the most played ones, the part of each genre in the plays of every year, and a summary of each year. `history/<year>/` has the months, artists, genres, albums and songs of one year, with the places that artists and genres went up or down, and the artists that had not been played before. The first year has none of these, because all of them would be new. Until 0.52.0 this was in `history/`, which is now a redirect to `stats/`.

- The plays of songs that are not in the library count for the artists, by their name. Their genre is not known, so the genres only count the songs of the library.
- The albums only count the plays of songs of the library too.
- The genres, artists and albums of the tables are the ones that fill the largest part of the years. A year with few plays counts as much as the others.
- A year starts in the time zone of the website.

`src/Storage/YearStore.php` adds up the plays by year once for each page, in a temporary table. With 219,000 plays, a page took about 0.6 seconds in tests, and then it is in the cache.

## Recently played

`recent/` has each song and each [radio station](#radio-stations) once, by its last play, in a table like the one of all the songs, with the last artists, albums and genres.

A station counts from 30 seconds on the website, or from the last play that Music has. `CatalogStore::played()` puts the stations among the songs. They have no album, year or length, so in those orders they go last.

**Last played** is also an order of every list of songs. A list in that order shows when each song was last played, and the ones that have never been played go last.

## Discoveries

`discover/` has three lists of what is hardly heard, and each one has a page with all of it. `src/Render/Discoveries.php` has the lists, and `src/Storage/DiscoveryStore.php` finds what is in them.

| List | What is in it | Order |
|---|---|---|
| Half-heard albums | Four songs or more, and up to half of them heard | The most plays for each heard song first |
| Albums never heard | No play of any song | The ones added earliest first |
| Artists that play little | Ten songs or more, with less than half of the plays that are usual for a song of the library | The most plays below the usual first |

These lists and the tables by year are also blocks that other pages can have. On the page of a genre, a country or a playlist, among others, they are only about its songs.

## Radio stations

`radio/` has every station from A to Z, and a map with the ones whose city is known. Each point is a city: it opens the page of its station or, when it has several, a list with them over the map. When there are stations in several continents, each one can be seen closer, with `?map=<continent>`. The map needs no service of anybody else and no JavaScript: it is one drawing, `map.svg`, that the browser keeps, and the server chooses the part that has the points.

Each station has the times that Music has played it, the last one, and for how long it has been listened to in Music, on the Mac, since the [agent](agent.md#what-it-does) 0.16.0 is installed. What the owner plays on the website [counts too](#plays-of-the-owner). They are apart from the plays of the songs, and no chart or statistic has them. The lists of stations can be sorted by any of them, with the same buttons as the other lists: `radio/?stations-sort=listened-desc`. On the other pages, only the owner chooses the order, in the options of the block.

Each genre of the stations is also a block, **Radios of …**, that the owner can [add to that page](editing.md#blocks). It has the stations of that genre. A station can have several genres.

In the panel, the city and the country are suggested while they are written, and the country can be in any language of the website. A city is on the map when there is only one with its name in its country. When there are several, the panel asks which one it is, and its region goes after its name, as in "Springfield, Missouri". The list of stations says which ones are not on the map, and why. Nothing is guessed.

The address of the stream can be the link of the page of the station on TuneIn, Radio Garden, Streema or MyRadioBox. The panel takes the address from there, tries it with https, and only keeps it if it answers with audio. If not, it says why and saves nothing. Those websites can change without notice: `src/Panel/StationLink.php` has how each one is read.

`src/I18n/cities/` has the cities of the world with more than 1,000 people, from [GeoNames](https://www.geonames.org/), under the licence [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The names in other languages are only there for the cities with more than 30,000. The coasts and borders are from [Natural Earth](https://www.naturalearthdata.com/), in the public domain. The map says both. `tools/places.php` prepares them again from newer files.

## Combinations

`combine/` joins up to four genres, a decade, a country, a language and the year in which the songs were played, or some of them, and shows their songs with their statistics: `combine/?genre=house&genre2=soul&decade=1990s`. Each choice only offers what has songs with the others. `src/Storage/Combination.php` reads the address, and its method `scope()` gives the songs to any query of `CatalogStore` and `InsightStore`.

The block **Combine genres** of `genres/` has the same form with only the genres. Its button goes to `combine/`. With JavaScript, each choice leaves in the other fields the genres that have songs with it.

With the year of listening, as in `combine/?genre=pop&heard=2026`, only the plays of that year count: in the figures, in the order and in every block. `heard()`, in `src/Storage/YearStore.php`, prepares them in a temporary table, and the `Scope` reads the songs from it.

On the pages about some songs, the genres, countries, decades, artists and years of listening of the blocks go to their combination with the page, and in `combine/` they are added to what is chosen. So, in `date/2000s/2001/`, 2026 leads to the songs of 2001 that were played in 2026, and in `history/2026/` an artist leads to what was played of that artist that year. A year, an artist, an album, a playlist, a grouping and the loved songs can be combined too, but only from their pages: the form has them when they are chosen. `cross()`, in `src/Render/View.php`, writes them as buttons of a form and not as links, so that the robots do not ask for every combination. What cannot be combined, or is already chosen, keeps the usual links, and so do the songs, the albums and the list of artists of a page.

Only `combine/` without anything chosen is in the sitemap. The combinations can be shared, but there are too many to index them or to keep them in the cache.

## Player of a song

The block `listen` of a song has, over the links to the services, a button that plays it by its ID on YouTube Music, when the agent has found it. The player opens in the corner of the window. Nothing is asked of YouTube until the button is pressed, and closing the player removes it. YouTube plays nothing without JavaScript, so then the block only has the links. Some songs cannot be played outside YouTube, because their owners do not allow it: YouTube says so in the player.

While something plays, a link to another page of the website changes everything but the player, with its address, its title and the history of the browser, so the song goes on. A second song takes the place of the first one, and so do the songs of the Mac and the radio stations. The control panel, the editor, a change of language or theme, and other websites load the page as always, and that ends the player. While nothing plays, links work as if there were no script.

[The rules of YouTube](https://developers.google.com/youtube/terms/required-minimum-functionality) decide part of this: a player has to be visible and measure 200 by 200 pixels or more, with nothing over it. So there is no player with only the sound.

The page of an album has the same button, for all its songs that are on YouTube Music, in their order.

In the lists, the image of a song or an album is a link that plays it in the corner: the script asks for its page and takes the player from there, which is that of [the songs of the Mac](listening.md) for who can listen to them. Without JavaScript the link opens that page. The image of a radio station in "Now playing" does the same with the player of its page: `View::playableStation()`. A stream without `https` cannot be played in a page. When there is nothing to play, the image is part of the link of the title. `View::playable()` writes these images. The tables and the songs of an album, which have no images, have a small button before each title that does the same: `View::playButton()`.

`templates/partials/youtube.php` has the button and the player, and `public/assets/site.js`, in its part 6, what opens the pages around it.

## Plays of the owner

With the session of the control panel open, what is played on the website counts as what is played in Music. What the visitors and the [listeners](listening.md) play does not count.

- **A song** counts once it has played for 30 seconds and, besides, half of it or 4 minutes. It is the rule of the [agent](agent.md). Jumps and pauses do not add time. The songs of the Mac and the player of YouTube count in the same way.
- **A radio station** counts as played after 30 seconds, and its time counts from the start. The website gets it every minute and when it stops. After a pause of half an hour, it is another play.

The plays, the history and the statistics have it at once. **Now playing** shows it as the last one played, also to the visitors. The other pages that they see can take up to one hour. The plays wait on the website, in the table `plays_for_music`, until the agent 0.17.0 or later [adds them to Music](agent.md#what-it-does). The time of the stations is only on the website, because Music has no field for it. A station that was added in the panel is not in Music, so its plays are only on the website until it is [added there](corrections.md#stations-for-music).

A browser only says what it plays with a script. Without JavaScript, the player has a button, **Count this play**, and a station also asks for the minutes. The player of YouTube does not exist without JavaScript.

`src/Storage/PlayerStore.php` counts them, at the address `heard/`, and `public/assets/site.js` measures them in its part 7.

## The same plays as Music

A song or a radio station has the same number of plays on the website and in Music. When they differ, the higher one counts:

- **Music has more:** the website gets its number with the next synchronisation.
- **The website has more,** usually for the plays of Last.fm: the agent 0.20.0 or later writes that number in Music, with the date of the last play if it is later. Numbers are never added to each other.
- **Music loses its plays,** because a song was added again or its plays were set to zero: the website keeps them, and Music gets them back. So the plays cannot be set to zero only in Music.

The agent looks at it once an hour at most, so the two can differ until then. A song waits until one hour after its last play has ended, because Music can still count that play by itself, and it would be there twice. What the owner plays on the website is [added first](#plays-of-the-owner).

The columns `music_count` and `music_most` have what Music said the last time and the most that it has said. `PlayerStore::behind()` finds what Music lacks.

## Only one plays

With the session of the control panel open, the website and Music on the Mac do not play at the same time: the last one that starts goes on, and the other one pauses.

- **It starts on the website:** the agent asks every 15 seconds, and pauses Music.
- **It starts in Music:** the agent says it within 15 seconds, and the player of the website, which asks every 15 seconds, pauses. It takes 30 at most.
- **It starts on another page or device** with the session of the owner: the player that was first pauses in the same way.

**Now playing** shows the one that goes on, to everybody. What visitors and [listeners](listening.md) play is not shown there and pauses nothing. The agent only sees Music on its Mac, not on an iPhone, and a browser only says what it plays with JavaScript. The pause needs the agent 0.19.0 or later.

`src/Storage/Playing.php` decides it with two files of `storage.cache`: `nowplaying.json`, of the agent, and `webplaying.json`, of the address `playing/`. Each player has an ID since it starts, and a player without news for one minute has stopped.

## Visitors

The pages of the library and of the owner can have comments, `votes/` has the songs that visitors want the owner to listen to, and `recommend/` the ones that they recommend: see [What the visitors do](visitors.md).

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

These images never change. The pages show light copies of them in WebP, which are in the folder `images` of `storage.cache`. Each copy is made the first time that somebody asks for it, and made again when its image changes:

| Address | Copy |
|---|---|
| `…/cover.webp` | Of `cover.jpg`, with the same size |
| `…/cover.140.webp` | 140 pixels wide, for the lists, where an image measures 46 |

`php tools/image_copies.php` makes all the copies at once, so that nobody waits for them, and deletes those that are not used any more. It is never needed. `cover.jpg` is still at its address, for the social networks and for a server whose PHP cannot write WebP, whose pages show the images themselves.

## Cache

Pages are kept in `storage.cache`, except in development. `tools/db_import.php`, the agent and every change in the control panel delete them. The song that plays now is added on each visit, from two small files of that same folder: see [Only one plays](#only-one-plays).

## Light files

The sources are written to be read, and the visitor receives them without comments or the spaces that change nothing. `src/Render/Minify.php` does it when the page or the file is asked for, so there is nothing to build after a change:

- **Styles:** the sources of `public/assets/css/website/` go in one file, `style.css`.
- **Scripts:** one file, which the page does not wait for. No name is changed.
- **Pages:** the spaces between two words stay, and so does everything inside `pre` and `textarea`.

Everything is sent compressed with gzip. The styles, the scripts and the images have the version in their address or a name that the browser can keep, so a second page only asks for its own HTML.

## Texts

No text is written in the templates. Each one has a key in `languages/<language>.po`, and `en.po` is the reference. After a change, `php tools/i18n.php` writes the files that the website reads, and fails if a language has a text missing.
