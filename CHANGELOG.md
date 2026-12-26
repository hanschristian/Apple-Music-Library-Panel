# Changelog

All notable changes to Apple Music Library Panel. Versions follow [semantic versioning](https://semver.org/).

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
