# Import format

A package is a folder with one `.jsonl` file per kind of record: UTF-8, one JSON object per line. Every file is optional. The [sample library](../sample/) is a complete example.

```
php tools/db_import.php --database=/path/to/library.db /path/to/package
```

The import happens in one transaction: if a record is wrong, nothing changes. Loading the same package again changes nothing either.

What was changed in the [control panel](panel.md) goes before the package. With `--replace`, the package goes before it.

Dates are Unix seconds, <abbr title="Coordinated Universal Time">UTC</abbr>. A field without a value is left out. Fields in **bold** are required.

## Files that replace what was there

A record that is not in the file leaves the library. Its address then shows an archive page.

| File | Fields |
|---|---|
| `songs` | **`id`** ([own ID](song-ids.md)), **`title`**, **`artist`**, **`album_artist`**, **`album`**, `genre`, `grouping`, `language` (several values are separated by slashes), and the other columns of the `songs` table that come from the Mac |
| `aliases` | **`kind`** (`artist`, `album`, `genre`, `grouping`, `language`), **`name`**, **`variants`** |
| `credits` | **`name`** of the joint credit, **`members`** |
| `stations` | **`id`**, **`name`**, **`stream`**, `website`, `genre`, `city`, `country`, `language`, `description`, `image`, `enabled` |
| `playlists` | **`id`**, **`kind`** (`folder`, `manual`, `smart`, `web`), **`name`**, `parent`, `description`, `items` (IDs of songs and stations), `rules` (only for `web`) |

The [Mac agent](agent.md) sends these same records, but only the ones that change, and says which ones left. It adds `sent`, a hash of the record, and `cover_hash`, of the image inside the file.

Tags go as they are in the file. Aliases, languages, artists, albums and addresses are worked out by the import.

## Files that add or update

| File | Fields |
|---|---|
| `settings` | **`name`**, **`value`** |
| `artists` | **`name`**, `country`, or `country_code` with two letters, `country_source` (`manual`, `musicbrainz`), `musicbrainz_id`, `country_checked_at`, `photo_checked_at`, `discogs`, `photo` |
| `albums` | **`artist`**, **`title`**, `discogs_status`, `discogs`, `chosen` (data of the Discogs record that was chosen in the panel), `links` (by service: `url`, `score`, `checked_at`) |
| `discogs-masters` | **`id`**, **`title`**, **`artist`**, `year`, `genres`, `styles`: records that are candidates of an album, to show them in the panel |
| `song-links` | **`song`**, **`service`**, `url`, `score`, `checked_at` |
| `plays` | **`at`**, **`artist`**, **`title`**, **`source`** (`lastfm`, `music`), `album`, `song` |
| `loved` | **`artist`**, **`title`**, `at`: songs loved in Last.fm |
| `urls` | **`key`**, **`path`**, `wanted`, `old`, `title`, `artist`, `parent`: addresses of an earlier website, which keep working |

Rules of a `web` playlist: `match` (`any`, `all`), `genre`, `grouping`, `language`, `year_from`, `year_to`, `decade`, `min_plays`, `loved`, `added_after` (`YYYY-MM-DD`), `sort` (`title`, `artist`, `year`, `plays`, `added`), `reverse` and `limit`.
