-- Visits to the website, in a database of its own (storage.analytics). No IP address and no name is
-- kept: a visitor is a hash that changes every day. Days are numbers such as 20261231.

-- Texts that repeat: paths, referrers, devices, browsers, systems and bots.
CREATE TABLE IF NOT EXISTS dict (
    id    INTEGER PRIMARY KEY,
    kind  INTEGER NOT NULL,
    value TEXT NOT NULL,
    UNIQUE (kind, value)
);

CREATE TABLE IF NOT EXISTS pageview (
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
CREATE INDEX IF NOT EXISTS pv_day ON pageview (day);
CREATE INDEX IF NOT EXISTS pv_visitor ON pageview (visitor, ts);

CREATE TABLE IF NOT EXISTS search (
    ts      INTEGER NOT NULL,
    day     INTEGER NOT NULL,
    query   TEXT NOT NULL,
    results INTEGER NOT NULL,
    lang    TEXT
);
CREATE INDEX IF NOT EXISTS s_day ON search (day);

CREATE TABLE IF NOT EXISTS visitor_lang (
    day     INTEGER NOT NULL,
    visitor INTEGER NOT NULL,
    lang    TEXT NOT NULL,
    PRIMARY KEY (day, visitor)
) WITHOUT ROWID;

CREATE TABLE IF NOT EXISTS notfound (
    day  INTEGER NOT NULL,
    path INTEGER NOT NULL,
    hits INTEGER NOT NULL,
    PRIMARY KEY (day, path)
) WITHOUT ROWID;

CREATE TABLE IF NOT EXISTS bot (
    day  INTEGER NOT NULL,
    name INTEGER NOT NULL,
    hits INTEGER NOT NULL,
    PRIMARY KEY (day, name)
) WITHOUT ROWID;

CREATE TABLE IF NOT EXISTS daily (
    day       INTEGER PRIMARY KEY,
    pageviews INTEGER NOT NULL,
    visitors  INTEGER NOT NULL,
    sessions  INTEGER NOT NULL,
    bot_hits  INTEGER NOT NULL,
    notfound  INTEGER NOT NULL
) WITHOUT ROWID;
