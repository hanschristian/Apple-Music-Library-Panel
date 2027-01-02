# The Mac agent

A program that runs on the Mac where the Music library is. It loads the library in the website the first time, and then sends only what changes, the plays and the song that is playing. It also makes the [changes in Music](corrections.md) that the panel asks for. The panel has it as a download in **Mac agent**, and explains in **Agent guide** how to install, use and remove it, in every language of the interface. This page is for development.

It is not signed or notarised by Apple, so the first time it has to be allowed in System Settings > Privacy & Security.

## The download

`src/Sync/Download.php` makes the file in the moment: the folder `agent/`, the address of the website, the token, and the texts of the menu in the language of the panel. The token is worked out from a random key of the database and `session_secret`, so it is not written anywhere on the server. "Replace the token" makes another key.

`Apple Music Library Panel Agent.command` opens a menu: start it in the window, install it as a login item, stop it, write the [song IDs](song-ids.md), load a Last.fm export, bring the images of the playlists and remove everything.

An agent works for one website, whose address the menu shows. When a download is of another one, such as the development copy, every option asks before it takes the place of the first one. Any option that installs the program stops the agent that starts with the Mac, and starts it again with the new one at the end.

## On the Mac

| Where | What |
|---|---|
| `~/Library/Application Support/Apple Music Library Panel/` | Everything the agent has |
| `program/`, `venv/` | Its code, and the Python libraries of `requirements.txt` |
| `config.json` | Address and token, only readable by the user |
| `state/` | What it knows of the files, the website and the plays. Without it, it starts again with the IDs of the website |
| `backups/` | Copies of the tags, from before the first correction, and of the plays of Music |
| `agent.log`, `errors.log` | What it does, and what stopped it |
| `~/Library/LaunchAgents/apple-music-library-panel-agent.plist` | Its only login item, if it is installed |

macOS asks for two permissions: Media & Apple Music, and Automation > Music.

## What it does

| Every | It looks at |
|---|---|
| 15 seconds | The song or the radio station that plays, which it pauses when the owner has started something later on the website, and, if it is turned on, whether someone wants [to listen](listening.md): every 2 while someone who can is there |
| 1 minute | The library, and what the panel asks for |
| 5 minutes | The size and date of the files |
| 1 day | Countries, photos and links that are missing |

After one minute without changes, or 5 at most, it reads the library and the tags of the files that changed, and compares a hash of each record with the ones that the website has. When songs and stations were only played, it waits for one hour since the last time. Orders of the panel go first, and never at the same time as a synchronisation, which follows them. Synchronisations and jobs run apart, with low priority.

Music counts how many times each radio station is played, but not for how long. The agent adds the time between two looks when a station plays, up to one minute, so the hours in which the Mac sleeps do not count, nor the ones in which the agent is paused or closed. Each time that a station is played is a row, and it is sent once an hour while it grows. Without a connection, or when the website does not answer, the rows wait in `state/` until they can be sent, and none counts twice. The hours before the version 0.16.0 were never kept.

