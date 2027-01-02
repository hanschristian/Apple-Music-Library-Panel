<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * What plays now in Music and on the website, in two small files of the folder of the cache. Only one of them should
 * play: the last one that starts. The other one is told to pause (docs/website.md#only-one-plays).
 *
 * The agent leaves the one of Music: playing, ts (the last time that it said so), since (when Music started to play,
 * whatever it plays), pid (persistent ID), title, artist, album and last, which is the previous song with the same
 * fields. A radio station has also stream, its address, and on_air, what it says that it plays.
 */
final class Playing
{
    /** Seconds without news after which each one has surely stopped. */
    private const MUSIC_STALE = 600;
    private const WEB_STALE = 60;

    /** @param string $cache folder of the setting storage.cache. Empty: nothing is known */
    public function __construct(private readonly string $cache, private readonly int $now)
    {
    }

    /** @return array<string, mixed> everything that the agent has said */
    public function said(): array
    {
        return $this->read('nowplaying.json');
    }

    /** @return array<string, mixed>|null what plays in Music */
    public function music(): ?array
    {
        $data = $this->said();
        return !empty($data['playing']) && !empty($data['title']) && $this->now - (int) ($data['ts'] ?? 0) < self::MUSIC_STALE
            ? $data : null;
    }

    /** @return array<string, mixed>|null what the owner plays on the website: kind (song or station), uid and since */
    public function web(): ?array
    {
        $data = $this->read('webplaying.json');
        return !empty($data['playing']) && $this->now - $data['ts'] < self::WEB_STALE ? $data : null;
    }

    /** Whether the website started after Music, when both play. */
    public function isOnTheWebsite(): bool
    {
        $web = $this->web();
        $music = $this->music();
        return $web !== null && ($music === null || $web['since'] >= ($music['since'] ?? $music['ts']));
    }

    /**
     * The agent says what plays in Music, or that nothing does.
     *
     * @param array<string, string>|null $song
     * @return bool whether Music has to pause
     */
    public function setMusic(?array $song): bool
    {
        $old = $this->said();
        $before = $this->music();
        // The time is that of the server, as the clock of the Mac can be another one.
        $last = !empty($old['playing']) ? array_diff_key($old, ['playing' => 0, 'last' => 0, 'since' => 0]) : ($old['last'] ?? null);
        $this->write('nowplaying.json', $song === null
            ? ['playing' => false, 'ts' => $this->now, 'last' => $last === null ? null : $last + ['ts' => $this->now]]
            : ['playing' => true, 'ts' => $this->now, 'since' => $before['since'] ?? $before['ts'] ?? $this->now] + $song);
        return $song !== null && $this->isOnTheWebsite();
    }

    /**
     * The player of the website says what it plays, when it starts and then every few seconds.
     *
     * @param string $id of the player since it started
     * @param string $kind song or station
     * @return bool whether it has to pause, because Music or another player started later
     */
    public function setWeb(string $id, string $kind, string $uid, bool $isStart): bool
    {
        $old = $this->web();
        if (!$isStart && $old !== null && $old['id'] !== $id) {
            return true;
        }
        // Nobody has heard of it for a while: what plays in Music started since then.
        if (!$isStart && $old === null && $this->music() !== null) {
            return true;
        }
        $since = $isStart || $old === null ? $this->now : $old['since'];
        $this->write('webplaying.json', ['playing' => true, 'id' => $id, 'kind' => $kind, 'uid' => $uid, 'since' => $since, 'ts' => $this->now]);
        if ($this->isOnTheWebsite()) {
            return false;
        }
        $this->stopWeb($id);
        return true;
    }

    public function stopWeb(string $id): void
    {
        if (($this->web()['id'] ?? null) === $id) {
            $this->write('webplaying.json', ['playing' => false]);
        }
    }

    /** @return array<string, mixed> */
    private function read(string $name): array
    {
        $file = "$this->cache/$name";
        $data = $this->cache !== '' && is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $data */
    private function write(string $name, array $data): void
    {
        if ($this->cache === '') {
            return;
        }
        if (!is_dir($this->cache)) {
            mkdir($this->cache, 0700, true);
        }
        // Nobody reads half a file.
        $new = "$this->cache/$name." . bin2hex(random_bytes(4));
        file_put_contents($new, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        rename($new, "$this->cache/$name");
    }
}
