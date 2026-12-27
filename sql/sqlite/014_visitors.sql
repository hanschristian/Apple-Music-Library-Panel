-- What the visitors do on the website: comments and votes. An import never touches them.

-- page: its key, as in texts, so that the comments follow it to another address.
-- visitor: code of the address of who wrote it (MusicLibrary\Render\Visitors). It is forgotten after two days.
CREATE TABLE comments (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    page       TEXT NOT NULL,
    parent_id  INTEGER REFERENCES comments (id) ON DELETE CASCADE, -- the one that it answers, which answers none
    name       TEXT NOT NULL,
    text       TEXT NOT NULL,                      -- without format
    is_owner   INTEGER NOT NULL DEFAULT 0,
    state      TEXT NOT NULL CHECK (state IN ('waiting', 'published', 'spam', 'deleted')),
    reason     TEXT,                               -- why the program took it for spam
    visitor    TEXT,
    created_at INTEGER NOT NULL,
    changed_at INTEGER NOT NULL                    -- when its state changed
);
CREATE INDEX comments_page ON comments (page) WHERE state = 'published';
CREATE INDEX comments_state ON comments (state, id);
CREATE INDEX comments_parent ON comments (parent_id);

-- Songs that the visitors want the owner to listen to. A vote is done when the song is played after it.
CREATE TABLE votes (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    song_uid   TEXT NOT NULL,
    visitor    TEXT,                               -- as in comments: one vote for each song and day
    created_at INTEGER NOT NULL,
    UNIQUE (song_uid, visitor)
);

-- The new blocks also go on the pages whose blocks have been changed: the comments at the end of all of them.
UPDATE settings SET value = replace(value, '{"block":"cover"}', '{"block":"cover"},{"block":"vote"}')
WHERE name = 'blocks.song' AND value NOT LIKE '%"vote"%';

UPDATE settings SET value = json_insert(value, '$.rows[#]', json('{"size":"full","columns":[[{"block":"votes","limit":5}]]}'))
WHERE name = 'blocks.home' AND json_type(value, '$.rows') = 'array';

UPDATE settings SET value = json_insert(value, '$.rows[#]', json('{"size":"full","columns":[[{"block":"comments"}]]}'))
WHERE name LIKE 'blocks.%' AND json_type(value, '$.rows') = 'array';
UPDATE settings SET value = json_insert(value, '$.right[#]', json('{"block":"comments"}'))
WHERE name LIKE 'blocks.%' AND json_type(value, '$.rows') IS NULL AND json_type(value, '$.right') = 'array';
