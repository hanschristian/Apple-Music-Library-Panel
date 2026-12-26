-- Pages that the owner writes, such as "About". An import never touches them.
CREATE TABLE own_pages (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    path       TEXT NOT NULL,                      -- the same in every language, such as about/
    published  INTEGER NOT NULL DEFAULT 0,         -- 0: only the owner sees it
    created_at INTEGER NOT NULL,
    deleted_at INTEGER                             -- it can still be restored in the panel
);
CREATE UNIQUE INDEX own_pages_path ON own_pages (path) WHERE deleted_at IS NULL;

CREATE TABLE own_page_versions (
    page_id    INTEGER NOT NULL REFERENCES own_pages (id) ON DELETE CASCADE,
    language   TEXT NOT NULL,
    title      TEXT NOT NULL DEFAULT '',
    html       TEXT NOT NULL DEFAULT '',
    updated_at INTEGER NOT NULL,
    PRIMARY KEY (page_id, language)
) WITHOUT ROWID;

-- Addresses that a page had before.
CREATE TABLE own_page_moves (
    path    TEXT PRIMARY KEY,
    page_id INTEGER NOT NULL REFERENCES own_pages (id) ON DELETE CASCADE
) WITHOUT ROWID;
