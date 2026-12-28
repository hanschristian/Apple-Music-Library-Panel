# Language of the songs

`Song Languages.command`, in the project folder, corrects the language in the files of the songs, and nothing else of them. A double click opens its menu. It uses what the [Mac agent](agent.md) has installed and the tags that it last read. Everything is done on the Mac: nothing is sent anywhere.

1. **Look for what is wrong.** It writes nothing in the music. It counts each kind of change and opens the list, `var/languages/languages.csv`.
2. **Write the languages of the list.** It says how many files would change and asks. Then it copies the tags of every song, in the folder `backups/` of the agent, and changes the files one by one, checking that the sound and the other tags are the same. A song that is not in the copy is not changed.
3. **Undo the last time.** Each file has again the language that it had.

After 2 or 3, the agent takes the new languages to the website in its next synchronisation.

## The list

The column **New language** is what goes in the file. It can be changed or emptied before step 2: a code of ISO 639-2 such as `eng`, `spa` or `por`; `zxx` for a song without words; `mul` for several languages; `none` to leave the file without a language. An empty one leaves the file as it is. The list can be saved with Numbers or Excel, with commas or semicolons and with its columns in another order.

- **Wrong language, by the lyrics:** the lyrics are long enough, and clearly in another language.
- **Perhaps wrong, as in its album:** the song has no lyrics to compare, but the same language was wrong in other songs of its album, so somebody gave it to all of them. It proposes `none`.
- **Instrumental:** the lyrics say so or, without lyrics, the genre or the title.
- **Empty, found by the lyrics:** the file had no language.
- **Other spelling of the same:** `English`, `en` and `eng/English` become `eng`.
- **Doubtful:** short lyrics, two languages mixed, or a language that is rare here, which often means that the file has the lyrics of another song. It proposes no other language.
- **Empty and without lyrics:** there is nothing to compare.

Each song is judged by its own lyrics, never by its album.

## Code

`tools/song_languages.py` has the rules and the three steps. macOS recognises the language, with its framework NaturalLanguage. `tests/test_song_languages.py` has the tests.
