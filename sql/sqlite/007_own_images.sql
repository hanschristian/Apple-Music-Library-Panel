-- Images that the owner chooses for an album or an artist, instead of the ones that the agent sends.
-- page: its key in urls. file: name in the folder own/ of the images, without its size and type.
CREATE TABLE own_images (
    page       TEXT PRIMARY KEY,
    file       TEXT NOT NULL,
    created_at INTEGER NOT NULL
) WITHOUT ROWID;
