-- What is written in the panel for the Mac: corrections of songs and playlists for Music.

-- One row for each song that is corrected, or for each playlist. The ones made at the same time share
-- the batch, which is the ID of the first one.
CREATE TABLE orders (
    id         INTEGER PRIMARY KEY,
    batch      INTEGER NOT NULL,
    kind       TEXT NOT NULL CHECK (kind IN ('song', 'playlist', 'playlist-removal')),
    song_uid   TEXT,
    old        TEXT NOT NULL DEFAULT '{}', -- JSON: values before the change, by field
    new        TEXT NOT NULL,              -- JSON: values to write, or name and songs of the playlist
    state      TEXT NOT NULL DEFAULT 'waiting' CHECK (state IN ('waiting', 'done', 'failed', 'cancelled')),
    problem    TEXT,                       -- JSON: code and message
    is_changed INTEGER NOT NULL DEFAULT 0, -- the Mac has changed something, also when it failed later
    undone     INTEGER NOT NULL DEFAULT 0, -- another order has put the old values back
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);
CREATE INDEX orders_state ON orders (state) WHERE state IN ('waiting', 'failed');
CREATE INDEX orders_batch ON orders (batch);

-- The song that a play belonged to before its name was corrected, so that the history stays with it.
ALTER TABLE heard ADD COLUMN pinned TEXT;
ALTER TABLE lastfm_loved ADD COLUMN pinned TEXT;
