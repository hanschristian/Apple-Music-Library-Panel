-- What Music counts of each radio station, and for how long it has played on the Mac.
ALTER TABLE stations ADD COLUMN play_count INTEGER;        -- NULL: the agent has not said it
ALTER TABLE stations ADD COLUMN last_played_at INTEGER;

-- One row for each time that a station was played. It has the ID of the station and not its row, so that the time
-- is not lost when a station leaves the library and comes back.
CREATE TABLE station_time (
    station TEXT NOT NULL,
    at      INTEGER NOT NULL,
    seconds INTEGER NOT NULL,
    PRIMARY KEY (station, at)
) WITHOUT ROWID;
