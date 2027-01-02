-- What the owner has played on the website and Music does not count yet. The Mac agent takes it there.
CREATE TABLE plays_for_music (
    id   INTEGER PRIMARY KEY AUTOINCREMENT,        -- never used again: the agent remembers the ones that it is adding
    kind TEXT NOT NULL CHECK (kind IN ('song', 'station')),
    uid  TEXT NOT NULL,
    at   INTEGER NOT NULL
);
CREATE INDEX plays_for_music_uid ON plays_for_music (kind, uid);
