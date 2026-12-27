-- Albums that Music has as a compilation, and all the ones by Various Artists, have a page of their own.
ALTER TABLE songs ADD COLUMN compilation INTEGER NOT NULL DEFAULT 0;  -- the mark of Music, which is of the whole album
ALTER TABLE albums ADD COLUMN compilation INTEGER NOT NULL DEFAULT 0; -- by Various Artists, or with a song that has the mark
CREATE INDEX albums_compilations ON albums (added_at) WHERE compilation = 1 AND path IS NOT NULL;
UPDATE albums SET compilation = 1 WHERE artist_id IN (SELECT id FROM artists WHERE is_various = 1);

-- That page takes the place of the one of Various Artists, whose address becomes a redirect.
CREATE TEMP TABLE various AS
    SELECT u.path, u.key FROM urls u JOIN artists a ON a.path = u.path WHERE a.is_various = 1 AND u.state = 'current';
UPDATE urls SET path = 'albums/compilations/', wanted = 'albums/compilations/' WHERE path IN (SELECT path FROM various);
INSERT INTO urls (path, key, state) SELECT path, key, 'moved' FROM various;
UPDATE artists SET path = 'albums/compilations/' WHERE path IN (SELECT path FROM various);
DROP TABLE various;