What the owner [plays on the website](website.md#plays-of-the-owner) is added to the plays of Music, with the date of the last one, once an hour at most. If Music is closed, it is opened behind the other apps, and closed afterwards. While the Mac is off, the plays wait on the website. How many plays each song has to end with is noted in `state/` before Music is told, so none is added twice, also if something stops in the middle. The plays that wait are added to what Music says, so the website always has both.

Where the website [has more plays than Music](website.md#the-same-plays-as-music), Music gets that number in the same step. With more than 20 to change, a copy of the plays and the last date of every song and station goes first to `backups/`. To put one back, pause the agent in the panel and run `agent.py plays restore FILE`. When the agent goes on, it raises them again wherever the website has more.

If more than 20 songs and more than one in ten are missing, nothing is sent until the panel accepts it: a disk is probably not connected.

The files of Discogs are read in the Mac, only when the panel asks for it, and deleted afterwards. An album is found by its artist and its title:

- Discogs numbers the artists with the same name, such as Oasis (2), and keeps other spellings of each one. All of them count.
- Words such as Deluxe Edition or Original Soundtrack do not count in the title. If the rest is the same, the oldest record is chosen.
- The order of the words does not count either, nor articles, or whether a volume is II or Vol. 2. Unlimited II of Kay Rush is also Kay Rush Presents Unlimited II.
- A record of several artists counts if one of them is the artist of the album, or if it is a collection of the same year with a title of three words or more. If not, or if its title is only similar, it is left to choose in the panel.
- Many records have no master, which is what groups the editions of an album. They are only found with the complete reading, a download of about 10 GB. The short reading does not remove what the complete one found.

## Code

| File | What it has |
|---|---|
| `agent.py` | The main process and its commands: `run`, `sync`, `job`, `orders`, `covers`, `listen`, `tags`, `ids`, `lastfm` |
| `music.py` | Everything that is asked to Music |
| `tags.py`, `pictures.py` | Tags and covers of the files |
| `orders.py`, `tag_writer.py` | What the panel asks to change, and the tags of one file |
| `playlist_covers.py` | Images of the playlists of Music |
| `library.py` | The records, their IDs and the differences |
| `plays.py`, `lastfm.py` | What was played: on the Mac, and in an export of Last.fm |
| `station_time.py` | For how long each radio station plays |
| `web_plays.py` | What the owner plays on the website, for Music, and the plays that Music lacks |
| `listen.py` | The songs that someone listens to on the website |
| `lookups.py`, `discogs.py` | Countries, photos, links, and the files of Discogs |
| `song_ids.py` | IDs in the tags, in bulk |
| `website.py`, `settings.py` | The API, and the folder on the Mac |

## The API

It is at `api/`, inside the address of the website. Every request has the token in the header `X-Agent-Token`, and every answer is JSON. The agent only sends the token with HTTPS, or to the same Mac.

| Request | What it does |
|---|---|
| `GET state` | `revision` of the library, jobs that the panel asks for, number of `orders` and of `plays` that wait, how many songs and stations are `behind` in Music, whether it is paused, and whether it has to attend to those who `listen` |
| `GET manifest` | Hash of each song, playlist and station that the website has |
| `GET work?task=` | What is missing: `covers`, `playlist-covers`, `countries`, `photos`, `links`, `album-links`, `discogs` |
| `POST batch?sync=&part=&kind=` | Records of the [import format](import-format.md), one per line, compressed with gzip. They wait until the commit |
| `POST commit` | `sync`, number of `parts`, IDs `removed`, and IDs of the plays that Music has now, `played`. Applies everything in one transaction |
| `GET orders` | The oldest orders that wait: `id`, `kind` (`song`, `list`, `station`, `station-new`, `folder`, `playlist` or `playlist-removal`), `uid` of what is changed, and `values` |
| `POST orders` | `items` with the `id` of each order and what there was before, `old`, or the `code` and `message` of the problem |
| `GET plays` | What the owner has played on the website and Music does not have: `id`, `kind` (`song` or `station`), `uid` and `at` |
| `GET counts` | What has more plays on the website than in Music: `kind`, `uid`, the `count` that it has to have, and `at`, its last play |
| `GET listen` | `songs` that someone waits for, and `awake` when there can be more soon |
| `POST audio?song=&type=&part=&parts=` | One part of a song, of 1 MB, or `problem` when it cannot be sent |
| `POST image` | One size of a cover of an album or a playlist, or of a photo |
| `POST now-playing` | The song or the radio station that plays, or nothing. The answer has `pause`: whether Music has to pause, because the owner [started later on the website](website.md#only-one-plays) |
| `POST report` | How a job goes, for the panel |

| Error | Reason |
|---|---|
| 401 | The token is not the one of now |
| 409 | Parts are missing, or `storage.cache` is not set |
| 422 | The data is wrong. Nothing has changed |

The panel goes before the agent: what is changed there stays.

The commit works out the whole library again. With 8,700 songs and 219,000 plays it took under 5 seconds and 110 MB of memory in tests.
