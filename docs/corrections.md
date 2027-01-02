# Corrections from the panel to Music

The tags of the songs are corrected once, in **Correct songs** of the [panel](panel.md) or on [their own pages](#on-the-pages-of-the-website). The website shows them at once, and the [Mac agent](agent.md) writes them in the audio file and in the Music app. The same way makes a playlist in Music with the songs of any list, and changes the [playlists, folders and radio stations](#playlists-folders-and-stations).

## In the panel

- **Find songs** by words of the title, artist, album, genre or year, or the ones without a genre, a language, a year or other fields.
- **Edit one song**, the chosen ones or all of the list, up to 2,000. With several songs, a field that is left as it is changes nothing, also when it says that there are several values.
- **Playlist in Music:** a new playlist with those songs. Later changes of the website do not change it.
- **Changes** has everything that was asked for, with the value before and after, and what the Mac could not do. Each change can be undone there, before or after the Mac does it. A field that was corrected again since then stays.

`admin/songs/?of=` and the address of a page of the website, such as `album/the-lanterns/harbour-lights/` or a combination, opens its songs.

## On the pages of the website

**Edit page**, on the page of a song, an album or an artist, has the same fields above the blocks. They are saved in all the songs of the page, and the button says how many. On an artist, they are all the songs where the artist takes part, also in compilations. An album also has the title, the artist and the numbers of each song.

- It is the same form as in the panel, so the changes are in **Changes** too, where they are undone. If something is wrong, the panel says it, with what was written.
- After a change of name, the page is the one with the new address.
- **Country** is the one of the artist, and only the website has it: neither the files nor Music have that field. It changes in all the songs of the artist, and is not in **Changes**. It is the same one as in **Names and countries**.
- An artist with more than 2,000 songs is corrected in parts, in the panel.

## Genres without hyphens

No genre keeps a hyphen: Synth-Pop becomes Synth Pop. **Names and countries** lists the genres that have one, and how many songs. **Correct them always** writes them without it in those songs, now and each time that the agent sends songs. Until it is pressed, nothing changes.

- If the library already has the genre without hyphens, that spelling stays. If there are several, the one with the most songs.
- Other signs, such as the one of R&B, stay unless the library also has the genre without them.
- The styles of Discogs and the genres of the radio stations are shown without hyphens too.
- They are orders like any other correction, in **Changes**. What is undone there is corrected again when the agent sends that song, unless this is turned off.
- The choice belongs to each copy of the website: publishing does not take it to the server.

## What is written, and where

| Fields | Audio file | Music |
|---|---|---|
| Title, artist, album artist, album, genre, grouping, work, year, track, disc, composer, BPM, comments, lyrics | Yes | Yes |
| Language, original year, lyricist, conductor, remixer, label, catalogue number, release country, copyright, ISRC, key | Yes | It has no such field |
| Loved, favourite album, rating | No | Yes |

A file can have several comments or lyrics. The one in English counts, as in Music, and the others stay.

Each field goes to the frames where the agent reads it, in the version of ID3 that the file has, so nothing else changes in it. A program that keeps the same field in several frames gets the new value in all of them.

## An order, step by step

1. The panel writes the correction in the table `orders` and in the song, and works out the library again. If a whole album or artist has another name, it is the same one with a new address: its images, texts and data stay, and the old address leads to the new one.
2. The agent sees that there are orders, within one minute, and takes them from the oldest.
3. Before the first change of all, it keeps a copy of the tags of every song, without pictures.
4. It keeps the old values, writes the file and reads it again. The new values have to be there, and the sound, the picture and every other tag have to be the same as before. If they are not, the original file is put back.
5. Music reads the file again, and is told what it did not take from it. If Music was closed, it is opened hidden and closed afterwards.
6. The website gets the values that were there before. The next synchronisation brings the tags of the file, which have the last word again.

Until step 6, the correction goes before what the agent sends, so no synchronisation brings the old tags back. What failed stays on the website too, until it is asked for again or undone. If it failed after something was written, undoing it also asks the Mac for the old values.

The plays of Last.fm are matched by name. When a song has another name, the plays that it had stay with it.

## Playlists, folders and stations

| What is changed in the panel | In Music |
|---|---|
| Name, folder and description of a playlist, also of a smart one | Yes |
| Name and place of a folder, and new folders | Yes |
| Description of a folder | No: Music has no place for it |
| Name, genres and description of a radio station | Yes, with the genres from A to Z and separated by a slash, as in the songs |
| City, country, language and website of a station | In its comments, one in each line: Music has no field for them. What the comments had is replaced |
| Whether a station is a favourite | Yes, and what is marked in Music comes to the website |
| Image and address of a station | No: Music refuses both changes. They are only on the website |

They are orders, as the corrections of songs, and they are undone in **Changes** too. A new folder is only deleted if it is empty. No playlist or folder that was made in Music is ever deleted.

Music has no command to take a playlist or a folder out of all the folders, only to take it to another one. The website changes, and **Changes** says that it has to be dragged in Music. After that, **Try again** ends the order. A station that was added in the panel can be [added to Music](#stations-for-music). **Write them all in Music**, in **Radios**, asks for all the data of every station that is in Music, for what was written before the agent 0.13.0. The image of a playlist that is chosen on the website stays on the website.

The playlists made of rules are only on the website, because Music does not let other programs make smart playlists.

### Stations for Music

Music has no command to make a station, but it opens a file `.pls` with an address. Then it plays the station and puts it in a new playlist, **Internet Songs**. The agent turns the sound off for those seconds, stops it, deletes that playlist, and writes the name, the genres, the description, the comments and the favourite. If something plays in Music, it does nothing: **Changes** says so, and **Try again** asks for it again.

The station of the panel gets the persistent ID of the one of Music, so there is only one. Its page, its image and its time stay, and its plays go to Music with the [plays of the owner](website.md#plays-of-the-owner). It cannot be undone from the website: it is deleted in Music.

### Images of the playlists

The image that a playlist or a folder has in Music is shown on the website, unless another one is chosen there. Music has no command for it: the agent reads it in the cache of `AMPArtworkAgent`, which Apple does not document. If a version of macOS changes it, the website keeps the images that it has, and new playlists get one made of their covers.

macOS does not let the login item read that cache, and does not ask. Option 6 of the menu of the agent reads it in Terminal, where macOS asks the person. It is done by hand, again when an image changes.

## Copies of the tags

They are ZIP files in `~/Library/Application Support/Apple Music Library Panel/backups/`, with one file per song and an index. The agent makes the first one by itself, and deletes none.

```
cd ~/Library/Application\ Support/Apple\ Music\ Library\ Panel/program
../venv/bin/python agent.py tags copy
../venv/bin/python agent.py tags restore FILE
```

The second one puts back all the tags of the copy, after making another copy. The pictures and the [song IDs](song-ids.md) that the files have now stay.

## Code

| File | What it has |
|---|---|
| `src/Panel/Sections/Songs.php` | The list, the forms and the changes, also of the forms on the pages |
| `templates/panel/song-fields.php`, `templates/edit/songs.php` | The fields, and their form on the pages |
| `src/Sync/Genres.php` | Which genres are duplicate, and their correction |
| `src/Storage/OrderStore.php` | Orders, how they are undone, and what goes before the agent |
| `src/Panel/Sections/Playlists.php`, `Radios.php` | The forms of the playlists, folders and stations |
| `agent/orders.py` | Does the orders and keeps the old values |
| `agent/playlist_covers.py` | Images of the playlists of Music |
| `agent/tag_writer.py` | Writes, checks, copies and restores tags |
| `agent/music.py` | What is asked to Music |
