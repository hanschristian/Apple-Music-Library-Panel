# Listening to the songs of the Mac

The owner, and the people that the owner chooses, can play the songs on the website while the Mac is on. Everybody else sees no change: a song that is on YouTube Music has [its player](website.md#player-of-a-song).

## For the owner

1. Turn it on in **Listeners**, in the control panel. It needs the [agent](agent.md) 0.7.0 or later.
2. Create a person there and send them their link. It opens a page with a button that gives access to that browser.
3. **New link** or **Delete** ends the access of that person at once.

With the session of the panel open, the owner needs no link and always has a place, and what is played [counts as a play](website.md#plays-of-the-owner). Each of the others has one place, from the start of a song until it would end, so the same person on two devices counts once. When all are taken, the player says so.

The song, album and playlist pages have the player in the block **Listen**. In a long playlist it plays the songs of the page of the list that is open. The first song can take some seconds, as the agent asks every 15 while nobody is there, and every 2 for 15 minutes after a visit of someone who can listen. The next song is asked for before the current one ends.

What plays goes to the corner of the window when another page is opened, and [goes on there](website.md#player-of-a-song).

The image of a song or an album in a list [plays it too](website.md#player-of-a-song).

Without JavaScript the player works too, and the next song is a link.

## How a song arrives

The Mac is behind the router of a home and accepts no connections. The browser asks the website for a song, and the website waits up to 45 seconds for the agent to send it, in parts of 1 MB. It then stays on the server until 6 hours pass without use, up to 1 GB in total, in the folder `audio/` of `storage.cache`, which has no address of its own. MP3 and AAC files are sent as they are. The others are converted to AAC by macOS, only in the copy.

Each person who waits for a song uses one process of PHP of the server. The limit of people also protects it.

There is no button to download, but whoever can listen to a song can also keep it with other programs. No website can avoid that.

## Code

- `src/Render/Listening.php` decides who can listen, gives the places and serves the songs, also in ranges. The code of a link is worked out from `session_secret` and a random key of the database, like the token of the agent.
- `src/Storage/ListenStore.php` has the tables `listeners`, `listening` and `song_requests`.
- `src/Sync/AudioFiles.php` keeps the files, and `agent/listen.py` sends them.
- `templates/partials/queue.php` is the player. Pages with it are never in the page cache.

To try it with a copy of the website on the same Mac, `agent.py listen` only sends songs, and changes nothing. The variable `MUSIC_PANEL_AGENT_FOLDER` gives it another folder, with its own `config.json` and a copy of `state/ids.json`.
