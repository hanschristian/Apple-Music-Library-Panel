-- What the agent of the Mac sends, and what it is asked to do.

-- sent: hash of the record as the agent sent it. NULL when it came from a package, so that the agent
-- sends it again. cover_hash: of the image inside the file and, in albums, of the one that is shown.
ALTER TABLE songs ADD COLUMN sent TEXT;
ALTER TABLE songs ADD COLUMN cover_hash TEXT;
ALTER TABLE playlists ADD COLUMN sent TEXT;
ALTER TABLE stations ADD COLUMN sent TEXT;
ALTER TABLE albums ADD COLUMN cover_hash TEXT;

-- Images made of other ones: what they were made of.
ALTER TABLE playlists ADD COLUMN mosaic TEXT;
ALTER TABLE artists ADD COLUMN mosaic TEXT;

-- When each thing was looked up, also when it was not found.
ALTER TABLE artists ADD COLUMN country_checked_at INTEGER;
ALTER TABLE artists ADD COLUMN photo_checked_at INTEGER;

CREATE TABLE agent (
    name  TEXT PRIMARY KEY,
    value TEXT NOT NULL                    -- JSON
) WITHOUT ROWID;

-- Records that have arrived and wait for the rest of their synchronisation.
CREATE TABLE agent_batches (
    sync     TEXT NOT NULL,
    part     INTEGER NOT NULL,
    kind     TEXT NOT NULL,
    body     BLOB NOT NULL,                -- JSON lines, compressed with gzip
    added_at INTEGER NOT NULL,
    PRIMARY KEY (sync, part)
) WITHOUT ROWID;

-- The last time of each kind of job, asked for in the panel or started by the agent.
CREATE TABLE agent_jobs (
    kind       TEXT PRIMARY KEY,
    state      TEXT NOT NULL CHECK (state IN ('waiting', 'running', 'done', 'failed')),
    detail     TEXT NOT NULL DEFAULT '{}', -- JSON: progress, result or problem
    updated_at INTEGER NOT NULL
) WITHOUT ROWID;
