-- People who can listen to the songs of the Mac. Their code is not here: MusicLibrary\Render\Listening works it out.
CREATE TABLE listeners (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    name       TEXT NOT NULL,
    key        TEXT NOT NULL,                      -- random part of the code: another one ends the old code
    created_at INTEGER NOT NULL,
    seen_at    INTEGER
);

-- Who is listening now. Each person has one place, until the song surely ends.
CREATE TABLE listening (
    who   TEXT PRIMARY KEY,                        -- owner, or the ID of a listener
    until INTEGER NOT NULL
) WITHOUT ROWID;

-- Songs that the Mac has to send.
CREATE TABLE song_requests (
    song_uid TEXT PRIMARY KEY,
    asked_at INTEGER NOT NULL,
    problem  TEXT                                  -- why the Mac could not send it
) WITHOUT ROWID;

-- The block "listen", with the player, goes after the header of the playlists whose blocks have been changed.
UPDATE settings SET value = replace(value, '{"block":"header"}', '{"block":"header"},{"block":"listen"}')
WHERE name = 'blocks.playlist' AND value NOT LIKE '%"listen"%';

UPDATE settings SET value = replace(value, '"header"', '"header","listen"')
WHERE name = 'layouts.playlist.right' AND value NOT LIKE '%"listen"%' AND value NOT LIKE '%{%';
