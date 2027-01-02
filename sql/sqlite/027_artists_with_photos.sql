-- The list of artists/ is the same block as on the page of a country. The texts of the owner stay next to it.
UPDATE texts SET after = 'artists' WHERE after = 'table' AND page = 'page:artists/';
