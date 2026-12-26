# Changelog

All notable changes to Apple Music Library Panel. Versions follow [semantic versioning](https://semver.org/).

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
