-- Pages are made of rows, instead of a left and a right column.

-- place: "after" the block, first in the "column-<n>" of its row, or in a "row" of its own under that one.
-- An empty block in after is the top of the page.
ALTER TABLE text_versions RENAME TO old_text_versions;
ALTER TABLE texts RENAME TO old_texts;
CREATE TABLE texts (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    page       TEXT NOT NULL,
    place      TEXT NOT NULL DEFAULT 'row',
    after      TEXT NOT NULL DEFAULT '',
    position   INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    deleted_at INTEGER                     -- it can still be restored on its page
);
INSERT INTO texts (id, page, place, after, position, created_at, deleted_at)
    SELECT id, page, CASE after WHEN '' THEN 'row' ELSE 'after' END, after, position, created_at, deleted_at FROM old_texts;
CREATE TABLE text_versions (
    text_id    INTEGER NOT NULL REFERENCES texts (id) ON DELETE CASCADE,
    language   TEXT NOT NULL,
    title      TEXT NOT NULL DEFAULT '',
    html       TEXT NOT NULL DEFAULT '',
    updated_at INTEGER NOT NULL,
    PRIMARY KEY (text_id, language)
) WITHOUT ROWID;
INSERT INTO text_versions SELECT * FROM old_text_versions;
DROP TABLE old_text_versions;
DROP TABLE old_texts;
CREATE INDEX texts_page ON texts (page);

-- Images that the owner puts behind a page or behind its heading.
-- page: its key, as in texts. file: name in the folder own/ of the images.
CREATE TABLE backgrounds (
    page       TEXT NOT NULL,
    place      TEXT NOT NULL CHECK (place IN ('page', 'header')),
    file       TEXT NOT NULL,
    author     TEXT NOT NULL DEFAULT '',
    license    TEXT NOT NULL DEFAULT '',
    source     TEXT NOT NULL DEFAULT '',   -- address where the image was
    created_at INTEGER NOT NULL,
    PRIMARY KEY (page, place)
) WITHOUT ROWID;
