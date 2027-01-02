-- Favourite stations, as in Music.
ALTER TABLE stations ADD COLUMN loved INTEGER NOT NULL DEFAULT 0;

-- The same table as before, for the stations of the panel that are added to Music.
CREATE TABLE orders_new (
    id         INTEGER PRIMARY KEY,
    batch      INTEGER NOT NULL,
    kind       TEXT NOT NULL CHECK (kind IN ('song', 'playlist', 'playlist-removal', 'list', 'folder', 'station', 'station-new')),
    uid        TEXT,
    old        TEXT NOT NULL DEFAULT '{}', -- JSON: values before the change, by field
    new        TEXT NOT NULL,              -- JSON: values to write, or name and songs of the playlist
    state      TEXT NOT NULL DEFAULT 'waiting' CHECK (state IN ('waiting', 'done', 'failed', 'cancelled')),
    problem    TEXT,                       -- JSON: code and message
    is_changed INTEGER NOT NULL DEFAULT 0, -- the Mac has changed something, also when it failed later
    undone     INTEGER NOT NULL DEFAULT 0, -- another order has put the old values back
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);
INSERT INTO orders_new SELECT * FROM orders;
DROP TABLE orders;
ALTER TABLE orders_new RENAME TO orders;
CREATE INDEX orders_state ON orders (state) WHERE state IN ('waiting', 'failed');
CREATE INDEX orders_batch ON orders (batch);
