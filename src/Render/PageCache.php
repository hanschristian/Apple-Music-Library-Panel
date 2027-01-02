<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Pages already written, compressed, in storage.cache. They are kept until the data changes: then
 * a new generation starts, in another folder, and the old one is deleted.
 */
final class PageCache
{
    /** File that says that the pages are old, and the seconds that they can be shown all the same. */
    private const LATER = 'later';
    private const PATIENCE = 3600;

    private readonly string $folder;

    /** @param string $folder of the setting storage.cache. Empty: nothing is kept */
    public function __construct(string $folder)
    {
        $this->folder = $folder === '' ? '' : rtrim($folder, '/') . '/pages';
    }

    public function isOn(): bool
    {
        return $this->folder !== '';
    }

    /** @param string $key everything the page depends on, besides the data */
    public function get(string $key): ?string
    {
        if ($this->folder !== '' && is_file("$this->folder/" . self::LATER) && time() - (int) @filemtime("$this->folder/generation") > self::PATIENCE) {
            $this->clear();
        }
        $file = $this->file($key);
        return $file !== null && is_file($file) ? (file_get_contents($file) ?: null) : null;
    }

    /** @param string $page compressed with gzip */
    public function put(string $key, string $page): void
    {
        $file = $this->file($key);
        if ($file === null) {
            return;
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0700, true);
        }
        // Another visitor never sees half a page.
        $new = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($new, $page) !== false) {
            rename($new, $file);
        }
    }

    /** Forgets every page. To call after any change of the data or the settings. */
    public function clear(): void
    {
        if ($this->folder === '' || (!is_dir($this->folder) && !mkdir($this->folder, 0700, true))) {
            return;
        }
        @unlink("$this->folder/" . self::LATER);
        file_put_contents("$this->folder/generation", bin2hex(random_bytes(6)), LOCK_EX);
        $current = $this->generation();
        foreach (glob("$this->folder/*", GLOB_ONLYDIR) ?: [] as $folder) {
            if (basename($folder) !== $current) {
                self::delete($folder);
            }
        }
    }

    /** The same, but once an hour at most. For changes that are small and happen often. */
    public function clearLater(): void
    {
        if ($this->folder !== '' && (is_dir($this->folder) || mkdir($this->folder, 0700, true))) {
            touch("$this->folder/" . self::LATER);
        }
    }

    private function file(string $key): ?string
    {
        $name = sha1($key);
        return $this->folder === '' ? null
            : "$this->folder/{$this->generation()}/" . substr($name, 0, 2) . "/$name.gz";
    }

    private function generation(): string
    {
        $file = "$this->folder/generation";
        return is_file($file) ? (string) file_get_contents($file) : 'first';
    }

    private static function delete(string $folder): void
    {
        foreach (glob("$folder/*") ?: [] as $item) {
            is_dir($item) ? self::delete($item) : @unlink($item);
        }
        @rmdir($folder);
    }
}
