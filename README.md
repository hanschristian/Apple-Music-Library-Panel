# Apple Music Library Panel

**Your own Last.fm, with your own data under your control, and a better way to explore your music library.** It turns the Apple Music library of a Mac and its listening history into a self-hosted, fast and accessible website: artists, albums, songs, genres, playlists, radio stations, charts and statistics, with a control panel, and an agent on the Mac that keeps everything up to date.

PHP 8 and one SQLite file. No framework, no database server, no cookies to track anyone, and every page works without JavaScript.

**[See it live](https://hanschristian.net/music/)**, with a library of 8,700 songs and 219,000 plays · **[Install it](docs/install.md)** without a terminal · **[Latest version](https://github.com/hanschristian/Apple-Music-Library-Panel/releases/latest)** · **[Questions](docs/faq.md)**

[![Home page of the website, with the figures of the library, the last song that was played and the lists of recent songs](docs/images/home.jpg)](https://hanschristian.net/music/)

| An artist | An album |
|---|---|
| ![Page of an artist, with a photo, a biography, the most played songs and the last ones played, over an image chosen by the owner](docs/images/artist.jpg) | ![Page of an album, with its cover, its genres, its year and its songs with their plays](docs/images/album.jpg) |
| **A song** | **Statistics** |
| ![Page of a song, with its cover, its data, a button to play it and links to listening services](docs/images/song.jpg) | ![Statistics page, with bars for the songs of each genre and each decade](docs/images/statistics.jpg) |
| **Radio stations** | **Playlists** |
| ![Page of the radio stations, with a map of the world that has a point in each of their cities](docs/images/radio.jpg) | ![Page of the playlists, with their images in a block for each folder](docs/images/playlists.jpg) |

## Why

Last.fm keeps the listening history of many people, on its servers and by its rules. This project keeps the one of one person in a file of their own, joins it to the library that it comes from, and makes both easy to explore. It was made for [a real library](https://hanschristian.net/music/), and anyone with a Mac and web hosting can use it. It is free and it is not a commercial product.

## What it does

- **Your library as a website:** artists, albums, songs, genres, languages, countries, decades, playlists and radio stations, each one with its own page.
- **Your listening history, in your hands:** charts, statistics, what is playing now and what you played on this day in other years. It keeps recording what you play in Music on the Mac, and the history of Last.fm can be added from an export.
- **What you have forgotten:** [how your music changes](docs/website.md#statistics) year by year, and [discoveries](docs/website.md#discoveries) among the albums and artists that you hardly play.
- **Find anything:** up to four genres, a decade, a country, a language and the year of listening [at the same time](docs/website.md#combinations), and a [search](docs/search.md) that reads names, lyrics, biographies and credits, also with typing mistakes.
- **Tags corrected once:** what is corrected in the panel, in one song or in hundreds, is written [in the audio files and in Music](docs/corrections.md), and can be undone.
- **Radio stations** on a [map of the world](docs/website.md#radio-stations), which play on the website.
- **Songs that play:** a song that is on YouTube Music has its player, which goes on in a corner while other pages are opened. The owner and the people they choose can also [listen to the songs of the Mac](docs/listening.md) on the website.
- **Visitors take part:** they [comment, react, vote](docs/visitors.md) for what the owner listens to next and recommend songs, without an account here. The owner decides what is published.
- **Always up to date:** the [Mac agent](docs/agent.md) reads Music and sends only what changes. It is downloaded from the panel, which also explains how to use it.
- **A [control panel](docs/panel.md)** where each field is saved as it is edited: playlists made of rules, radio stations, menus, colours, fonts, languages, texts, redirects and what search engines can show. It has passkeys and a second step to enter.
- **[Pages that are changed in place](docs/editing.md)**: blocks are dragged, added and removed on the website itself, each page can have texts of the owner, any picture can be replaced, and there can be new pages, such as "About".
- **Seven languages:** English, Spanish, French, German, European Portuguese, Italian and Japanese.
- **[Analytics](docs/analytics.md) without tracking:** they are read from the access log of the server.

![Dashboard of the control panel, with the figures of the library, what needs attention and how much data has been found](docs/images/panel.jpg)

| Theme | Analytics |
|---|---|
| ![Section Theme of the control panel, with each colour of the light and the dark theme](docs/images/theme.jpg) | ![Section Analytics of the control panel, with the visits of the last 30 days, the bots and the most viewed pages](docs/images/analytics.jpg) |

## Requirements

- **Mac:** macOS with the Music app (10.15 Catalina or later; only tried on macOS 15 Sequoia), Python 3.9 or later, and a library in Music. macOS offers to install Python when it is missing. An Apple Music subscription is not needed for songs stored as files on the Mac.
- **Server:** web hosting with PHP 8.1 or later, with the extensions `curl`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_sqlite` and `zlib`, and SQLite 3.34 or later with FTS5. Apache or LiteSpeed with `mod_rewrite`, or nginx. A folder outside the public one. HTTPS, unless the website is on the same Mac.
- **Optional:** a Last.fm account, to add its listening history from an export file.

The [installation guide](docs/install.md) has the details and what it has been tried on, and the installer checks the server.

## How it works

- **Server:** PHP 8 and one SQLite file. There is no framework and no database server.
- **Page cache:** each page is written to disk on its first visit, in each language and theme, and all of them are removed when the data changes.
- **Light files:** styles, scripts and pages are sent without comments or spare spaces, and images as WebP copies of the size that the page needs. The sources stay readable, and there is nothing to build.
- **Languages:** each page has one address. The visitor chooses the language in the footer, and a cookie remembers it. Until then, the page is in the language of the browser. `?hl=es` after the address opens it in Spanish, and search engines find every language with it.
- **Mac agent:** it reads the Music library and the tags of the audio files, then sends only the differences to an authenticated API, and writes back what is corrected in the panel. [How it works](docs/agent.md).
- **Analytics:** a cron job reads the access log of the server. There are no cookies, and no <abbr title="Internet Protocol">IP</abbr> address is kept. [How it works](docs/analytics.md).
- **JavaScript:** optional wherever possible. Without it, the panel shows a Save button. Only the passkeys and the player of YouTube need it.

## Folders

| Folder | Contents |
|---|---|
| `public/` | `index.php`, which answers every address, also the ones of `admin/` and `api/`, and `assets/`. The only folder that is served |
| `src/` | `Storage/`, `Render/`, `I18n/`, `Panel/`, `Analytics/`, `Sync/` and `Install/`. Only the storage layer knows the database engine |
| `templates/` | Plain PHP templates |
| `languages/` | Interface texts: one `.po` per language, and the `.php` that `tools/i18n.php` writes from it. `en.po` has all the texts |
| `sql/` | Schema of the library, in `sqlite/`, and of the visits, in `analytics/`. Applied in order |
| `agent/` | Mac agent, in Python. It is not served, but the panel needs it to make the download |
| `sample/` | Invented library, for development and tests |
| `tests/` | Tests, which use only the invented library |
| `tools/` | Command line tools: translations, database installation, import, reading of the access log, backups, publication, download of each version, copies of the images, language of the songs, places of the map and reset of the account of the panel |
| `docs/` | Documentation, which is also the [website of the project](https://hanschristian.github.io/Apple-Music-Library-Panel/) |

## Song IDs

Each song is known by an ID of its own, written in the tags of its audio file. [How it works and how to add it to a whole library](docs/song-ids.md). [`Song Languages.command`](docs/languages.md) corrects the language of the songs.

## Settings and private data

This repository holds only the engine. Each installation keeps its own `config.ini`, database, images and logs outside Git. [`config.sample.ini`](config.sample.ini) lists the settings.

Every push is scanned for passwords, keys, email addresses, <abbr title="Internet Protocol">IP</abbr> addresses and personal folder paths.

## Development

Changes are made and reviewed in a development environment on the Mac, with its own settings and database. They are [published in production](docs/publishing.md) only once they are approved.

To see the website with the invented library, run the first command, install it at `http://localhost:8000/music/`, and run the second one in another window. The settings and the data go in `config.ini` and `data/`, which are never committed. The panel is at `http://localhost:8000/music/admin/`:

```
php -S localhost:8000 public/index.php
php tools/db_import.php sample
```

On a Mac, a double click on `Start Website.command` does the same without Terminal.

With `environment = "devel"` no page is kept in the cache, so each change is seen at once. After a change in a `.po` file, run `php tools/i18n.php`. [How the website works](docs/website.md). [How the styles are written](docs/styles.md).

To run the tests:

```
php tools/i18n.php --check
php tests/run.php
python3 -m unittest discover tests
```

The tests of the agent need `agent/requirements.txt`. Real libraries are loaded in the same way, from a package in the [import format](docs/import-format.md).

Every change starts as an issue and follows the [Definition of Done](docs/definition-of-done.md). Versions are listed in the [changelog](CHANGELOG.md).

## Author

Designed and developed by [Hans Christian](https://hanschristian.net/). The reasons behind the main technical choices are in [Design decisions](docs/design.md).

## Licence

[MIT](LICENSE): every copy has to keep its copyright line, with the link to the project. The covers in the screenshots belong to their owners and are not part of the licence. The list of cities is from [GeoNames](https://www.geonames.org/), under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/), and the map from [Natural Earth](https://www.naturalearthdata.com/), in the public domain.

This project is independent. It is not affiliated with Apple, Last.fm or Discogs. Apple Music and macOS are trademarks of Apple Inc.
