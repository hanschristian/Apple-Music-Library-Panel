# Song IDs

Every song has an ID of its own, written in the tags of its audio file. The website knows the song by this ID, so its address, listening history and links stay with it when the file is renamed, moved, tagged again or added again to Music. The ID that Music gives to a song (Persistent ID) does not survive those changes, so it is stored only as a reference.

## Where it is

| Format | Field |
|---|---|
| MP3, AIFF | `TXXX` frame with the description `MUSIC_LIBRARY_ID` |
| M4A | `----:com.apple.iTunes:MUSIC_LIBRARY_ID` |

The value is a random <abbr title="Universally Unique Identifier">UUID</abbr>. It says nothing about the song or its owner.

## Writing the IDs in the whole library

The [Mac agent](agent.md) does it for all the files of Music at once. This is optional: without the IDs in the files, the agent remembers them on the Mac, and the website by the Persistent ID.

1. Make a backup of the music folder.
2. Open the menu of the agent and choose "Song IDs in the files". It says what is missing and changes nothing.
3. Choose 1 to write the IDs. Songs that are already in the website keep the ID that they have there.

It can be stopped and run again: files that already have an ID are left as they are. After each write the file is read again, and if its sound or any other tag has changed, the original is put back. The same option of the menu takes the IDs out again.

Without the panel, `python3 agent/song_ids.py check`, `write` or `remove` does the same with the folder that follows.

## Rules

- One file is one song. When Music holds the same file twice, the website shows one song with the plays of both entries.
- A copy of a file carries the ID of the original. `check` lists it as repeated and `write` gives it a new one. The shorter file name keeps the ID.
- Writing an ID changes the date of the file, and sometimes its size. Backup and synchronisation programs will copy the file again.
