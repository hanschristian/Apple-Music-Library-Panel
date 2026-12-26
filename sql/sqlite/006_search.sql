-- What the search page looks for: every text of the public pages, by the page where it is.
-- Several entries can be of the same page, such as a song and the comments about it.
CREATE TABLE search_entries (
    id         INTEGER PRIMARY KEY,
    source     TEXT NOT NULL,              -- the class that writes it: see docs/search.md
    kind       TEXT NOT NULL,              -- of the page that the result opens
    item_id    INTEGER NOT NULL,
    language   TEXT NOT NULL DEFAULT '',   -- only for the visitors who read it. Empty: for all
    key        TEXT NOT NULL,              -- names of the page, ready to compare, one on each line
    details    TEXT NOT NULL,              -- JSON: [field, value] of the texts that are not a name
    text       TEXT NOT NULL,              -- long text, to show the part that has the words
    popularity INTEGER NOT NULL
);
CREATE INDEX search_entries_source ON search_entries (source);
CREATE INDEX search_entries_kind ON search_entries (kind);

-- Its row is the one of search_entries. The words come without case, accents or punctuation, and
-- with a space between the characters of the scripts that do not have them.
CREATE VIRTUAL TABLE search_texts USING fts5 (
    names, related, details, text,
    tokenize = 'unicode61 remove_diacritics 0'
);
-- Every word there is, to correct the ones that are not.
CREATE VIRTUAL TABLE search_vocabulary USING fts5vocab (search_texts, 'col');
