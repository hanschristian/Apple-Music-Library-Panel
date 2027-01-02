-- A song has the country of its artist only, and no longer the one of the artist of its album.
DELETE FROM song_terms WHERE EXISTS (
    SELECT 1 FROM songs s JOIN artists a ON a.id = s.artist_id JOIN terms t ON t.id = song_terms.term_id
    WHERE s.id = song_terms.song_id AND t.kind = 'country' AND a.country_id IS NOT t.id);
UPDATE terms SET (songs, plays, heard_at, length) = (
    SELECT COUNT(*), COALESCE(SUM(s.plays), 0), MAX(s.heard_at), COALESCE(SUM(s.length), 0)
    FROM song_terms l JOIN songs s ON s.id = l.song_id WHERE l.term_id = terms.id AND s.path IS NOT NULL)
    WHERE kind = 'country';
