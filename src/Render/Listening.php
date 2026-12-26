<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\ListenStore;
use MusicLibrary\Sync\AudioFiles;

/**
 * The songs of the Mac on the website, for the owner and the people that the owner chooses (docs/listening.md).
 *
 * The Mac is never reached from outside. A song that is asked for waits here until the agent, which asks
 * every few seconds, sends it.
 */
final class Listening
{
    public const COOKIE = 'listener';

    /** Who the owner is among those who listen. */
    public const OWNER = 'owner';

    /** Files of storage.cache whose date says when the agent asked, and when someone who can listen was here. */
    private const ASKED = 'listen-asked';
    private const WANTED = 'listen-wanted';

    /** Seconds without news of the agent after which the Mac is off. It asks every 15, or 2 when someone is here. */
    private const AWAY = 60;

    /** Seconds that the agent asks more often after the last sign of someone who can listen. */
    private const AWAKE = 900;

    /** Seconds that a song is waited for. */
    private const WAIT = 45;

    /** Seconds that a place is kept after the end of a song. */
    private const PAUSE = 60;

    private readonly ListenStore $store;
    private readonly AgentStore $agent;
    private readonly AudioFiles $files;

    /**
     * @param array<string, mixed> $settings
     * @param string $secret security.session_secret
     * @param string $cache folder of the setting storage.cache
     */
    public function __construct(
        private readonly Db $db,
        private readonly array $settings,
        private readonly string $secret,
        private readonly string $cache,
        private readonly int $now,
    ) {
        $this->store = new ListenStore($db);
        $this->agent = new AgentStore($db);
        $this->files = new AudioFiles($cache);
    }

    public function isOn(): bool
    {
        return ($this->settings['listen.on'] ?? false) && strlen($this->secret) >= 32 && $this->cache !== '';
    }

    // Who listens

    /** What a listener enters with. It is worked out from session_secret, so the database is not enough to know it. */
    public static function code(int $id, string $key, string $secret): string
    {
        return "$id-" . substr(hash_hmac('sha256', "listener:$id:$key", $secret), 0, 32);
    }

    /** @return array{id: int, name: string, key: string, created_at: int, seen_at: ?int}|null */
    public function listener(mixed $code): ?array
    {
        if (!$this->isOn() || !is_string($code) || !preg_match('/^(\d{1,9})-[0-9a-f]{32}$/D', $code, $match)) {
            return null;
        }
        $listener = $this->store->listener((int) $match[1]);
        if ($listener === null || !hash_equals(self::code($listener['id'], $listener['key'], $this->secret), $code)) {
            return null;
        }
        if ($this->now - (int) $listener['seen_at'] > 3600) {
            $this->store->seen($listener['id'], $this->now);
        }
        return $listener;
    }

    /** on, away when the Mac is off, or full when there is no place left. The agent gets ready. */
    public function state(string $who): string
    {
        $this->wake();
        return match (true) {
            !$this->isMacHere() => 'away',
            $who !== self::OWNER && $this->store->others($who, $this->now) >= $this->limit() => 'full',
            default => 'on',
        };
    }

    // Songs

    /** A song, or the reason why it cannot be played, in JSON. */
    public function song(Request $request, string $who, string $uid): Response
    {
        $song = $this->db->rows('SELECT length FROM songs WHERE uid = ? AND path IS NOT NULL', [$uid])[0] ?? null;
        if ($song === null) {
            return self::problem('file', 404);
        }
        $until = $this->now + (int) $song['length'] + self::PAUSE;
        if (!$this->store->takePlace($who, $until, $who === self::OWNER ? null : $this->limit(), $this->now)) {
            return self::problem('full', 503);
        }
        $this->wake();
        $file = $this->files->find($uid);
        if ($file === null) {
            if (!$this->isMacHere()) {
                return self::problem('away', 503);
            }
            $this->store->ask($uid, $this->now);
            for ($end = microtime(true) + self::WAIT; $file === null; $file = $this->files->find($uid)) {
                if ($this->store->problem($uid) !== null) {
                    return self::problem('file', 404);
                }
                if (microtime(true) > $end) {
                    return self::problem('late', 504);
                }
                usleep(250000);
            }
        }
        @touch($file);
        return self::file($file, $request->header('range'));
    }

    private static function file(string $file, string $range): Response
    {
        $size = (int) filesize($file);
        $headers = [
            'Content-Type' => AudioFiles::TYPES[pathinfo($file, PATHINFO_EXTENSION)], 'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, max-age=3600', 'Content-Disposition' => 'inline', 'X-Robots-Tag' => 'noindex',
        ];
        if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $match) || $match[1] . $match[2] === '') {
            return new Response('', 200, $headers, file: $file);
        }
        $first = $match[1] === '' ? max(0, $size - (int) $match[2]) : (int) $match[1];
        $last = $match[1] === '' || $match[2] === '' ? $size - 1 : min($size - 1, (int) $match[2]);
        return $first > $last
            ? new Response('', 416, ['Content-Range' => "bytes */$size"] + $headers)
            : new Response('', 206, ['Content-Range' => "bytes $first-$last/$size"] + $headers, file: $file, range: [$first, $last]);
    }

    public static function problem(string $code, int $status): Response
    {
        return new Response(json_encode(['error' => $code], JSON_THROW_ON_ERROR), $status, [
            'Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store',
        ]);
    }

    // The Mac

    /** What the agent asks every few seconds. @return array{awake: bool, songs: list<array<string, mixed>>} */
    public function forAgent(): array
    {
        // Not in the database: this happens every few seconds, and a synchronisation has it locked for some.
        $this->mark(self::ASKED);
        $this->files->clean();
        return [
            'awake' => $this->since(self::WANTED) < self::AWAKE,
            'songs' => $this->store->requests($this->now),
        ];
    }

    /** One part of a song, or the reason why the agent cannot send it. */
    public function receive(Request $request): bool
    {
        $uid = $request->text('song');
        if ($request->text('problem') !== '') {
            $this->store->answer($uid, $request->text('problem'));
            return true;
        }
        [$part, $parts] = [(int) $request->text('part'), (int) $request->text('parts')];
        $isAdded = $this->files->add($uid, $request->text('type'), $part, $parts, $request->body());
        if ($isAdded && $part === $parts - 1) {
            $this->store->answer($uid, null);
        }
        return $isAdded;
    }

    private function isMacHere(): bool
    {
        return $this->since(self::ASKED) < self::AWAY && !$this->agent->get('paused', false);
    }

    private function wake(): void
    {
        if ($this->since(self::WANTED) > 60) {
            $this->mark(self::WANTED);
        }
    }

    private function mark(string $name): void
    {
        if (!is_dir($this->cache)) {
            @mkdir($this->cache, 0700, true);
        }
        touch("$this->cache/$name", $this->now);
    }

    /** Seconds since a mark. */
    private function since(string $name): int
    {
        clearstatcache();
        return $this->now - (int) @filemtime("$this->cache/$name");
    }

    private function limit(): int
    {
        return (int) ($this->settings['listen.limit'] ?? 3);
    }
}
