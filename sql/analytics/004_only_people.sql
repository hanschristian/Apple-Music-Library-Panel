-- Bots are no longer counted, and the addresses that do not exist only count when a person asks for
-- them. The ones kept until now did not say who had asked, so they are deleted.
DROP TABLE bot;
DROP TABLE notfound;

-- person is 0 until the script of the website shows that the visitor is one. When the day is over, the
-- rows that still have a 0 are deleted.
CREATE TABLE notfound (
    day     INTEGER NOT NULL,
    visitor INTEGER NOT NULL,
    path    INTEGER NOT NULL,
    person  INTEGER NOT NULL,
    hits    INTEGER NOT NULL,
    PRIMARY KEY (day, visitor, path)
) WITHOUT ROWID;

CREATE TABLE daily_people (
    day       INTEGER PRIMARY KEY,
    pageviews INTEGER NOT NULL,
    visitors  INTEGER NOT NULL,
    sessions  INTEGER NOT NULL
) WITHOUT ROWID;
INSERT INTO daily_people SELECT day, pageviews, visitors, sessions FROM daily;
DROP TABLE daily;
ALTER TABLE daily_people RENAME TO daily;

-- The names of the bots, and the paths that no page has. 1 is the kind of the paths, and 5 was that of the bots.
DELETE FROM dict WHERE kind = 5
    OR (kind = 1 AND id NOT IN (SELECT path FROM pageview UNION SELECT path FROM waiting));
