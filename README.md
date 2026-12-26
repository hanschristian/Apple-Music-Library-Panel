# Apple Music Library Panel

Fast, accessible website and control panel for a personal Apple Music library. PHP 8 + SQLite, works without JavaScript.

**Status:** early development. Version 0.2.0 has the database and the import. There is no website to install yet.

## What it will do

- Publish a personal library as a website: artists, albums, songs, genres, playlists, radio stations and listening history.
- Update the website when the library changes in Music, through an agent on the Mac.
- Offer a control panel at `/music/admin/` where each field is saved as it is edited.
- Offer the Mac agent as a download in the panel, with a page that explains how to use it and how it works.
- Show the interface in English, Spanish, French, German, European Portuguese, Italian and Japanese.

## Requirements

- A Mac with macOS and a library in the Music app. An Apple Music subscription is not needed for songs stored as files on the Mac.
- Web hosting with PHP 8.1 or later, with the extensions `intl`, `mbstring` and `pdo_sqlite`, and SQLite 3.26 or later.
- Optional: a Last.fm account, to add its listening history from an export file.

The minimum versions will be listed with the first version that can be installed.

## How it works

- **Server:** PHP 8 and one SQLite file. There is no framework and no database server.
- **Page cache:** each page is written to disk on its first visit and removed when its data changes.
- **Mac agent:** it reads the Music library and the tags of the audio files, then sends only the differences to an authenticated API.
- **JavaScript:** optional wherever possible. Without it, the panel shows a Save button.

## Folders

| Folder | Contents |
|---|---|
| `public/` | Site, `admin/`, `api/` and `assets/`. The only folder that is served |
| `src/` | `Storage/`, `Render/`, `I18n/`, `Panel/`, `Analytics/` and `Sync/`. Only the storage layer knows the database engine |
| `templates/` | Plain PHP templates |
| `languages/` | Interface texts: one `.pot`, and one `.po` and `.mo` per language |
| `sql/sqlite/` | Database schema, applied in order |
| `agent/` | macOS agent and library importer, in Python |
| `sample/` | Invented library, for development and tests |
| `tests/` | Tests, which use only the invented library |
| `tools/` | Command line tools: translations, accessibility check and database installation |
| `docs/` | Documentation |

## Song IDs

Each song is known by an ID of its own, written in the tags of its audio file. [How it works and how to add it to a whole library](docs/song-ids.md).

## Settings and private data

This repository holds only the engine. Each installation keeps its own `config.ini`, database, images and logs outside Git. [`config.sample.ini`](config.sample.ini) lists the settings.

Every push is scanned for passwords, keys, email addresses, <abbr title="Internet Protocol">IP</abbr> addresses and personal folder paths.

## Development

Changes are made and reviewed in a development environment on the Mac, with its own settings and database. They are published in production only once they are approved.

To load the invented library into a new database, and to run the tests:

```
php tools/db_import.php --database=/path/to/sample.db sample
php tests/run.php
python3 -m unittest discover tests
```

The tests of the agent need `agent/requirements.txt`. Real libraries are loaded in the same way, from a package in the [import format](docs/import-format.md).

Every change starts as an issue and follows the [Definition of Done](docs/definition-of-done.md). Versions are listed in the [changelog](CHANGELOG.md).

## Licence

[MIT](LICENSE)
