<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use InvalidArgumentException;
use JsonException;
use MusicLibrary\Render\Listening;
use MusicLibrary\Render\PageCache;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Storage\PlayerStore;
use TypeError;
use UnexpectedValueException;

/**
 * Where the agent of the Mac sends the library, at api/. Described in docs/agent.md.
 * Every request has the token in the header X-Agent-Token, and every answer is JSON.
 */
final class Api
{
    /** Kinds of records of docs/import-format.md that the agent can send. The others are of the panel. */
    private const KINDS = [
        'songs', 'playlists', 'stations', 'artists', 'albums', 'discogs-masters', 'song-links', 'plays', 'loved', 'station-time',
    ];

    /** Kinds that no page needs to be worked out again for. */
    private const LIGHT = ['song-links', 'discogs-masters', 'station-time'];

    /** Bytes of one batch once it is uncompressed. */
    private const LARGEST_BATCH = 16 * 1024 * 1024;

    private const TASKS = ['covers', 'playlist-covers', 'countries', 'photos', 'links', 'album-links', 'discogs'];

    /** Orders that the agent gets at a time. */
    private const ORDERS = 100;

    /** Plays of the website that the agent gets at a time. */
    private const PLAYS = 1000;

    /** What the website is told of the song or the station that plays. */
    private const PLAYING = ['pid', 'title', 'artist', 'album', 'stream', 'on_air'];

    private readonly AgentStore $store;

    /** @param string $cache folder of the setting storage.cache */
    public function __construct(
        private readonly Db $db,
        private readonly Token $token,
        private readonly ImageFiles $images,
        private readonly string $cache,
        private readonly Listening $listening,
        private readonly int $now,
    ) {
        $this->store = new AgentStore($db);
    }

    /** @param string $path after api/ */
    public function handle(Request $request, string $path): Response
    {
        if (!$this->token->isValid($request->header('x-agent-token'))) {
            return self::json(['error' => 'token'], 401);
        }
        $isPost = $request->method === 'POST';
        try {
            return match (true) {
                $path === 'state' && !$isPost => $this->state($request),
                $path === 'manifest' && !$isPost => self::json(
                    ['revision' => $this->revision()]
                        + array_map(static fn (array $items): object => (object) $items, $this->store->manifest())
                ),
                $path === 'work' && !$isPost => $this->work($request),
                $path === 'orders' && !$isPost => self::json(['items' => (new OrderStore($this->db))->waiting(self::ORDERS)]),
                $path === 'orders' && $isPost => $this->answers(self::body($request)),
                $path === 'plays' && !$isPost => self::json(['items' => (new PlayerStore($this->db))->waiting(self::PLAYS)]),
                $path === 'batch' && $isPost => $this->batch($request),
                $path === 'commit' && $isPost => $this->commit($request),
                $path === 'image' && $isPost => $this->image($request),
                $path === 'now-playing' && $isPost => $this->nowPlaying(self::body($request)),
                $path === 'listen' && !$isPost => self::json($this->listening->forAgent()),
                $path === 'audio' && $isPost => $this->listening->receive($request)
                    ? self::json([]) : self::json(['error' => 'parts'], 409),
                $path === 'report' && $isPost => $this->report(self::body($request)),
                default => self::json(['error' => 'address'], 404),
            };
        } catch (InvalidArgumentException | JsonException | TypeError | UnexpectedValueException $error) {
            error_log((string) $error);
            return self::json(['error' => 'data', 'message' => $error->getMessage()], 422);
        }
    }

    private function state(Request $request): Response
    {
        $this->store->set('seen', ['at' => $this->now, 'version' => $request->text('version', 20)]);
        $waiting = array_filter($this->store->jobs(), static fn (array $job): bool => $job['state'] === 'waiting');
        return self::json([
            'revision' => $this->revision(),
            'paused' => (bool) $this->store->get('paused', false),
            'accept_removals' => (bool) $this->store->get('accept_removals', false),
            'jobs' => array_keys($waiting),
            'orders' => (new OrderStore($this->db))->counts()['waiting'],
            'plays' => (new PlayerStore($this->db))->countWaiting(),
            'listen' => $this->listening->isOn(),
            // The agents before 0.11.0 asked for the playlist of the votes when this was another text.
            'lists' => '',
            'fanart_key' => $this->store->get('fanart_key'),
        ]);
    }

