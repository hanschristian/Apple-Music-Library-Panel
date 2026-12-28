-- The address that Various Artists had before the page of the compilations is a redirect of the owner,
-- who can change it in the panel.
INSERT OR IGNORE INTO settings (name, value, edited)
    SELECT 'site.redirects', json_group_object(path, 'albums/compilations/'), 1 FROM urls
    WHERE state = 'moved' AND key IN (SELECT key FROM urls WHERE path = 'albums/compilations/' AND state = 'current')
    HAVING count(*) > 0;
DELETE FROM urls
    WHERE state = 'moved' AND key IN (SELECT key FROM urls WHERE path = 'albums/compilations/' AND state = 'current');
