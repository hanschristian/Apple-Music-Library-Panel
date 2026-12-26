-- The block "listen" of a song has its player now, so it goes before the lyrics, also where the blocks have been changed.
-- Where the owner has removed one of them, nothing changes.
UPDATE settings SET value = (
    SELECT json_object(
        'left', json(coalesce(max(side) FILTER (WHERE name = 'left'), '[]')),
        'right', json(coalesce(max(side) FILTER (WHERE name = 'right'), '[]'))
    )
    FROM (
        SELECT name, json_group_array(json(item)) AS side
        FROM (
            SELECT c.key AS name, b.key AS place, 1 AS part, b.value AS item
            FROM json_each(settings.value) c, json_each(c.value) b
            WHERE json_extract(b.value, '$.block') <> 'listen'
            UNION ALL
            SELECT c.key, b.key, 0, json_object('block', 'listen')
            FROM json_each(settings.value) c, json_each(c.value) b
            WHERE json_extract(b.value, '$.block') = 'lyrics'
            ORDER BY name, place, part
        )
        GROUP BY name
    )
)
WHERE name = 'blocks.song' AND value LIKE '%"lyrics"%' AND value LIKE '%"listen"%';

-- The arrangement before 0.11.0 is a list of names for each column. A column that was not changed has the new blocks already.
UPDATE settings SET value = replace(value, '"lyrics"', '"listen","lyrics"')
WHERE name = 'layouts.song.right' AND value NOT LIKE '%"listen"%' AND value NOT LIKE '%{%'
    AND NOT EXISTS (SELECT 1 FROM settings l WHERE l.name = 'layouts.song.left' AND l.value LIKE '[%' AND l.value NOT LIKE '%"listen"%');

UPDATE settings SET value = replace(replace(replace(value, '"listen",', ''), ',"listen"', ''), '"listen"', '')
WHERE name = 'layouts.song.left' AND value NOT LIKE '%{%'
    AND NOT EXISTS (SELECT 1 FROM settings r WHERE r.name = 'layouts.song.right' AND r.value LIKE '[%' AND r.value NOT LIKE '%"listen"%');
