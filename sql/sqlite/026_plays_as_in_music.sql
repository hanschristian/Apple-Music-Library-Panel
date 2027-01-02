-- The plays that Music said the last time, and the most that it has said. When the website counts more than the first
-- ones, the Mac agent takes them there.
ALTER TABLE songs ADD COLUMN music_count INTEGER;
ALTER TABLE songs ADD COLUMN music_most INTEGER;
ALTER TABLE stations ADD COLUMN music_count INTEGER;
ALTER TABLE stations ADD COLUMN music_most INTEGER;
UPDATE songs SET music_count = play_count
    - (SELECT COUNT(*) FROM plays_for_music p WHERE p.kind = 'song' AND p.uid = songs.uid);
UPDATE stations SET music_count = play_count
    - (SELECT COUNT(*) FROM plays_for_music p WHERE p.kind = 'station' AND p.uid = stations.uid)
    WHERE imported IS NOT NULL;
UPDATE songs SET music_most = music_count;
UPDATE stations SET music_most = music_count;
-- The agent asks every minute how many there are.
CREATE INDEX songs_behind ON songs (uid) WHERE plays > music_count;
