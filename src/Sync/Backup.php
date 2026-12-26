<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use ArrayIterator;
use FilesystemIterator;
use MusicLibrary\Config;
use MusicLibrary\Storage\Db;
use Phar;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Encrypted copies of what cannot be made again: the databases, config.ini and the images that the
 * agent does not send. They are in the CMS format, so that OpenSSL can also open them without this
 * program. The server only has the certificate, which encrypts, and not the key, which decrypts.
 */
final class Backup
{
    /** Images uploaded in the panel, logos of the stations and images of the playlists. */
    private const IMAGES = ['own', 'radio', 'playlist'];

    private const NAME = 'music-library-';
    private const ENDING = '.tar.gz.cms';

    /** @return string the new file */
    public static function make(Config $config, int $now): string
    {
        $folder = rtrim($config->get('backup', 'folder'), '/');
        $certificate = $config->get('backup', 'certificate');
        if ($folder === '' || !is_readable($certificate)) {
            throw new RuntimeException('Set folder and certificate in the section [backup] of config.ini.');
        }
        if (!is_dir($folder)) {
            mkdir($folder, 0700, true);
        }
        $work = self::workFolder($folder);
        try {
            $contents = [];
            foreach (['library' => 'database', 'analytics' => 'analytics'] as $name => $setting) {
                $file = $config->get('storage', $setting);
                if ($file !== '' && is_file($file)) {
                    (new Db($file))->copyTo("$work/$name.db");
                    $contents["$name.db"] = "$work/$name.db";
                }
            }
            if (!isset($contents['library.db'])) {
                throw new RuntimeException('There is no database to copy.');
            }
            foreach (array_slice($config->files(), 0, 1) as $file) {
                $contents['config.ini'] = $file;
            }
            $images = rtrim($config->get('storage', 'images'), '/');
            foreach (self::IMAGES as $kind) {
                foreach (is_dir("$images/$kind") ? self::files("$images/$kind") : [] as $file) {
                    $contents['images' . substr($file, strlen($images))] = $file;
                }
            }
            // All at once: with addFile() the whole archive would be written again for each file.
            $tar = new PharData("$work/backup.tar");
            $tar->buildFromIterator(new ArrayIterator($contents));
            $tar->compress(Phar::GZ);
            unset($tar);
            $name = self::NAME . gmdate('Ymd-His', $now) . self::ENDING;
            $isDone = openssl_cms_encrypt(
                "$work/backup.tar.gz",
                "$work/$name",
                (string) file_get_contents($certificate),
                null,
                OPENSSL_CMS_BINARY,
                OPENSSL_ENCODING_DER,
                OPENSSL_CIPHER_AES_256_CBC
            );
            if (!$isDone) {
                throw new RuntimeException('The backup could not be encrypted: ' . openssl_error_string());
            }
            chmod("$work/$name", 0600);
            rename("$work/$name", "$folder/$name");
        } finally {
            self::delete($work);
        }
        foreach (array_slice(array_reverse(self::all($folder)), max(1, (int) $config->get('backup', 'keep', '14'))) as $old) {
            unlink($old);
        }
        return "$folder/$name";
    }

    /** Opens a copy in a new folder. @return list<string> names of the files */
    public static function restore(string $file, string $key, string $certificate, string $folder): array
    {
        if (file_exists($folder)) {
            throw new RuntimeException('The folder already exists. A backup is only opened in a new one.');
        }
        mkdir($folder, 0700, true);
        $work = self::workFolder($folder);
        try {
            $isOpen = openssl_cms_decrypt(
                $file,
                "$work/backup.tar.gz",
                (string) file_get_contents($certificate),
                (string) file_get_contents($key),
                OPENSSL_ENCODING_DER
            );
            if (!$isOpen) {
                throw new RuntimeException('The backup could not be opened with that key: ' . openssl_error_string());
            }
            (new PharData("$work/backup.tar.gz"))->extractTo($folder);
        } finally {
            self::delete($work);
        }
        $names = array_map(static fn (string $f): string => substr($f, strlen($folder) + 1), self::files($folder));
        sort($names);
        foreach (['library.db', 'analytics.db'] as $name) {
            if (in_array($name, $names, true) && !(new Db("$folder/$name"))->isSound()) {
                throw new RuntimeException("$name is damaged.");
            }
        }
        return $names;
    }

    /** Makes the pair of files that encrypts and decrypts. */
    public static function newKey(string $folder): void
    {
        $files = ["$folder/backup-key.pem", "$folder/backup-certificate.pem"];
        if (array_filter($files, file_exists(...))) {
            throw new RuntimeException('There is already a key in that folder. Another one would not open the old backups.');
        }
        if (!is_dir($folder)) {
            mkdir($folder, 0700, true);
        }
        $key = openssl_pkey_new(['private_key_bits' => 4096, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $request = $key ? openssl_csr_new(['commonName' => 'Apple Music Library Panel backup'], $key) : false;
        $certificate = $request ? openssl_csr_sign($request, null, $key, 36500, ['digest_alg' => 'sha256'], 1) : false;
        if (!$certificate || !openssl_pkey_export($key, $private) || !openssl_x509_export($certificate, $public)) {
            throw new RuntimeException('The key could not be made: ' . openssl_error_string());
        }
        foreach (array_combine($files, [$private, $public]) as $file => $text) {
            touch($file);
            chmod($file, 0600);
            file_put_contents($file, $text);
        }
    }

    /** When the last copy was made. 0: never */
    public static function lastAt(string $folder): int
    {
        $files = self::all(rtrim($folder, '/'));
        return $files ? (int) filemtime(end($files)) : 0;
    }

    /** @return list<string> the oldest first */
    private static function all(string $folder): array
    {
        return glob("$folder/" . self::NAME . '*' . self::ENDING) ?: [];
    }

    private static function workFolder(string $folder): string
    {
        $work = "$folder/work-" . bin2hex(random_bytes(6));
        mkdir($work, 0700);
        return $work;
    }

    /** @return list<string> */
    private static function files(string $folder): array
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
        return array_values(array_map(strval(...), iterator_to_array($items, false)));
    }

    private static function delete(string $folder): void
    {
        foreach (self::files($folder) as $file) {
            unlink($file);
        }
        rmdir($folder);
    }
}
