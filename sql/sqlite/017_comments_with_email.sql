-- The email is only for the owner, and never on the website. Both are null in the comments before 0.23.0 and in those of the owner.
ALTER TABLE comments ADD COLUMN email TEXT;
ALTER TABLE comments ADD COLUMN url TEXT;             -- website of who wrote it, http or https

-- Comments are now only on the pages of CommentStore::PAGES. Their block leaves the other ones, with its row when it was alone there.
UPDATE settings SET value = json_set(value, '$.rows', json((
    SELECT json_group_array(json(changed)) FROM (
        SELECT r.value AS original, json_set(r.value, '$.columns', json((
            SELECT json_group_array(json(blocks)) FROM (
                SELECT (SELECT json_group_array(json(b.value)) FROM json_each(c.value) b
                    WHERE json_extract(b.value, '$.block') <> 'comments') AS blocks
                FROM json_each(r.value, '$.columns') c ORDER BY c.key)))) AS changed
        FROM json_each(settings.value, '$.rows') r ORDER BY r.key)
    WHERE original NOT LIKE '%"block":"comments"%' OR changed LIKE '%"block":%')))
WHERE name LIKE 'blocks.%' AND value LIKE '%"block":"comments"%' AND json_type(value, '$.rows') = 'array'
    AND name NOT IN ('blocks.artist', 'blocks.album', 'blocks.song', 'blocks.genre', 'blocks.playlist', 'blocks.own');
UPDATE settings SET value = json_set(value, '$.right', json((
    SELECT json_group_array(json(item)) FROM (
        SELECT CASE b.type WHEN 'object' THEN b.value ELSE json_quote(b.value) END AS item
        FROM json_each(settings.value, '$.right') b ORDER BY b.key)
    WHERE item <> '"comments"' AND item NOT LIKE '%"block":"comments"%')))
WHERE name LIKE 'blocks.%' AND value LIKE '%"comments"%' AND json_type(value, '$.rows') IS NULL AND json_type(value, '$.right') = 'array'
    AND name NOT IN ('blocks.artist', 'blocks.album', 'blocks.song', 'blocks.genre', 'blocks.playlist', 'blocks.own');

-- And the search does not find the ones that were there. The general pages have IDs below zero.
DELETE FROM search_texts WHERE rowid IN (SELECT id FROM search_entries WHERE source = 'comments'
    AND (kind NOT IN ('artist', 'album', 'song', 'genre', 'grouping', 'playlist', 'page') OR kind = 'page' AND item_id < 0));
DELETE FROM search_entries WHERE source = 'comments'
    AND (kind NOT IN ('artist', 'album', 'song', 'genre', 'grouping', 'playlist', 'page') OR kind = 'page' AND item_id < 0);
