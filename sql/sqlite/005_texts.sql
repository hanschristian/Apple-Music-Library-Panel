-- Texts that the owner writes on a page of the website. An import never touches them.

-- page: key of the page in urls, such as artist:the lanterns, so that the text follows it to another
-- address, or page:<path> on the pages that every website has.
-- after: block of the page that goes before the text. Empty: it is the first one of its column.
CREATE TABLE texts (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    page       TEXT NOT NULL,
    side       TEXT NOT NULL CHECK (side IN ('left', 'right')),
    after      TEXT NOT NULL DEFAULT '',
    position   INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    deleted_at INTEGER                     -- it can still be restored on its page
);
CREATE INDEX texts_page ON texts (page);

CREATE TABLE text_versions (
    text_id    INTEGER NOT NULL REFERENCES texts (id) ON DELETE CASCADE,
    language   TEXT NOT NULL,
    title      TEXT NOT NULL DEFAULT '',
    html       TEXT NOT NULL DEFAULT '',
    updated_at INTEGER NOT NULL,
    PRIMARY KEY (text_id, language)
) WITHOUT ROWID;

CREATE INDEX urls_target ON urls (target) WHERE state = 'merged';
