-- Library schema. Works with SQLite 3.26 or later.
-- Dates are Unix seconds, UTC. Paths are relative to the site's base path and end with a slash.
-- An artist, album, song, playlist or station with a NULL path is not in the library now.

CREATE TABLE settings (
    name  TEXT PRIMARY KEY,
    value TEXT NOT NULL                    -- JSON
) WITHOUT ROWID;

-- Spellings to unify: every variant becomes the canonical name.
CREATE TABLE aliases (
    kind        TEXT NOT NULL CHECK (kind IN ('artist', 'album', 'genre', 'grouping', 'language')),
    variant_key TEXT NOT NULL,
    variant     TEXT NOT NULL,
    canonical   TEXT NOT NULL,
    PRIMARY KEY (kind, variant_key)
) WITHOUT ROWID;

-- Values shared by many songs. A country belongs to artists, and to songs through them.
CREATE TABLE terms (
    id   INTEGER PRIMARY KEY,
    kind TEXT NOT NULL CHECK (kind IN ('genre', 'grouping', 'language', 'country')),
    key  TEXT NOT NULL,
    name TEXT NOT NULL,
    sort TEXT NOT NULL,
    path TEXT NOT NULL,
    UNIQUE (kind, key)
);

CREATE TABLE artists (
    id             INTEGER PRIMARY KEY,
    key            TEXT NOT NULL UNIQUE,   -- canonical name: no case, accents or punctuation
    name           TEXT NOT NULL,
    sort           TEXT NOT NULL,
    is_various     INTEGER NOT NULL DEFAULT 0,
    path           TEXT,
    country_id     INTEGER REFERENCES terms (id) ON DELETE SET NULL,
    -- Secondary data, never above the tags of the files
    country        TEXT,
    country_source TEXT CHECK (country_source IN ('manual', 'musicbrainz')),
    musicbrainz_id TEXT,
    discogs        TEXT,                   -- JSON
    photo          TEXT                    -- JSON: files, source, author and licence
);
CREATE INDEX artists_sort ON artists (sort) WHERE path IS NOT NULL;

-- Joint credits ("A & B") that are linked to each artist.
CREATE TABLE artist_members (
    joint_id  INTEGER NOT NULL REFERENCES artists (id) ON DELETE CASCADE,
    member_id INTEGER NOT NULL REFERENCES artists (id) ON DELETE CASCADE,
    position  INTEGER NOT NULL,
    PRIMARY KEY (joint_id, member_id)
) WITHOUT ROWID;
CREATE INDEX artist_members_member ON artist_members (member_id);

CREATE TABLE albums (
    id              INTEGER PRIMARY KEY,
    key             TEXT NOT NULL UNIQUE,  -- album artist and title, separated by U+001F
    artist_id       INTEGER REFERENCES artists (id),
    title           TEXT NOT NULL,
    sort            TEXT NOT NULL,
    path            TEXT,
    year            INTEGER,
    original_year   INTEGER,
    label           TEXT,
    catalog_number  TEXT,
    release_country TEXT,
    copyright       TEXT,
    added_at        INTEGER,
    loved           INTEGER NOT NULL DEFAULT 0,
    cover_song_id   INTEGER REFERENCES songs (id) ON DELETE SET NULL,
    discogs_status  TEXT,
    discogs         TEXT                   -- JSON
);
CREATE INDEX albums_artist ON albums (artist_id);
CREATE INDEX albums_added ON albums (added_at) WHERE path IS NOT NULL;

CREATE TABLE songs (
    id               INTEGER PRIMARY KEY,
    uid              TEXT NOT NULL UNIQUE, -- own ID, written in the tags of the file
    persistent_id    TEXT UNIQUE,          -- ID in the Music library of one Mac: it can change
    -- Tags as they are in the file
    title            TEXT NOT NULL,
    artist_tag       TEXT NOT NULL,
    album_artist_tag TEXT NOT NULL,
    album_tag        TEXT NOT NULL,
    genre_tag        TEXT,
    grouping_tag     TEXT,
    language_tag     TEXT,
    year             INTEGER,
    original_year    INTEGER,
    track            INTEGER,
    track_total      INTEGER,
    disc             INTEGER,
    disc_total       INTEGER,
    composer         TEXT,
    lyricist         TEXT,
    conductor        TEXT,
    remixer          TEXT,
    work             TEXT,
    label            TEXT,
    catalog_number   TEXT,
    release_country  TEXT,
    copyright        TEXT,
    isrc             TEXT,
    bpm              INTEGER,
    musical_key      TEXT,
    media            TEXT,
    comments         TEXT,
    lyrics           TEXT,
    discogs_master   TEXT,
    discogs_release  TEXT,
    -- File
    length           REAL,                 -- seconds
    bitrate          INTEGER,              -- kbps
    sample_rate      INTEGER,
    codec            TEXT,
    size             INTEGER,
    has_cover        INTEGER NOT NULL DEFAULT 0,
    -- Use in Music
    play_count       INTEGER NOT NULL DEFAULT 0,
    skip_count       INTEGER NOT NULL DEFAULT 0,
    last_played_at   INTEGER,
    added_at         INTEGER,
    rating           INTEGER,
    loved            INTEGER NOT NULL DEFAULT 0,
    album_loved      INTEGER NOT NULL DEFAULT 0,
    -- Worked out from the tags
    artist_id        INTEGER REFERENCES artists (id),
    album_id         INTEGER REFERENCES albums (id),
    title_key        TEXT,                 -- groups the versions of a song by the same artist
    sort             TEXT,
    path             TEXT,
    removed_at       INTEGER
);
CREATE INDEX songs_artist ON songs (artist_id);
CREATE INDEX songs_album ON songs (album_id);
CREATE INDEX songs_title_key ON songs (title_key);
CREATE INDEX songs_sort ON songs (sort) WHERE path IS NOT NULL;
CREATE INDEX songs_year ON songs (year) WHERE path IS NOT NULL;
CREATE INDEX songs_plays ON songs (play_count) WHERE path IS NOT NULL;

