-- What each entry of the search was written from, so that only the ones that change are written again.
ALTER TABLE search_entries ADD COLUMN hash TEXT NOT NULL DEFAULT '';
