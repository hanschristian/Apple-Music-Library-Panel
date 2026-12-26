# Apple Music Library Panel

Fast, accessible website and control panel for a personal Apple Music library. PHP 8 + SQLite, works without JavaScript.

**Status:** version 0.10.1 has the website, the control panel, the Mac agent, the analytics and an installer. **[Install it on your web hosting](docs/install.md)**, without a terminal.

## What it does

- Publish a personal library as a website: artists, albums, songs, genres, playlists, radio stations and listening history.
- Update the website when the library changes in Music, through an agent on the Mac.
- Offer a [control panel](docs/panel.md) at `/music/admin/` where each field is saved as it is edited.
- Offer the [Mac agent](docs/agent.md) as a download in the panel, with a page that explains how to use it and how it works.
- Show the interface in English, Spanish, French, German, European Portuguese, Italian and Japanese.

## Requirements

- **Mac:** macOS with the Music app (10.15 Catalina or later; only tried on macOS 15 Sequoia), Python 3.9 or later, and a library in Music. macOS offers to install Python when it is missing. An Apple Music subscription is not needed for songs stored as files on the Mac.
- **Server:** web hosting with PHP 8.1 or later, with the extensions `curl`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_sqlite` and `zlib`, and SQLite 3.34 or later with FTS5. Apache or LiteSpeed with `mod_rewrite`, or nginx. A folder outside the public one. HTTPS, unless the website is on the same Mac.
- **Optional:** a Last.fm account, to add its listening history from an export file.

The [installation guide](docs/install.md) has the details and what it has been tried on, and the installer checks the server.

## How it works

- **Server:** PHP 8 and one SQLite file. There is no framework and no database server.
- **Page cache:** each page is written to disk on its first visit, in each language and theme, and all of them are removed when the data changes.
- **Languages:** each page has one address. The visitor chooses the language in the footer, and a cookie remembers it. Until then, the page is in the language of the browser. Search engines see the default language.
- **Mac agent:** it reads the Music library and the tags of the audio files, then sends only the differences to an authenticated API. [How it works](docs/agent.md).
- **Analytics:** a cron job reads the access log of the server. There are no cookies, and no <abbr title="Internet Protocol">IP</abbr> address is kept. [How it works](docs/analytics.md).
- **JavaScript:** optional wherever possible. Without it, the panel shows a Save button.

## Folders

| Folder | Contents |
|---|---|
| `public/` | Site, `admin/`, `api/` and `assets/`. The only folder that is served |
| `src/` | `Storage/`, `Render/`, `I18n/`, `Panel/`, `Analytics/`, `Sync/` and `Install/`. Only the storage layer knows the database engine |
| `templates/` | Plain PHP templates |
| `languages/` | Interface texts: one `.po` per language, and the `.php` that `tools/i18n.php` writes from it. `en.po` has all the texts |
| `sql/` | Schema of the library, in `sqlite/`, and of the visits, in `analytics/`. Applied in order |
| `agent/` | Mac agent, in Python. It is not served, but the panel needs it to make the download |
| `sample/` | Invented library, for development and tests |
| `tests/` | Tests, which use only the invented library |
| `tools/` | Command line tools: translations, database installation, import, reading of the access log, backups, publication, download of each version and reset of the account of the panel |
| `docs/` | Documentation |

## Song IDs

Each song is known by an ID of its own, written in the tags of its audio file. [How it works and how to add it to a whole library](docs/song-ids.md).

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

With `environment = "devel"` no page is kept in the cache, so each change is seen at once. After a change in a `.po` file, run `php tools/i18n.php`. [How the website works](docs/website.md).

To run the tests:

```
php tools/i18n.php --check
php tests/run.php
python3 -m unittest discover tests
```

The tests of the agent need `agent/requirements.txt`. Real libraries are loaded in the same way, from a package in the [import format](docs/import-format.md).

Every change starts as an issue and follows the [Definition of Done](docs/definition-of-done.md). Versions are listed in the [changelog](CHANGELOG.md).

## Licence

[MIT](LICENSE)
