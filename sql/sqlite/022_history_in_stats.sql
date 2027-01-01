-- The page history/ is now in the statistics, and recent/ has each song once. A page of the statistics that the owner has
-- arranged gets the blocks that it did not have, in rows at the end, so that none is lost.
UPDATE settings SET value = json_insert(value, '$.rows[#]', json('{"size":"full","columns":[[{"block":"artists_by_year","limit":15}]]}'))
    WHERE name = 'blocks.stats' AND json_type(value, '$.rows') = 'array' AND value NOT LIKE '%"artists_by_year"%';
UPDATE settings SET value = json_insert(value, '$.rows[#]', json('{"size":"full","columns":[[{"block":"albums_by_year","limit":15}]]}'))
    WHERE name = 'blocks.stats' AND json_type(value, '$.rows') = 'array' AND value NOT LIKE '%"albums_by_year"%';
UPDATE settings SET value = json_insert(value, '$.rows[#]', json('{"size":"full","columns":[[{"block":"genres_by_year","limit":12}]]}'))
    WHERE name = 'blocks.stats' AND json_type(value, '$.rows') = 'array' AND value NOT LIKE '%"genres_by_year"%';
UPDATE settings SET value = json_insert(value, '$.rows[#]', json('{"size":"full","columns":[[{"block":"year_list"}]]}'))
    WHERE name = 'blocks.stats' AND json_type(value, '$.rows') = 'array' AND value NOT LIKE '%"year_list"%';

-- The texts of the owner go with their blocks.
UPDATE texts SET page = 'page:stats/' WHERE page = 'page:history/';
UPDATE texts SET after = 'songs' WHERE after = 'plays' AND page = 'page:recent/';
