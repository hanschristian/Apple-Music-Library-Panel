<?php
/** Tests of the backups and of the health check. run.php loads this file, after website.php. */
declare(strict_types=1);

use MusicLibrary\Config;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\Db;
use MusicLibrary\Sync\Backup;

// Backups
$place = "$folder/backup-test";
mkdir("$place/images/own", recursive: true);
mkdir("$place/images/album", recursive: true);
file_put_contents("$place/images/own/icon.svg", 'icon');
file_put_contents("$place/images/album/cover.jpg", 'cover');
$copied = new Db("$place/library.db");
$copied->migrate("$root/sql/sqlite");
$copied->run("INSERT INTO settings (name, value) VALUES ('site.title', '\"Mine\"')");
file_put_contents("$place/config.ini", "[storage]\ndatabase = \"$place/library.db\"\nimages = \"$place/images\"\n"
    . "[backup]\nfolder = \"$place/backups\"\ncertificate = \"$place/key/backup-certificate.pem\"\nkeep = \"2\"\n");
$saved = [];
foreach (['MUSIC_STORAGE_DATABASE', 'MUSIC_STORAGE_IMAGES', 'MUSIC_STORAGE_ANALYTICS'] as $name) {
    $saved[$name] = getenv($name);
    putenv($name);
}
$private = new Config("$place/app");
$refused = static function (callable $work): bool {
    try {
        $work();
        return false;
    } catch (RuntimeException) {
        return true;
    }
};
same('a backup needs a certificate', true, $refused(static fn () => Backup::make($private, 1000)));
Backup::newKey("$place/key");
same('the key is private', '0600', substr(sprintf('%o', fileperms("$place/key/backup-key.pem")), -4));
same('a key is never replaced', true, $refused(static fn () => Backup::newKey("$place/key")));
foreach ([1000, 2000, 3000] as $time) {
    $backup = Backup::make($private, $time);
}
same('only the last backups are kept', 2, count(scandir("$place/backups")) - 2);
same('the backup is encrypted', false, str_contains((string) file_get_contents($backup), 'library.db'));
$open = static fn (string $key, string $to): array
    => Backup::restore($backup, "$key/backup-key.pem", "$key/backup-certificate.pem", $to);
same('files of the backup', ['config.ini', 'images/own/icon.svg', 'library.db'], $open("$place/key", "$place/restored"));
same('the database comes back', '"Mine"', (new Db("$place/restored/library.db"))->value(
    "SELECT value FROM settings WHERE name = 'site.title'"
));
same('nothing is written over', true, $refused(static fn () => $open("$place/key", "$place/restored")));
Backup::newKey("$place/other");
same('another key does not open it', true, $refused(static fn () => @$open("$place/other", "$place/no")));
foreach ($saved as $name => $value) {
    putenv($value === false ? $name : "$name=$value");
}

// Health
$answer = static fn (): array => [visit('health')->status, json_decode(visit('health')->body, true)['checks']];
putenv('MUSIC_SECURITY_SESSION_SECRET=' . str_repeat('s', 32));
is_dir("$folder/cache") || mkdir("$folder/cache");
same('everything works', [200, false], [$answer()[0], in_array(false, $answer()[1], true)]);
putenv("MUSIC_BACKUP_FOLDER=$folder/no-backups");
same('there is no backup', [503, false], [$answer()[0], $answer()[1]['backup']]);
putenv('MUSIC_BACKUP_FOLDER');
putenv("MUSIC_STORAGE_DATABASE=$folder/no.db");
same('there is no database', [503, false], [$answer()[0], $answer()[1]['database']]);
same('a missing database is not made', false, file_exists("$folder/no.db"));
putenv("MUSIC_STORAGE_DATABASE=$folder/library.db");

// HTTP
$plain = $app->handle(new Request('/music/', headers: ['host' => 'example.com'], isPlain: true));
same('HTTP redirects to HTTPS', [301, 'https://example.com/music/'], [$plain->status, $plain->headers['Location']]);
