-- More that the visitors do on the website: recommendations, reactions and comparisons. An import never touches them.
-- visitor: as in comments, code of the address, which is forgotten after two days.

CREATE TABLE recommendations (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    key        TEXT NOT NULL,                      -- artist and title, separated by U+001F, to find the same song
    title      TEXT NOT NULL,
    artist     TEXT NOT NULL,
    text       TEXT NOT NULL,                      -- why, without format. It can be empty
    state      TEXT NOT NULL CHECK (state IN ('waiting', 'published', 'spam', 'deleted')),
    reason     TEXT,                               -- why the program took it for spam
    visitor    TEXT,
    created_at INTEGER NOT NULL,
    changed_at INTEGER NOT NULL                    -- when its state changed
);
CREATE INDEX recommendations_state ON recommendations (state, id);
CREATE INDEX recommendations_key ON recommendations (key);

CREATE TABLE reactions (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    page       TEXT NOT NULL,                      -- key of the song or the album
    kind       TEXT NOT NULL,                      -- one of ReactionStore::KINDS
    visitor    TEXT,
    created_at INTEGER NOT NULL,
    UNIQUE (page, kind, visitor)
);

-- Answers of Last.fm, for a short time, so that it is not asked twice.
CREATE TABLE comparisons (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    visitor    TEXT NOT NULL,
    account    TEXT NOT NULL,                      -- code of the name of the account, another one every day
    artists    TEXT,                               -- JSON: plays by name. Null when there was no answer
    created_at INTEGER NOT NULL
);
CREATE INDEX comparisons_account ON comparisons (account);

-- The reactions also go on the pages whose blocks have been changed.
UPDATE settings SET value = replace(value, '{"block":"cover"}', '{"block":"cover"},{"block":"react"}')
WHERE name IN ('blocks.song', 'blocks.album') AND value NOT LIKE '%"react"%';
UPDATE settings SET value = replace(value, '{"block":"cover","enabled":true}', '{"block":"cover","enabled":true},{"block":"react"}')
WHERE name IN ('layouts.song.left', 'layouts.album.left') AND value NOT LIKE '%"react"%';

-- 014 did not put the votes on a home page whose blocks were saved without rows.
UPDATE settings SET value = replace(value, '{"block":"comments"}', '{"block":"votes","limit":5},{"block":"comments"}')
WHERE name = 'blocks.home' AND json_type(value, '$.rows') IS NULL AND value NOT LIKE '%"votes"%';
