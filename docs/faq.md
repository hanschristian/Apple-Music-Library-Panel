# Questions

## Can I turn my Apple Music library into a website?

Yes, that is what this project does. You need a Mac with your library in the Music app and web hosting with PHP. The [installation guide](install.md) explains it step by step, without a terminal. [This is a real one](https://hanschristian.net/music/).

## Do I need an Apple Music subscription?

No. The songs have to be files on the Mac: MP3, AAC, ALAC or AIFF. Songs that are only in the cloud are left out.

## Does it work with iTunes, or on Windows?

The agent only works on macOS 10.15 Catalina or later, where the Music app replaced iTunes. Without it, the library can be loaded from a <abbr title="Comma-Separated Values">CSV</abbr> file, as the [import format](import-format.md) explains.

## Can it replace Last.fm?

For your own statistics, yes. The agent records what you play in Music on the Mac, and your history of Last.fm can be added from an export. Everything stays in a database of yours. It has no friends or groups, but the visitors of your website can [comment, vote and recommend songs](visitors.md).

## Do I need a Last.fm account?

No. It only serves to add what you played before.

## Is my music uploaded?

Not by default. The agent sends tags, lyrics, covers, play counts, playlists and the song that plays, never the names of files and folders. It only sends the sound if you turn on [Listeners](listening.md): then each song that you, or the people you choose, ask for goes to your server, and is deleted there after 6 hours without use. To find photos, countries and links, it looks up the names of artists, songs and albums in services such as MusicBrainz and Deezer.

## Does it need MySQL or Docker?

No. The data is in one SQLite file, which comes inside PHP, so ordinary web hosting is enough.

## Does it need JavaScript?

Not to visit the website, except for the player of YouTube, which plays nothing without it. In the control panel, only the passkeys need it.

## Is it free?

Yes. The code has the [MIT licence](https://github.com/hanschristian/Apple-Music-Library-Panel/blob/main/LICENSE).

## Something does not work

The [installation guide](install.md#if-something-fails) lists the usual problems. For anything else, [open an issue](https://github.com/hanschristian/Apple-Music-Library-Panel/issues).
