<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

/**
 * Songs that the Mac has sent because someone asked for them, in the folder audio/ of storage.cache.
 * They are only there for some hours, and nothing outside the program can reach them.
 */
final class AudioFiles
{
    /** Kinds that every browser plays. The agent converts the others. */
    public const TYPES = ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4'];

    /** Bytes of each part. The agent sends them in this size (agent/listen.py). */
    public const PART = 1024 * 1024;

    /** The longest song, in parts. */
    private const PARTS = 300;

    /** Seconds without use after which a song is deleted, and bytes that all of them can take. */
    private const KEEP = 6 * 3600;
    private const ROOM = 1024 * 1024 * 1024;

    private readonly string $folder;

    /** @param string $cache folder of the setting storage.cache */
    public function __construct(string $cache)
    {
        $this->folder = "$cache/audio";
    }

    public function find(string $uid): ?string
    {
        clearstatcache();
        foreach (array_keys(self::TYPES) as $type) {
            $file = $this->path($uid, $type);
            if (is_file($file)) {
                return $file;
            }
        }
        return null;
    }

    /** Adds one part of a song. The parts come in order. */
    public function add(string $uid, string $type, int $part, int $parts, string $body): bool
    {
        if (!isset(self::TYPES[$type]) || $part < 0 || $part >= $parts || $parts > self::PARTS || strlen($body) > self::PART) {
            return false;
        }
        if (!is_dir($this->folder)) {
            mkdir($this->folder, 0700, true);
        }
        $file = $this->path($uid, $type);
        $new = "$file.new";
        clearstatcache();
        if ($part === 0) {
            $this->clean();
        } elseif (!is_file($new) || filesize($new) !== $part * self::PART) {
            return false;
        }
        if (file_put_contents($new, $body, $part === 0 ? 0 : FILE_APPEND) !== strlen($body)) {
            return false;
        }
        return $part < $parts - 1 || rename($new, $file);
    }

    /** Deletes what nobody has used for a while and, if there is too much, what has not been used for longer. */
    public function clean(): void
    {
        $files = [];
        foreach (glob("$this->folder/*") ?: [] as $file) {
            $files[$file] = (int) @filemtime($file);
        }
        arsort($files);
        $size = 0;
        foreach ($files as $file => $used) {
            $size += (int) @filesize($file);
            if ($used < time() - self::KEEP || $size > self::ROOM) {
                @unlink($file);
            }
        }
    }

    private function path(string $uid, string $type): string
    {
        // An ID can have any letter, and a name of a file cannot.
        return "$this->folder/" . sha1($uid) . ".$type";
    }
}
