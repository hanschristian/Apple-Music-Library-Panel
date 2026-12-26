-- What tools/analytics_update.php remembers between two readings of the access log: until when it has
-- read (read_until), when (read_at), when it looked for a new list of countries (countries_at), and
-- the random value of each day that is not over (salt.20261231), which is then deleted.
CREATE TABLE IF NOT EXISTS state (
    name  TEXT PRIMARY KEY,
    value TEXT NOT NULL
) WITHOUT ROWID;
