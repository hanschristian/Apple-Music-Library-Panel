-- What the control panel changes, kept apart from what the import brings, so that an import never
-- undoes a change made by hand.

-- 1: written in the panel. The value null means the default one.
ALTER TABLE settings ADD COLUMN edited INTEGER NOT NULL DEFAULT 0;

-- Country written in the panel. It goes before the one of the import.
ALTER TABLE artists ADD COLUMN own_country TEXT;

-- discogs_status and discogs are what the website shows: the choice made in the panel or, without
-- one, what the import found.
ALTER TABLE albums ADD COLUMN found_status TEXT;
ALTER TABLE albums ADD COLUMN found TEXT;              -- JSON
ALTER TABLE albums ADD COLUMN chosen INTEGER NOT NULL DEFAULT 0;
UPDATE albums SET found_status = discogs_status, found = discogs;

-- Records of the Discogs dump that can be of an album of the library.
CREATE TABLE discogs_masters (
    id     INTEGER PRIMARY KEY,
    title  TEXT NOT NULL,
    artist TEXT NOT NULL,
    year   INTEGER,
    genres TEXT NOT NULL,                  -- JSON
    styles TEXT NOT NULL                   -- JSON
);

-- imported: values that came from Music. own: values written in the panel, which go first.
ALTER TABLE stations ADD COLUMN imported TEXT;         -- JSON. NULL: added in the panel
ALTER TABLE stations ADD COLUMN own TEXT;              -- JSON
ALTER TABLE stations ADD COLUMN own_image TEXT;        -- file, in the folder of the images
UPDATE stations SET imported = json_object(
    'name', name, 'stream', stream, 'website', website, 'genre', genre, 'city', city, 'country', country,
    'language', language, 'description', description, 'image', image, 'enabled', enabled
);

ALTER TABLE playlists ADD COLUMN own_description TEXT;
ALTER TABLE playlists ADD COLUMN own_image TEXT;
ALTER TABLE playlists ADD COLUMN edited INTEGER NOT NULL DEFAULT 0;  -- of kind web, written in the panel

-- Access to the panel
CREATE TABLE users (
    id         INTEGER PRIMARY KEY,
    email      TEXT NOT NULL UNIQUE,
    password   TEXT NOT NULL,              -- hash
    totp       TEXT,                       -- secret of the second step, encrypted
    totp_step  INTEGER NOT NULL DEFAULT 0, -- last one used: a code works once
    recovery   TEXT NOT NULL DEFAULT '[]', -- JSON: hashes of the codes that are left
    created_at INTEGER NOT NULL
);

CREATE TABLE passkeys (
    id         TEXT PRIMARY KEY,           -- credential ID, in base64url
    user_id    INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    name       TEXT NOT NULL,
    public_key TEXT NOT NULL,              -- PEM
    counter    INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    used_at    INTEGER
) WITHOUT ROWID;

CREATE TABLE sessions (
    id         TEXT PRIMARY KEY,           -- hash of the token in the cookie
    user_id    INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    complete   INTEGER NOT NULL,           -- 0: the second step is missing
    data       TEXT NOT NULL DEFAULT '{}', -- JSON: message to show and steps that are half done
    agent      TEXT NOT NULL,
    created_at INTEGER NOT NULL,
    seen_at    INTEGER NOT NULL
) WITHOUT ROWID;

-- Failed attempts to enter, and used challenges. Rows are deleted after a day.
CREATE TABLE attempts (
    name TEXT NOT NULL,
    at   INTEGER NOT NULL
);
CREATE INDEX attempts_name ON attempts (name, at);
