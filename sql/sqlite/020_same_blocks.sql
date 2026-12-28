-- The blocks of the lists have the same name on every page, and each period of the charts has its own one.
-- The texts of the owner stay next to theirs.
UPDATE texts SET after = 'albums' WHERE after = 'gallery' AND page IN ('page:albums/', 'page:albums/compilations/');
UPDATE texts SET after = 'songs' WHERE after = 'table' AND page = 'page:songs/';
UPDATE texts SET after = 'chart_all' WHERE after = 'periods' AND page = 'page:charts/';
UPDATE texts SET after = 'chart_all' WHERE after = 'charts' AND page = 'page:personal/';
