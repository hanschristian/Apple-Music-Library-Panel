-- Only the visits of people count. The script of the website shows that a visitor is one, so until then
-- the pages wait apart. When the day is over, the ones that still wait are of bots, and are deleted.
CREATE TABLE IF NOT EXISTS waiting (
    ts       INTEGER NOT NULL,
    day      INTEGER NOT NULL,
    visitor  INTEGER NOT NULL,
    session  INTEGER NOT NULL,
    path     INTEGER NOT NULL,
    referrer INTEGER,
    country  TEXT,
    device   INTEGER,
    browser  INTEGER,
    os       INTEGER
);
CREATE INDEX IF NOT EXISTS w_visitor ON waiting (visitor, ts);

-- Visitors of the days that are not over. kind: 1 is a person, and 2 the owner of the website.
CREATE TABLE IF NOT EXISTS known (
    visitor INTEGER PRIMARY KEY,
    day     INTEGER NOT NULL,
    kind    INTEGER NOT NULL
);