CREATE TABLE song_terms (
    song_id  INTEGER NOT NULL REFERENCES songs (id) ON DELETE CASCADE,
    term_id  INTEGER NOT NULL REFERENCES terms (id) ON DELETE CASCADE,
    position INTEGER NOT NULL,
    PRIMARY KEY (song_id, term_id)
) WITHOUT ROWID;
CREATE INDEX song_terms_term ON song_terms (term_id);

-- Pages of songs and albums on other services.
CREATE TABLE song_links (
    song_id    INTEGER NOT NULL REFERENCES songs (id) ON DELETE CASCADE,
    service    TEXT NOT NULL,
    url        TEXT,                       -- NULL: searched and not found
    score      REAL,                       -- 0 to 1; NULL when set by hand
    checked_at INTEGER,
    PRIMARY KEY (song_id, service)
) WITHOUT ROWID;

CREATE TABLE album_links (
    album_id   INTEGER NOT NULL REFERENCES albums (id) ON DELETE CASCADE,
    service    TEXT NOT NULL,
    url        TEXT,
    score      REAL,
    checked_at INTEGER,
    PRIMARY KEY (album_id, service)
) WITHOUT ROWID;

CREATE TABLE stations (
    id          INTEGER PRIMARY KEY,
    uid         TEXT NOT NULL UNIQUE,      -- persistent ID in Music, or web-… when added in the panel
    name        TEXT NOT NULL,
    stream      TEXT NOT NULL,
    website     TEXT,
    genre       TEXT,                      -- one or more, separated by slashes
    city        TEXT,
    country     TEXT,
    language    TEXT,
    description TEXT,
    image       TEXT,
    enabled     INTEGER NOT NULL DEFAULT 1,
    position    INTEGER NOT NULL,
    path        TEXT
);

CREATE TABLE playlists (
    id          INTEGER PRIMARY KEY,
    uid         TEXT NOT NULL UNIQUE,      -- persistent ID in Music, or web:… when added in the panel
    parent_uid  TEXT,
    kind        TEXT NOT NULL CHECK (kind IN ('folder', 'manual', 'smart', 'web')),
    name        TEXT NOT NULL,
    sort        TEXT NOT NULL,
    description TEXT,
    rules       TEXT,                      -- JSON, only for kind web
    path        TEXT
);
CREATE INDEX playlists_parent ON playlists (parent_uid);

CREATE TABLE playlist_items (
    playlist_id INTEGER NOT NULL REFERENCES playlists (id) ON DELETE CASCADE,
    position    INTEGER NOT NULL,
    song_id     INTEGER REFERENCES songs (id) ON DELETE CASCADE,
    station_id  INTEGER REFERENCES stations (id) ON DELETE CASCADE,
    PRIMARY KEY (playlist_id, position),
    CHECK ((song_id IS NULL) <> (station_id IS NULL))
) WITHOUT ROWID;
CREATE INDEX playlist_items_song ON playlist_items (song_id) WHERE song_id IS NOT NULL;
CREATE INDEX playlist_items_station ON playlist_items (station_id) WHERE station_id IS NOT NULL;

-- Listening history. Each different text of artist, title and album is matched once to a song.
CREATE TABLE heard (
    id       INTEGER PRIMARY KEY,
    artist   TEXT NOT NULL,
    title    TEXT NOT NULL,
    album    TEXT NOT NULL,
    song_uid TEXT NOT NULL DEFAULT '',     -- the song, when the source knows it for certain
    song_id  INTEGER REFERENCES songs (id) ON DELETE SET NULL,
    UNIQUE (artist, title, album, song_uid)
);
CREATE INDEX heard_song ON heard (song_id);

CREATE TABLE plays (
    id        INTEGER PRIMARY KEY,
    played_at INTEGER NOT NULL,
    heard_id  INTEGER NOT NULL REFERENCES heard (id),
    source    TEXT NOT NULL CHECK (source IN ('lastfm', 'music')),
    duplicate INTEGER NOT NULL DEFAULT 0,  -- the same play is also in the Last.fm history
    UNIQUE (played_at, heard_id, source)
);
CREATE INDEX plays_heard ON plays (heard_id);

CREATE TABLE lastfm_loved (
    id       INTEGER PRIMARY KEY,
    key      TEXT NOT NULL UNIQUE,         -- artist and title, separated by U+001F
    artist   TEXT NOT NULL,
    title    TEXT NOT NULL,
    loved_at INTEGER,
    song_id  INTEGER REFERENCES songs (id) ON DELETE SET NULL
);
CREATE INDEX lastfm_loved_song ON lastfm_loved (song_id);

-- Every address the site has ever had, so none of them ends in a 404.
-- current: the page exists. archived: it left the library. moved: old address of the same key.
-- merged: its key is now part of the key in target.
CREATE TABLE urls (
    path   TEXT PRIMARY KEY,
    key    TEXT NOT NULL,                  -- kind and identifier, such as song:<uid>
    state  TEXT NOT NULL CHECK (state IN ('current', 'archived', 'moved', 'merged')),
    target TEXT,
    wanted TEXT,                           -- address without the suffix of a collision
    title  TEXT,
    artist TEXT,
    parent TEXT
) WITHOUT ROWID;
CREATE UNIQUE INDEX urls_key ON urls (key) WHERE state <> 'moved';
