-- What the pages of the website show, worked out by the import so that reading is fast.
-- Needs SQLite 3.34 or later.

-- plays: the play count of Music or the Last.fm scrobbles, whichever is larger, because the
-- same play can be in both. heard_at: last play in either of them.
ALTER TABLE songs ADD COLUMN scrobbles INTEGER NOT NULL DEFAULT 0;
ALTER TABLE songs ADD COLUMN plays INTEGER NOT NULL DEFAULT 0;
ALTER TABLE songs ADD COLUMN heard_at INTEGER;
DROP INDEX songs_plays;
CREATE INDEX songs_plays ON songs (plays) WHERE path IS NOT NULL;
CREATE INDEX songs_heard ON songs (heard_at) WHERE path IS NOT NULL;

ALTER TABLE albums ADD COLUMN songs INTEGER NOT NULL DEFAULT 0;
ALTER TABLE albums ADD COLUMN length REAL NOT NULL DEFAULT 0;
ALTER TABLE albums ADD COLUMN plays INTEGER NOT NULL DEFAULT 0;
ALTER TABLE albums ADD COLUMN heard_at INTEGER;

ALTER TABLE artists ADD COLUMN songs INTEGER NOT NULL DEFAULT 0;
ALTER TABLE artists ADD COLUMN albums INTEGER NOT NULL DEFAULT 0;
ALTER TABLE artists ADD COLUMN plays INTEGER NOT NULL DEFAULT 0;
ALTER TABLE artists ADD COLUMN heard_at INTEGER;

ALTER TABLE terms ADD COLUMN songs INTEGER NOT NULL DEFAULT 0;
ALTER TABLE terms ADD COLUMN length REAL NOT NULL DEFAULT 0;
ALTER TABLE terms ADD COLUMN plays INTEGER NOT NULL DEFAULT 0;
ALTER TABLE terms ADD COLUMN heard_at INTEGER;

-- Songs on the page of each artist: those of its albums (own = 1) and the others it is credited on,
-- alone or in a joint credit.
CREATE TABLE artist_songs (
    artist_id INTEGER NOT NULL REFERENCES artists (id) ON DELETE CASCADE,
    song_id   INTEGER NOT NULL REFERENCES songs (id) ON DELETE CASCADE,
    own       INTEGER NOT NULL,
    PRIMARY KEY (artist_id, song_id)
) WITHOUT ROWID;
CREATE INDEX artist_songs_song ON artist_songs (song_id);

CREATE INDEX plays_time ON plays (played_at) WHERE duplicate = 0;

-- text: names without case, accents or punctuation, so that any part of a word is found.
CREATE VIRTUAL TABLE search USING fts5 (
    text, kind UNINDEXED, item_id UNINDEXED, popularity UNINDEXED,
    tokenize = 'trigram'
);