    private function work(Request $request): Response
    {
        $limit = min(500, max(1, (int) $request->text('limit')));
        $task = $request->text('task');
        if (!in_array($task, self::TASKS, true)) {
            throw new InvalidArgumentException("Unknown task: $task");
        }
        return self::json(['items' => match ($task) {
            'covers' => $this->store->missingCovers($limit),
            'playlist-covers' => $this->store->missingPlaylistCovers($limit),
            'countries', 'photos' => $this->store->missingArtists($task, $limit, $this->now),
            'links' => $this->store->missingLinks($limit, $this->now),
            'album-links' => $this->store->missingAlbumLinks($limit, $this->now),
            'discogs' => $this->store->albumsForDiscogs(),
        }]);
    }

    /**
     * What the agent has done of the orders of the panel.
     *
     * @param array<string, mixed> $order items: id, and old, or code and message when it could not be done
     */
    private function answers(array $order): Response
    {
        $store = new OrderStore($this->db);
        $this->db->transaction(function () use ($store, $order): void {
            foreach ((array) ($order['items'] ?? []) as $item) {
                $problem = isset($item['code']) ? [
                    'code' => mb_substr((string) $item['code'], 0, 40),
                    'message' => mb_substr((string) ($item['message'] ?? ''), 0, 300),
                ] : null;
                $old = is_array($item['old'] ?? null)
                    ? array_filter($item['old'], static fn (mixed $v): bool => $v === null || is_scalar($v)) : null;
                $store->answer((int) $item['id'], $old, $problem, $this->now);
            }
        });
        return self::json([]);
    }

    private function batch(Request $request): Response
    {
        $kind = $request->text('kind');
        $lines = @gzdecode($request->body(), self::LARGEST_BATCH);
        if (!in_array($kind, self::KINDS, true) || $lines === false) {
            throw new InvalidArgumentException("A batch of $kind cannot be read.");
        }
        $this->store->addBatch(self::name($request->text('sync')), (int) $request->text('part'), $kind, $request->body(), $this->now);
        return self::json([]);
    }

    private function commit(Request $request): Response
    {
        $order = self::body($request);
        $sync = self::name((string) ($order['sync'] ?? ''));
        $batches = new Batches($this->store, $sync);
        if ($batches->count() !== ($order['parts'] ?? null)) {
            return self::json(['error' => 'parts'], 409);
        }
        $removed = [];
        foreach (['songs', 'playlists', 'stations'] as $kind) {
            $removed[$kind] = array_map(strval(...), array_values((array) ($order['removed'][$kind] ?? [])));
        }
        $played = array_map(intval(...), array_values((array) ($order['played'] ?? [])));
        self::allowLongWork();
        $kinds = array_diff($batches->kinds(), self::LIGHT);
        $rebuild = match (true) {
            $removed['songs'] || $removed['playlists'] || array_diff($kinds, ['stations']) => Importer::ALL,
            $removed['stations'] || $kinds => Importer::STATIONS,
            default => Importer::NOTHING,
        };
        $places = $this->images->places();
        $revision = $this->db->transaction(function () use ($batches, $removed, $rebuild, $sync, $played): string {
            // Before the songs, whose plays in Music have these already.
            (new PlayerStore($this->db))->forget($played);
            (new Importer($this->db))->update($batches, $removed, $rebuild);
            $this->store->forgetBatches($sync);
            if ($removed['songs']) {
                $this->store->set('accept_removals', false);
            }
            $isLibrary = array_filter($removed) || array_intersect($batches->kinds(), ['songs', 'playlists', 'stations']);
            return $isLibrary ? $this->store->newRevision() : $this->revision();
        });
        if ($rebuild === Importer::ALL) {
            $this->images->follow($places);
            $this->images->forgetLostCovers();
            $this->images->makeMosaics();
        }
        $this->clearPages();
        return self::json(['revision' => $revision]);
    }

