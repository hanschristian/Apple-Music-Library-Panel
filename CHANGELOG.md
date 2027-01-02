# Changelog

All notable changes to Apple Music Library Panel. Versions follow [semantic versioning](https://semver.org/).

## 0.66.1 · 2 Jan 2027

### Changed
- A song whose artist has no known country has no country. Until now it had the one of the artist of its album, so the page of a country had songs by artists who are not known to be from there.

## 0.66.0 · 2 Jan 2027

### Added
- The block **Artists** shows each artist with its photo, its albums, its songs and its plays. It is on `artists/`, in place of the table, and on the page of each country, in place of the list of names. It is sorted by name, albums, songs or plays, with the same buttons as the albums, and the owner can make it a table. An artist without a photo has the cover of its most recent album.

### Changed
- `country/` says how many artists each country has, and not how many songs, and it can be sorted by that number.
- Various Artists is not an artist: it is no longer in the list of artists nor in their number.

### Fixed
- The page of a country only has its own artists. It also had those of unknown country on an album by an artist from there.

## 0.65.1 · 2 Jan 2027

### Added
- **Library**, in the dashboard of the panel, has the number of plays: all the ones of the listening history, as on the home page. It leads to the statistics.

## 0.65.0 · 2 Jan 2027

### Added
- Each song and each radio station has the same plays on the website and in Music: when they differ, the higher number goes to the other one. Music gets the plays that only Last.fm had, and the website keeps its number if Music loses it. [How it works](docs/website.md#the-same-plays-as-music).
- Before the Mac agent changes the plays of more than 20 songs, it keeps a copy of all of them, and `agent.py plays restore` puts one back.

### Changed
- The page of a song shows that number as its plays, and not only the ones that Music had counted.
- It needs the Mac agent 0.20.0.

## 0.64.0 · 2 Jan 2027

### Added
- The page `recent/` has also the radio stations that the owner has listened to, each one once, in every order of the table, and its header counts them. In the orders by artist, album, year and time, which stations do not have, they go last.
- In the tables, the stations have the button that plays them, as the songs do.

## 0.63.0 · 2 Jan 2027

### Changed
- What plays now has its three moving bars again, in **Now playing**, in the lists, on the page of the song and in the stations. Version 0.59.0 had changed them for a still note, and this file did not say it. They are drawn only by the styles, without elements in the HTML, and they are still for whoever asks for less motion.

## 0.62.1 · 2 Jan 2027

### Fixed
- When the Mac could not add a radio station to Music, the page of the station in the panel only had its button again. It now says why, and that it has to be done while nothing plays in Music.

## 0.62.0 · 2 Jan 2027

### Added
- Only one plays, the website or Music: the last one that starts. When the owner plays something on the website, the agent pauses Music on the Mac, and when Music starts, the player of the website pauses. What the visitors and the listeners play pauses nothing. [How it works](docs/website.md#only-one-plays).
- **Now playing** has also what the owner plays on the website, while it plays, and not only what plays in Music.

### Changed
- It needs the Mac agent 0.19.0, which tells the website every 15 seconds what plays, and not only when it changes.

## 0.61.0 · 2 Jan 2027

### Added
- A radio station that was added in the panel can be added to Music: its page in the panel has **Add to Music**. The Mac makes it there with its name, its address, its data and the plays that it had on the website, and its page keeps its address. Music does not take the image.
- The favourite stations of Music have their heart on the website, in the lists, on their page and in **Now playing**. With the session of the panel open, the page of a station has a button to mark it or not, and its form in the panel has a box. The change goes to Music.
- **Recently played** has the radio stations too, each one once, with the last time.

### Changed
- What plays goes on when something is changed on the same page with the tools of the owner.
- It needs the Mac agent 0.18.0.

## 0.60.1 · 2 Jan 2027

### Fixed
- **Now playing** did not show as the last one a radio station that the owner had listened to on the website: it only knew the ones of Music. It now has it after 30 seconds, without loading the page again.

## 0.60.0 · 2 Jan 2027

### Added
- What the owner plays on the website, with the session of the control panel open, counts as what is played in Music: the songs, the radio stations and for how long they are listened to. Visitors and listeners do not count. [How it works](docs/website.md#plays-of-the-owner).
- The Mac agent 0.17.0 adds those plays, and the date of the last one, to Music, once an hour at most. While the Mac is off, they wait on the website. None counts twice.
- Without JavaScript, the player has a button to count the play.

## 0.59.1 · 2 Jan 2027

### Fixed
- After a publication, some pages could keep the HTML of the version before with the styles of the new one. `tools/publish.sh` now makes the pages again once the server has seen all the changes.

## 0.59.0 · 2 Jan 2027

### Changed
- The whole front end, on the website, in the panel, in the editor and in the installer, follows one set of rules: [how the styles are written](docs/styles.md) and the [Definition of Done](docs/definition-of-done.md).
- The styles start from the smallest screen. Sizes follow the size of the text that each person has in the browser, and every colour is a variable.
- The size of the text, in **Theme**, is a share of that size, such as 100%. A size that was saved in pixels is changed to it.
- Every field has a visible label, also the search, except the ones inside a table, whose column has the name. An error is said beside its field.
- The names of the classes say what they are, and the HTML has no elements that only the design needed.
- Links to other websites say the name of the website and not its address.
- The lines of the chart of visits are also different without their colour.

### Fixed
- Some texts had too little contrast: the main buttons, the hearts, the chips of the dark theme, the headings of the footer and, on the pages with a photo behind, the header and the cards.
- Some links and boxes to tick were smaller than 24 pixels.
- Without styles, the title, the artist and the plays of each row were one word.

## 0.58.1 · 1 Jan 2027

### Fixed
- The time of some radio stations did not count: Music does not always give the address of what it plays, and the agent took them for songs. It now looks for them in the library too. It needs the Mac agent 0.16.1.

## 0.58.0 · 1 Jan 2027

### Added
- The radio stations have the plays that Music counts, the last one, and for how long each one has been listened to. They are on the page of each station, in every list of stations and, all together, in `radio/`. The Mac agent 0.16.0 measures the time, so it counts from the day when it is installed. The plays of the songs and their statistics stay as they were. [How it works](docs/website.md#radio-stations).
- The lists of stations of `radio/` can be sorted by name, plays, time and last time, and the owner can choose the usual order of each one, also on the other pages.

## 0.57.0 · 1 Jan 2027

### Added
- The year in which the songs were played can be combined with the rest: the songs of 2001 played in 2026, or the pop of 2026. Only the plays of that year count there. [How it works](docs/website.md#combinations).

### Changed
- On every page about some songs, the artists, the genres, the countries and the years of listening of its blocks lead to their combination with the page, and no longer to their own page. It is the same in the summary of each year, in **Each year**, and on the pages of an artist, an album, a playlist, a year and the loved songs.

### Fixed
- **Correct songs** failed with all the songs of a playlist.

## 0.56.0 · 1 Jan 2027

### Changed
- **+ Add** only offers on each kind of page the blocks that make sense there. The home page and the pages of the owner still have all of them. What is already on a page stays. [How it works](docs/editing.md#blocks).
- On medium screens, the header has two lines instead of three: the title and the search, and below them the menu in the whole width. This now goes up to 1200 px, where the search could fall alone to a second line.

## 0.55.0 · 1 Jan 2027

### Removed
- `recent/plays/`, the page with every play one by one. What has been played lately is only in `recent/`, where each song is once, and the old address leads there. No play is deleted: the statistics and the summary of each year still count all of them.

## 0.54.0 · 1 Jan 2027

### Added
- **Visitors now**, in **Analytics**: the people who are on the website at this moment, with the page that each one is viewing, where they came from and their country. It is read from the access log and nothing is kept. [How it works](docs/analytics.md#visitors-now).

### Changed
- **Pages not found** only has the addresses that a person asked for, and it is only there when there are some. Almost all of them were of programs that try addresses.

### Removed
- The figures and the list of bots, in **Analytics** and in its file. The bots that are blocked stay blocked, and they are still chosen there. The database of the visits loses what it had about bots and about the addresses that programs asked for.

## 0.53.0 · 1 Jan 2027

### Added
- **Edit page**, on a song, an album or an artist, has the fields of its songs: title, artist, genre, language, loved and the rest. They are saved in all the songs of the page, and the button says how many. The website changes at once, and the Mac writes it in the files and in Music, as with **Correct songs**. [How it works](docs/corrections.md#on-the-pages-of-the-website).
- The country of the artist, in the same place and in **Correct songs**. It is only on the website.

### Fixed
- An artist with another name keeps the country from the first moment.
- The old address of a renamed artist or album still leads to the new one after the next synchronisation, and its texts and comments stay with it.
- While a page is being changed, choosing a grid, a list or a table saves it at once, as the other options.
- A number of a file that is out of the limits no longer prevents the correction of its other fields.

## 0.52.0 · 1 Jan 2027

### Added
- Every block that shows albums can be a grid of covers or a list. The owner chooses it in the options of the block, and every visitor sees the same. [How it works](docs/editing.md#blocks).
- **Last played**, a new order of the lists of songs, which then show when each one was last played.
- **Albums by year**, in the statistics: the place of each album among the most played ones of every year.
- `recent/plays/`, with the whole listening history, play by play.
- The home page, the pages of the owner and the other general pages can have the charts of the statistics, the summary of each year, the map of the radios, the playlists by folder, the loved songs and albums, the sections to explore, the box that combines genres, the songs listened to after the votes and the accepted recommendations.

### Changed
- **+ Add** has the blocks in groups, by what they are about. The statistics no longer offer the last played songs, albums, artists and genres, which are in **Recently played**.
- `recent/` has each song once, by its last play, in a table like the one of all the songs, with the last artists, albums and genres. It is in the menus that the owner has not changed.
- **Recently played** is a table, except on the home page. Its options can make it a list.
- **Last artists**, **Last genres** and **Rediscover** are about the songs of the page, on the pages that are about some songs.

### Removed
- The page `history/`. Its address goes to `stats/`, which has its tables and the summary of each year, also when the owner had arranged its blocks. The pages of each year do not change.
- The button of the visitors that changed the albums from covers to a table, and the address `?view=list`.

## 0.51.0 · 1 Jan 2027

### Added
- `tools/publish.sh --settings` can take the translations that are missing on the server: `translations:<address>` for a page of the owner and for the texts on any page. What is already written there is not changed. [How it works](docs/publishing.md#settings-of-this-computer).

### Changed
- **Site settings** has the title, the tagline and the other texts only once, in the block of each language. They were also in **Identity**, which is now **General**, and in **Texts**.
- A language without one of those texts shows the one of the default language, also when it was written only as a translation.

## 0.50.0 · 1 Jan 2027

### Added
- **Combine genres**, in the page of the genres: a box that crosses up to 4 genres. Each field only offers the genres that have songs with the ones already chosen. It is a block, so it can be moved or removed.
- The combinations have up to 4 genres, such as `combine/?genre=pachanga&genre2=pop`, and a grouping when they come from its page. [How they work](docs/website.md#combinations).

### Changed
- On the page of a genre, a language, a country, a grouping or a decade, the genres, countries and decades of its blocks show the songs that are both things: **Pop** in the page of Pachanga shows Pachanga + Pop, and **2000s** in the page of English shows the songs in English of the 2000s. They are buttons, so the robots do not ask for every combination.

## 0.49.0 · 30 Dec 2026

### Added
- The styles and the scripts that the website sends start with the name of the project, its author, its licence and its link.
- The footer of the website and the menu of the panel link the MIT licence.

### Changed
- The copyright line of the licence has the address of the project. It has to stay in every copy.

## 0.48.0 · 30 Dec 2026

### Added
- A text that is pasted in the editor, in the panel and on the pages of the website, keeps its bold, italics, links, headings, lists and quotations. The rest of its format is left out. [How it works](docs/editing.md#texts).
- The control panel says the version of the website, under its name.
- The footer of the website names the project, with a link, under the text of the owner.

### Changed
- **Translations**, in **Site settings**, no longer has the default language, whose texts are the ones of **Texts**. It is only there if it already had texts of its own, until they are emptied.

### Fixed
- A list inside another one keeps its place when it is saved.

## 0.47.0 · 29 Dec 2026

### Removed
- The website no longer has a `robots.txt`, nor lines for it in **SEO**. Search engines only read the one at the root of the domain, which does that work. The bots that are blocked in **Analytics** are still blocked, and the switch of `sitemap.xml` is now in **Search engines**.

### Changed
- New screenshots of the website and of the control panel, and the description and the documentation of the project say what it does today.

## 0.46.0 · 28 Dec 2026

### Fixed
- The short reading of Discogs, without the releases, no longer removes the records that the complete one had found.
- An album with a common title, such as Singles, no longer takes a record of several artists only because of the title. It is left to choose.

### Changed
- The Mac agent 0.15.0 finds more albums in Discogs: the ones with the words of the title in another order, such as Original Motion Picture Score For The Virgin Suicides, with the volume written in another way, with the artist in the title, with the title in two alphabets, with several artists in another order, or with only one of them in the library. It has to be downloaded again. [How it works](docs/agent.md).

## 0.45.0 · 28 Dec 2026

### Added
- `tools/publish.sh --settings` can also take the data and the logos of the radio stations, one by one or all with `station:*`, and the stations added in the panel. [How it works](docs/publishing.md#settings-of-this-computer).

### Fixed
- The website said that it was the version 0.42.1 in 0.43.0 and 0.44.0, so browsers could keep pages of before.

## 0.44.0 · 28 Dec 2026

### Added
- The countries of many artists are written in their list and saved at once, with one button or with Enter. If one is not known, none is saved, and what was written stays.
- The Mac agent 0.14.0 finds more albums in Discogs: the ones of artists that Discogs numbers or writes in another way, the ones with words such as Deluxe Edition in the title, and, with the complete reading, the ones without a master. It has to be downloaded again. [How it works](docs/agent.md).

### Changed
- When Discogs has several records with the title of an album, the oldest one is chosen without asking, also in the albums that were waiting. Only the ones with another title are left to choose.
- No genre keeps a hyphen, even if the library does not have it without: Hip-Hop is Hip Hop. This includes the styles of Discogs and the genres of the radio stations. The songs only change if the correction is turned on in **Names and countries**. [How it works](docs/corrections.md#genres-without-hyphens).

## 0.43.0 · 28 Dec 2026

### Added
- The country of an artist is written in the list of the artists without one, with the suggestions of the radio stations and in any language of the website. Enter saves it and goes to the next one.
- **Names and countries** corrects the genres that are written with hyphens or other signs when the library also has them without, such as Italo-Disco and Italo Disco, also in the files and in Music. It shows what would change, and does nothing until it is turned on. [How it works](docs/corrections.md#genres-without-hyphens).

### Changed
- **Correct songs** and **Discogs** say on the page what they are for, what each field does and what each list has.
- The lists of the dashboard have no column of details when there are none.

### Fixed
- The songs of **Correct songs** can be opened again, and all the ones of a list too: the page was not found.

## 0.42.1 · 28 Dec 2026

### Fixed
- The short links of TuneIn, such as `tunein.com/name/`, also give the address of the station.

## 0.42.0 · 28 Dec 2026

### Added
- The address of a radio station can be the link of its page on TuneIn, Radio Garden, Streema or MyRadioBox. The panel takes the stream from it, and says why when it cannot: there is none, it does not answer, or it does not use https. [How it works](docs/website.md#radio-stations).
- The Mac agent 0.13.0 writes the city, the country, the language and the website of the stations in their comments in Music. It has to be downloaded again.
- **Write them all in Music**, in **Radios**, does it with the stations that had their data already.

### Changed
- The genres of the stations go to Music as the ones of the songs, from A to Z and separated by a slash. Removing them removes them there too.
- The list below the map of the radios is gone. A city with several stations shows them over the map when it is chosen.

### Fixed
- Undoing a change of a station brought the value that Music had, instead of the one of the website.

Music does not let the image or the address of a station be changed, so they are only on the website.

## 0.41.3 · 28 Dec 2026

### Changed
- The suggestions of the genres of a radio station are one genre in each line, under the field, with only the ones that match what is being written. They can be chosen with the mouse or with the arrows and Enter.

### Fixed
- Removing all the genres of a radio station leaves it without genre. The one of Music came back.

## 0.41.2 · 28 Dec 2026

### Fixed
- The genres of a radio station are written in one field, separated by commas, and each one is suggested. With a comma, two genres were saved as one, and nothing was suggested after it.

## 0.41.1 · 28 Dec 2026

### Changed
- Every list is put in order with the same buttons that the lists of albums have: songs, artists, genres, countries, languages and groupings. They take the place of the menu of 0.40.0.

## 0.41.0 · 28 Dec 2026

### Added
- The page of the radios has a map with the stations, by their city. It is a block that can be moved or removed, works without JavaScript and asks nothing of any other service. [How it works](docs/website.md#radio-stations).
- Each genre of the stations is a block of that page, with its stations.
- The city, the country and the genres of a station are suggested in the panel while they are written. The list of stations says which ones are not on the map, and why.
- A station can have several genres, each one in its own field.

### Changed
- The radio stations are always in alphabetical order, on the website and in the panel. The buttons to order them are gone.
- The country of a station can be written in any language of the website.

A page of radios whose blocks had been changed keeps them as they were: the map is in **Add**.

## 0.40.0 · 28 Dec 2026

### Added
- Every list of songs has a menu to choose its order, besides the names of the columns.
- The lists of all the genres, countries, languages and groupings can be put in order by name, by number of songs or by plays, with the same menu. The order in which they start is an option of their block.
- Any language with a code of ISO 639 has its name, in every language of the interface.

### Changed
- Saving in the panel writes only what changes. A change in a station, a name or a tag wrote the whole library again, which took half a minute on a busy server and kept the other changes waiting.
- A change in a radio station no longer calculates the rest of the library.
- The agent no longer empties the cache of the pages each time that it ends without news.

## 0.39.1 · 28 Dec 2026

### Added
- Sardinian and Neapolitan are known as languages, with their name in every language of the interface.

### Changed
- `Song Languages.command` finds the files whose path lost its invisible characters in Numbers or Excel, says every unknown code of the list at once, changes only songs that are in the copy of the tags, and can undo what it did even if it was stopped half way.

## 0.39.0 · 28 Dec 2026

### Added
- `Song Languages.command` corrects the language of the songs in their files. It compares each song with its own lyrics on the Mac, writes one code for each language, and marks the instrumentals. It leaves a list that can be read and changed, and writes nothing until it is told to. Before that it copies all the tags, and the last time can be undone. [How it works](docs/languages.md).

### Changed
- Every list of albums has the number of albums of the same setting, as covers or as a table. The setting **Rows of Artists, Songs and the list of albums** was only about the table, so the covers did not follow it.

## 0.38.0 · 28 Dec 2026

### Changed
- The blocks are the same on every kind of page, with the same options. **Albums** and **Songs** can be on any page, such as the albums of a decade, and what was called the gallery or the table of a page is one of them. Only the page of an album has no block of albums. The pages that the owner had arranged stay as they were.
- Each period of the page of charts, and of **Personal**, is a block of its own: it can be moved, removed, put on any other page, and have its number of items and its lists.
- The number of items of the long lists, which was only a general setting, can be changed on each block too. A block that has not been changed follows the general setting.
- Every list of songs or albums can start in any order, chosen on its block. It was only possible for the songs and albums of an artist and the songs of a genre.
- The setting for how many items the long lists have is in **Site settings**, instead of **Theme**.

### Added
- **Top songs** can have the tabs of the periods on any page, or none on the home page.
- The favourites can also be sorted by year, length and plays.

### Fixed
- The order that is on in a list of albums could not be read while its page was being changed.

## 0.37.1 · 28 Dec 2026

### Added
- `tools/publish.sh --settings` can also take the images that the owner chose for the playlists.

## 0.37.0 · 28 Dec 2026

### Added
- `tools/publish.sh --settings` takes to the server the settings, images, own pages and descriptions of playlists that are named, from the copy of this computer. It shows first what would change, and makes a backup before changing it. The database never travels.

## 0.36.1 · 28 Dec 2026

### Fixed
- The image of a radio station in **Now playing** plays it, in the corner of the window, as the images of songs and albums do.

### Changed
- A station that plays in its page goes on in the corner when another page is opened, and the player says when a station does not answer.

## 0.36.0 · 28 Dec 2026

### Added
- The songs and albums of the tables, and the songs of an album, have a small button before their title. It plays them in the corner of the window, as the images of the other lists do.

## 0.35.0 · 28 Dec 2026

### Changed
- The image of a song or an album in a list plays it, in the corner of the window, instead of opening its page. A button appears over the image with the pointer or the keyboard, and it is always there on touch screens. The songs come from the Mac for the owner and the people with a link, and from YouTube for everybody else. The title still opens the page. The image of a song that cannot be played opens its page, as before.
- What is played from a list does not count as a visit to its page in the analytics.

### Added
- The page of an album has a button that plays its songs on YouTube, one after another, for who cannot listen to the songs of the Mac or while the Mac is off.

## 0.34.0 · 28 Dec 2026

### Changed
- Pages load faster. The images of the home page weigh less than half as much (from 1,083 to 496 KB):
  - The pages show copies of the images in WebP, and small ones in the lists. The images themselves do not change. Each copy is made the first time that somebody asks for it.
  - The styles, the scripts and the pages are sent without comments or spare spaces. The styles of the website go from 12.0 to 9.7 KB, and its script from 8.1 to 6.5 KB, compressed.

### Added
- `php tools/image_copies.php` makes all the copies of the images at once. It is optional.

## 0.33.0 · 28 Dec 2026

### Changed
- The sources of the styles are written to be read and changed by hand: one property per line, in alphabetical order, in groups that Espresso for Mac shows as folders, and in separate files by concept in `public/assets/css/`. The website and the control panel look as before, and each page still asks for one file of styles.

### Added
- [How the styles are written](docs/styles.md), and tests that check it.

## 0.32.0 · 28 Dec 2026

### Added
- **SEO**, in the group Website of the panel:
  - A map of the website, with a link to every page.
  - What the search engines can show: the whole website or not, the kinds of pages that are left out, and large images.
  - The codes of Google Search Console, Bing Webmaster Tools and Yandex Webmaster.
  - `robots.txt`, with the lines that the owner adds and the bots that are blocked, and a switch for `sitemap.xml`.
  - Redirects from old addresses to a page or to another website.

### Changed
- The redirect from `artist/various-artists/` to the page of the compilations is in that list, and the owner can change it. It was made by the program.

## 0.31.0 · 28 Dec 2026

### Added
- **Menus**, in the group Website of the panel: the links of the header can be changed too, with its drop-down menus.
- The page of each link is chosen from a list with every page of the website, when it is added and later.

### Changed
- The footer is changed in **Menus**, and no longer at the end of each page that is being changed.
- **Account** is at the top on the right of the panel, with the link to the website and **Sign out**. **Analytics** is in the group Website, and the group "Activity and access" is gone.

### Removed
- The link to the photo credits is no longer added to the footer by itself. The owner links it in a menu or in the text of the footer.

## 0.30.0 · 28 Dec 2026

### Added
- **+ Add** at the end of each column, while a page is being changed: the new block goes right there, and not to the top of the page. It takes the place of the button **Add** of the bar.
- The blocks with tables let the owner choose which columns they show, in their **Options**: songs, albums as a list, artists, loved songs, the songs of an album and the artists that play little.

### Changed
- The options are in the block that they are about. For how long the last song is shown is in **Now playing**, and no longer at the end of every page.
- The plays of the songs of an album are one of its columns. The option that hid them is gone.

### Removed
- **Back to original**, for the blocks of a page and for the footer.

## 0.29.0 · 28 Dec 2026

### Changed
- The page of playlists shows their images as the albums do: one block for each folder, with a link to its page, and **Other playlists** for the ones without a folder. It was a tree of names.
- The image of each row of a list is part of the link of its title, in the lists of songs, albums, stations and results of the search, and in **Now playing**.

## 0.28.0 · 28 Dec 2026

### Changed
- The heading of a block is the link to its whole page. The buttons **See all**, **Full history** and the like are gone, and so is their space.
- The text of a **?** button opens beside it, over the button and with the same right edge, and not in the middle of the screen. Where there is no space over it, it opens under it.
- In **Now playing**, the link to Last.fm is beside the time.

## 0.27.1 · 28 Dec 2026

### Added
- The menu of the Mac agent 0.12.0 shows which website it works for, and asks before a download of another website takes its place.

### Fixed
- Options such as **Bring the images of the playlists** installed the new program and its address, but the agent that starts with the Mac went on with the earlier ones. It now starts again with them.
- The guide gave the number of another option to remove the agent.

## 0.27.0 · 28 Dec 2026

### Removed
- **Reactions** to songs and albums, of 0.21.0.
- The playlist of the most voted songs, which the agent kept in Music. The Mac agent 0.11.0 keeps no playlist there for the website. A playlist of the votes that was already made stays on the website with its songs, and can be deleted in **Playlists**.

### Changed
- The comments are always at the end of their pages: they are no longer a block that can be moved or removed.

## 0.26.0 · 27 Dec 2026

### Removed
- **Keep it in Music too**, of 0.18.0. The playlists of rules are only on the website. If the agent had made one of them in Music, it deletes it there. The playlist of the most voted songs is still kept in Music.

## 0.25.1 · 27 Dec 2026

### Removed
- The video clips of 0.25.0, with the search of the Mac agent for them. A song plays only by its ID on YouTube Music.

## 0.25.0 · 27 Dec 2026

### Added
- **Video clip**, on the page of each song that has an official one. The Mac agent 0.10.0 looks for them, and leaves out concerts, other versions, videos with only the lyrics and those that other websites cannot show.
- What plays stays in a corner while other pages of the website are opened. A second song takes the place of the first one.

### Changed
- **Play** opens the sound of YouTube Music in the corner. YouTube does not allow a player that is hidden or under 200 pixels, so its image is always there.
- The songs of the Mac also go on in the corner.

## 0.24.0 · 27 Dec 2026

### Added
- The number of rows of the tables of artists, songs and albums is set in **Theme**, in the panel. It is 50 until it is changed.
- **View as a list**, beside the orders of the albums: a table with the album, the artist, the year and the genres.
- **Compilations**, on `albums/compilations/`: the albums by Various Artists and the ones that Music has as a compilation. The Mac agent 0.9.0 sends that mark.

### Changed
- The page of Various Artists is now the one of the compilations, and its address is a redirect.

## 0.23.0 · 27 Dec 2026

### Added
- The form of the comments asks for an email address, which only the owner sees in the panel, and for a website, which is optional and is the link of the name.
- The blocked words are also looked for in the email and the website.

### Changed
- Comments are only on the pages of artists, albums, songs, genres and playlists, and on the pages of the owner.

## 0.22.0 · 27 Dec 2026

### Removed
- The comparison with Last.fm of 0.21.0: Last.fm only gives keys of its API to paid accounts.

## 0.21.0 · 27 Dec 2026

### Added
- **Recommendations:** visitors recommend songs on `recommend/`, also ones that are not in the library. The owner accepts them in the section **Recommendations** of the panel.
- **Reactions** to songs and albums with one tap: four kinds, with how many there are of each.
- **Comparison with Last.fm** on `compare/`: artists in common, affinity and what each one could discover. It needs a key of Last.fm in `config.ini`, and the name of the account is not saved.

### Changed
- The comments and the recommendations have the same rules against spam, in `src/Render/FormGuard.php`.

### Fixed
- The most voted songs were not on a home page whose blocks had been changed before 0.17.0.

## 0.20.0 · 27 Dec 2026

### Added
- **Comments** on every page, with answers. They have a name and a text, and need no account. Nothing is on the website until the owner publishes it.
- Section **Comments** of the panel, to publish, answer and remove them, with the words that are not wanted.
- Spam is stopped without puzzles: a signed form that is only given when it is asked for, a hidden field, limits, links and repeated texts.
- **Votes** for the songs that visitors want the owner to listen to: on the page of each song, on the home page and on `votes/`, which also has a search. A vote ends when the song is played.
- Section **Votes** of the panel, which can make a playlist with the most voted songs in Music.
- The search finds the published comments.
- `docs/visitors.md`, with how it works and what is kept of a visitor.

## 0.19.0 · 27 Dec 2026

### Added
- **Musical history**, in Personal: how genres and artists change year by year, with a summary of each year.
- A page for each year, with its months, artists, genres, albums and songs, the places that artists and genres went up or down since the year before, and the artists heard for the first time.
- **Discoveries**, in Explore: half-heard albums, albums never heard, and artists with many songs and few plays. Each list has a page with all of it.
- These lists and the tables by year are blocks too. On a genre, a country, a playlist or another part of the library they are only about its songs.

### Changed
- The years of the charts of plays by year are links to the page of that year.
- The plays by year start in the time zone of the website, as those by month already did.

## 0.18.0 · 27 Dec 2026

### Added
- **Refresh library**, on the first page of the panel: the Mac agent brings the latest changes of Music within a minute.
- When a radio station plays, "Now playing" has its image, country, genres and description, a link to its page, and what the station says that it plays.
- The names, the folders and the descriptions of the playlists of Music are changed in the panel, and the Mac changes them in Music. The same for the name, genre and description of the radio stations, and for new folders. Everything can be undone in **Changes**.
- **Keep it in Music too:** the agent keeps the playlists of rules in Music, and changes their songs when the ones that meet the rules change.
- Folders have a description and an image on the website.
- The images that the playlists and the folders have in Music come to the website with option 6 of the menu of the agent. macOS does not let the login item read them.
- Agent 0.8.0. It has to be downloaded again from the panel.

### Changed
- The agent sends the changes after one minute without more of them, or five at most, instead of 5 and 15.
- A radio station is not a song that was listened to.

### Fixed
- "Database is locked" when two visits wrote at the same time, which could make a synchronisation fail until the next attempt.

## 0.17.0 · 27 Dec 2026

### Added
- Pages are made of rows: of full width, of two or three equal columns, or with a narrow column on either side. Rows are added, moved and removed on the page itself, and any block can be in any column, or take the double of its width.
- A button shares out the blocks of a row so that its columns end at almost the same height, and the last block of each column fills what is left.
- "Last played" block, with the last song played of an artist, an album, a genre, a country, a language, a year, a decade or a playlist.
- An image behind any page, which fades out downwards, and another one behind its heading, with their credits on the page of credits.

### Changed
- The blocks of the home page are about the songs of the page where they are, such as the top genres of a playlist. "Now playing", "Radios" and "Rediscover" are still about the whole library.
- The look of each block depends on the width that it has, and not on the one of the screen.

### Fixed
- A block that had been moved to the narrow column could not have the full width again.

## 0.16.0 · 27 Dec 2026

### Added
- Player of YouTube Music on the page of a song, when its own address there is known. It asks YouTube for nothing until it is opened, and without JavaScript there is only the link. It is in the block **Listen**, which goes above the lyrics now.
- The songs of the Mac are played on the website, in the player of each song, album and playlist, only for the owner and the people that the owner chooses. It is off until it is turned on in the panel.
- Section **Listeners** of the panel: a personal link for each person, which can be replaced or deleted, and how many people can listen at the same time.
- Agent 0.7.0 sends a song when it is asked for. The Mac accepts no connections from outside. The formats that browsers do not play are converted to AAC in the copy that is sent.
- `docs/listening.md`, with how it works and its limits.

## 0.15.0 · 27 Dec 2026

### Added
- Fonts in **Theme** for the text, the titles and the menus: of the device, or of Google Fonts. The latter are copied to the website, which serves them, so no visitor asks Google for anything.
- A page for each chart of the statistics, with all its values.
- `?hl=` after any address opens it in that language, and the next pages too. The choice of language in the footer is a link to it, and search engines find each language. **A link for each language**, in Site settings, turns it off.
- A soft light on the panels under the pointer.

### Changed
- The charts of the statistics show 10 values, with the most recent dates first. How many is changed on the page itself.
- The pill of the languages, of the orders of the albums and of the other choices slides to the option under the pointer.
- The choice of light, dark or system theme is three small icons, at the right of the footer.

### Removed
- **Genres in Statistics** and **Months in Statistics**, in the control panel.

### Fixed
- The names of the section menu on phones were one over another.

## 0.14.0 · 26 Dec 2026

### Added
- **Correct songs** in the panel: the tags of one song or of many at once. The website changes at once, and the Mac agent writes the changes in the audio files and in Music, with the favourites and the ratings.
- The bar of the owner has a link to correct the songs of the page.
- Playlists in Music with the songs of any list.
- **Changes**, with the value before and after of everything that was asked to the Mac. Each change can be undone.
- The agent keeps a copy of the tags of all the songs before the first change. `agent.py tags` makes another one and puts one back.
- Agent 0.6.0. It has to be downloaded again from the panel: the one before does not take corrections.

### Changed
- An album or an artist that has another name in all its songs is the same one, with its images and data, and its old address leads to the new one.
- The plays of a song stay with it when its title, artist or album changes.
- The agent also reads the lyricist, conductor, remixer, release country and key of M4A files.

## 0.13.0 · 26 Dec 2026

### Added
- Any picture of an artist, an album, a song, a playlist or a radio station is replaced on its own page, while it is being changed. The old one is deleted, and the synchronisation does not bring it back.
- Pages of the owner, such as "About", with title and content in each language, drafts, their own address, and a place in the site map and in the search, which also finds the texts on the general pages. The new section **Pages** of the panel creates them and recovers the deleted ones.
- The whole footer is changed on the website: columns, links, texts and order, and whether it has the choices of language and colours.

### Changed
- The field with the text of the footer is now next to its links.
- The page of credits leaves out the photos that have been replaced.

## 0.12.1 · 26 Dec 2026

### Fixed
- The results of the search show the image that the owner gave to a playlist.

## 0.12.0 · 26 Dec 2026

### Added
- `combine/`, in Explore: a genre, a decade, a country and a language at the same time, or some of them, with their figures, charts, albums and songs. The pages of genres, countries, languages and decades lead to it.
- Order of the tables by any column, and the other way around, by pressing its name: songs, artists, loved songs and playlists. Only the table changes, not the whole page, and it works without JavaScript too.
- Results page of the search, which opens with Enter. It looks into every public text: names, lyrics, biographies, notes, credits, labels, descriptions and texts of the owner. It corrects typing mistakes, finds phrases between quotation marks, shows where the words are, separates the results by kind and suggests combinations.
- `docs/search.md`, with how to add more content to the search, and tests of the orders, the combinations and the search.

### Changed
- The orders of the albums are buttons with one word, such as "Added" or "Year", and pressing one again turns the order around. The old addresses, such as `albums/year/`, lead to the new ones.
- Enter in the search window opens the results page. The arrows choose a suggestion.
- The analytics do not count another order of a list as a page view, nor another page of the results as a search.

## 0.11.0 · 26 Dec 2026

### Added
- The pages are changed on the website itself. With the session of the panel open, a bar has **Edit page**: blocks are dragged, added and removed there, and visitors see the change at once. Without JavaScript there are buttons for everything.
- Texts of the owner on any page, such as an opinion about an artist, an album or a genre, in each language.
- Every page of the library is made of blocks: also the dates, statistics, loved songs, radio stations, playlists and credits. All of them can have the blocks of the home page.
- The editor of texts has headings, quotations and the title of the links.

### Changed
- The session of the panel counts on the whole website. Nobody has to enter again.
- The database is updated on the first visit after an update, not on the first one to the panel.

### Removed
- **Home layout** and **Page layouts** of the panel. What was chosen there is kept.

## 0.10.3 · 26 Dec 2026

### Added
- Website of the project on GitHub Pages, made from `docs/`, without JavaScript.
- Pages with frequent questions and with the reasons of the main technical choices.
- Screenshots in the README, which says first what the project does and links to a real website.

## 0.10.2 · 26 Dec 2026

### Changed
- `tools/publish.sh` leaves only the newest backup in `var/backups`. It deletes the older ones there after checking the new one, and keeps all of them if the check fails. The server still keeps the last 14.

## 0.10.1 · 26 Dec 2026

### Changed
- The README and the installation guide say apart what is needed on the Mac and on the server, and what everything has been tried on.

## 0.10.0 · 26 Dec 2026

### Added
- Installer at `install/`, in seven languages: it checks the server, writes `config.ini`, makes the database and creates the account of the panel. It asks for a code that is in a file of the server, and it is closed as soon as there is a `config.ini` or a database.
- Installation guide in `docs/install.md`: requirements, upload, installation, first load, updates and problems. No terminal is needed.
- `tools/package.sh`, which makes the ZIP file to install: the program, which goes outside the public folder, and the public folder, which finds it by itself.
- Interchangeable importers: `tools/db_import.php` reads a package, a CSV file with songs or the history of Last.fm. How to add another one is in `docs/import-format.md`.
- Tests of the installer and the importers.

## 0.9.0 · 26 Dec 2026

### Added
- The analytics say how many sessions are direct, organic (from a search engine) or referral.
- The list of where visits come from has the page with the link, when the other website gives it, and opens it.
- `utm_source` in the address of a link says where it is, for the websites and apps that do not give it.

### Changed
- A visit from another page of the same domain, outside the website, has that page as its source.
- The source is the one of the first page of each session.

## 0.8.1 · 26 Dec 2026

### Fixed
- `tools/backup.php` puts all the files in the archive at once. It wrote the whole archive again for each image, and took sixteen minutes on the server.

## 0.8.0 · 26 Dec 2026

### Added
- `tools/publish.sh` publishes the website on a server over SSH: it runs the tests, makes a backup, changes the program and goes back by itself if the new version does not work. Described in `docs/publishing.md`.
- First installation outside the public folder, tried inside the server before it is shown. What the public folder had before is kept, and can come back.
- Encrypted backups: `tools/backup.php`, for a cron job, and `tools/backup_restore.php`. The key that opens them is not on the server.
- Address `health`, which says whether each part works, and a workflow of GitHub that asks for it twice an hour.
- `tools/agent_download.php`, which writes the download of the Mac agent without the panel.

### Changed
- HTTP redirects to HTTPS when `base_url` has HTTPS.

## 0.7.1 · 26 Dec 2026

### Added
- Blocked bots, in the section Analytics of the control panel: the ones that are chosen get an error 403 instead of the page. The list has the bots of the access log and the best known ones, and others can be added.

## 0.7.0 · 26 Dec 2026

### Added
- The analytics only count people: the visitors whose browser runs the script of the website. The bots that say that they are a browser are counted apart, among the bots.
- The visits of the owner do not count, from any browser where the panel has been opened.
- Option `--own` of `tools/analytics_update.php`, to leave out the visits from an address.

### Changed
- The script of the website asks for the song that plays on every page, which is what shows that the visitor is a person.

## 0.6.1 · 26 Dec 2026

### Added
- Setting `access_log_rotated`, for servers that leave the lines of the access log in another file before they add them to the one of the month, as cPanel does.

### Fixed
- Visits between the last reading and the moment when the server empties the log were lost. Lines that are in two files at the same time count once.

## 0.6.0 · 26 Dec 2026

### Added
- `tools/analytics_update.php`, for a cron job of the server: it reads the new lines of the access log and adds the visits to the analytics of the panel. Described in `docs/analytics.md`.
- Settings `access_log` and `access_log_archive`.
- Country of each visit, from a free list of DB-IP that is downloaded once a month. No address is sent anywhere or kept.
- The analytics say when the log was last read.
- Tests of the analytics.

### Changed
- Referrers, devices, browsers and systems count page views, and countries count the visitors of each day, as the static website did.
- The list of languages includes the visitors who see the default one.
- Browsers ask for `site.js` once a day, so that the log has the language of each visitor.
- The panel only says that the agent is old when the agent itself has changed.

## 0.5.0 · 26 Dec 2026

### Added
- Mac agent: it loads the library in the website the first time, and then sends only the differences, the plays and the song that is playing. Described in `docs/agent.md`.
- API at `api/` for the agent, with a token that can be replaced. Each synchronisation is applied whole or not at all.
- Section "Mac agent" in the panel: state, pause, download of the agent with the address and the token inside, and jobs to look for countries, photos, links and Discogs data.
- Section "Agent guide" in the panel, in seven languages: requirements, installation, permissions, use, removal and what is sent.
- Menu of the agent, in the language of the panel, to start it, install it as a login item, stop it, write the song IDs in bulk, load a Last.fm export and remove it.
- When more than one in ten songs is missing, nothing is deleted until the panel accepts it.
- Covers and photos follow their page when its address changes, and playlists without an image get one made of covers.

### Changed
- `agent/song_ids.py` works with the files of Music and keeps the IDs that the website already has.
- The setting `api_token` of `config.ini` is no longer needed.

## 0.4.0 · 26 Dec 2026

### Added
- Control panel at `admin/`, in seven languages: dashboard, playlists, radio stations, names and countries, Discogs, site settings, layout of every page, theme, analytics and account. Described in `docs/panel.md`.
- Each field is saved when it changes, and blocks and stations are ordered by dragging them. Without JavaScript there are Save buttons and arrows.
- Entry with email and password, passkeys, and an optional second step with recovery codes. Failed attempts are limited.
- Lists of what needs attention: songs, artists and albums with data missing, names with several spellings, and plays that are not in the library.
- Editor for the texts of the website, which keeps only safe HTML, with a translation for each language.
- Order of the songs on the pages of genres, and tops on the pages of years.
- `tools/panel_reset.php`, to delete the account when nobody can enter.
- `discogs-masters` in the import format, and tests of the panel.

### Changed
- An import keeps what was changed in the panel. `tools/db_import.php --replace` makes the package go before it.
- The PHP extensions `curl`, `gd` and `openssl` are needed.
- The database is updated by itself on the first visit to the panel.

## 0.3.0 · 26 Dec 2026

### Added
- Website in PHP, ported from the static one: every page is written on the server from the database, in seven languages and with the light, dark or system theme. It works without JavaScript.
- Language and theme in cookies, chosen with buttons in the footer. Each page keeps one address in all the languages.
- Page cache on disk, kept apart by language and theme, and cleared by each import.
- Search in the whole library with SQLite FTS5, without accents, case or punctuation. Languages and countries are found by their name in any language of the interface.
- Redirects from every old address, and a page for what is no longer in the library.
- Interface texts in `languages/*.po`. `tools/i18n.php` compiles and checks them.
- `Start Website.command`, to see the website on a Mac with a double click.
- `docs/website.md`, and tests of the website.

### Changed
- SQLite 3.34 or later is needed.
- The import works out the totals and dates of songs, albums, artists and genres, and fills the search index.

### Fixed
- The heading of an album, song or artist shows whole the letters that go below the line.
- Contrast of chips, secondary text, hearts and violet buttons, which now meet WCAG 2.2 level AA in both themes.
- Text wider than the screen on phones, in the footer and the search page.

## 0.2.0 · 26 Dec 2026

### Added
- SQLite schema: songs, artists, albums, genres, groupings, languages, countries, playlists, radio stations, listening history, settings and every address the site has had.
- Storage layer in `src/Storage/`. Only `Db.php` knows the database engine.
- Import of a library package, described in `docs/import-format.md`. Artists, albums, playlists and addresses are worked out from the tags. Old addresses redirect or are archived, never lost.
- `tools/db_install.php` and `tools/db_import.php`.
- Invented sample library in `sample/`, used by the tests and for development.
- Own ID of each song in the tags of its file: `agent/song_ids.py` checks, writes and removes the IDs of a whole library. Described in `docs/song-ids.md`.
- Tests of the import and of the song IDs.

## 0.1.0 · 25 Dec 2026

### Added
- Folder structure, with web access denied in every folder outside `public/`.
- `.gitignore` for settings, databases, library data and backups.
- `config.sample.ini` with the first settings of an installation.
- README and Definition of Done.
- Secret scan on every push and pull request, with extra rules for email addresses, IP addresses and personal folder paths.