    /** One size of the cover of an album or a playlist, or of the photo of an artist. The size 300 is the last one to be sent. */
    private function image(Request $request): Response
    {
        $size = (int) $request->text('size');
        $hash = $request->text('hash');
        $playlist = $request->text('playlist');
        if ($playlist !== '') {
            $path = $this->store->playlistPath($playlist);
            $isSaved = $path !== null && $this->images->saveCover($path, $size, $request->body());
            if ($isSaved && $size === 300) {
                $this->store->setPlaylistCover($playlist, $hash);
            }
        } elseif ($hash !== '') {
            $album = (int) $request->text('album');
            $path = $this->store->album($album)['path'] ?? null;
            $isSaved = $path !== null && $this->images->saveCover($path, $size, $request->body());
            if ($isSaved && $size === 300) {
                $this->store->setCover($album, $hash);
            }
        } else {
            $path = $this->store->artistPath(Text::artistKey($request->text('artist', 500)));
            $isSaved = $path !== null && $this->images->savePhoto($path, $size, $request->body());
        }
        if ($isSaved && !$this->store->get('new_images', false)) {
            $this->store->set('new_images', true);
        }
        return $isSaved ? self::json([]) : self::json(['error' => 'image'], 422);
    }

    /** @param array<string, mixed> $order song: null when nothing plays */
    private function nowPlaying(array $order): Response
    {
        if ($this->cache === '') {
            return self::json(['error' => 'cache'], 409);
        }
        $file = "$this->cache/nowplaying.json";
        $old = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $song = is_array($order['song'] ?? null) ? array_map(
            static fn (string $field): string => mb_substr((string) ($order['song'][$field] ?? ''), 0, 500),
            array_combine(self::PLAYING, self::PLAYING)
        ) : null;
        // The time is that of the server, as the clock of the Mac can be another one.
        $last = !empty($old['playing']) ? array_diff_key($old, ['playing' => 0, 'last' => 0]) : ($old['last'] ?? null);
        $data = $song === null
            ? ['playing' => false, 'ts' => $this->now, 'last' => $last === null ? null : $last + ['ts' => $this->now]]
            : ['playing' => true, 'ts' => $this->now] + $song;
        if (!is_dir($this->cache)) {
            mkdir($this->cache, 0700, true);
        }
        file_put_contents("$file.new", json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        rename("$file.new", $file);
        return self::json([]);
    }

    /** What the agent is doing, for the panel. @param array<string, mixed> $order kind, state and detail */
    private function report(array $order): Response
    {
        $detail = array_filter((array) ($order['detail'] ?? []), is_scalar(...));
        $state = (string) ($order['state'] ?? '');
        if (!in_array($order['kind'] ?? '', [...AgentStore::JOBS, 'orders'], true) || !in_array($state, ['running', 'done', 'failed'], true)) {
            throw new InvalidArgumentException('Unknown report.');
        }
        $this->store->report($order['kind'], $state, $detail, $this->now);
        if ($state === 'done' && in_array($order['kind'], ['sync', 'photos'], true)) {
            // The agent says so every minute and a half: the pages stay in the cache while there is no new image.
            if ($this->images->makeMosaics() || $this->store->get('new_images', false)) {
                $this->store->set('new_images', false);
                $this->clearPages();
            }
        }
        return self::json([]);
    }

    private function revision(): string
    {
        return $this->store->get('revision') ?? $this->store->newRevision();
    }

    private function clearPages(): void
    {
        (new PageCache($this->cache))->clear();
    }

    /** The whole library is worked out again: about 115 MB and some seconds for 9,000 songs. */
    public static function allowLongWork(): void
    {
        if (function_exists('ini_set')) {
            ini_set('memory_limit', '512M');
            ini_set('max_execution_time', '300');
        }
        ignore_user_abort(true);
    }

    /** @return array<string, mixed> */
    private static function body(Request $request): array
    {
        return json_decode($request->body(), true, 16, JSON_THROW_ON_ERROR);
    }

    private static function name(string $sync): string
    {
        return preg_match('/^[a-f0-9]{16,64}$/', $sync) ? $sync
            : throw new InvalidArgumentException('The synchronisation has no valid name.');
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = 200): Response
    {
        return new Response(
            json_encode((object) $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']
        );
    }
}
