<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * The song that plays in Music on the Mac or, when nothing plays, the last one for a while.
 *
 * The agent leaves it in a small JSON file: playing, ts (start, Unix seconds), pid (persistent ID),
 * title, artist, album and last, which is the previous song with the same fields. A radio station has
 * also stream, its address, and on_air, what it says that it plays.
 */
final class NowPlaying
{
    /** Place of the block in a page of the cache: it is filled in on every visit. */
    public const MARK = '<!--now-playing-->';

    /** Seconds after which a song in the file has surely ended. */
    private const STALE = 600;

    public function __construct(private readonly string $file)
    {
    }

    public function html(View $view, int $now): string
    {
        $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
        $data = is_array($data) ? $data : [];
        $live = !empty($data['playing']) && !empty($data['title']) && $now - (int) ($data['ts'] ?? 0) < self::STALE;
        $song = $live ? $data : ($data['last'] ?? null);
        if (!$live) {
            $played = $view->insights->recentlyPlayed(1)[0] ?? null;
            if ($played !== null && $played['value'] > (int) ($song['ts'] ?? 0)) {
                $song = ['ts' => $played['value']] + $played;
            }
            // The agent only says what plays in Music, and the owner can have listened to a station on the website.
            $heard = $view->catalog->lastStation();
            if ($heard !== null && $heard['ended'] > (int) ($song['ts'] ?? 0)) {
                $song = ['ts' => min($heard['ended'], $now), 'pid' => $heard['uid']];
            }
            $idle = 60 * (int) ($view->settings['nowplaying.idle_minutes'] ?? 30);
            if ($song !== null && $idle > 0 && $now - (int) $song['ts'] > $idle) {
                $song = null;
            }
        }
        $station = $song === null || isset($song['artist_path']) ? null
            : $view->catalog->stationOnMac((string) ($song['pid'] ?? ''), (string) ($song['stream'] ?? ''));
        if ($station !== null) {
            $onAir = trim((string) ($song['on_air'] ?? ''));
            return $view->partial('nowplaying-station', [
                'station' => $station, 'time' => (int) $song['ts'], 'live' => $live,
                'onAir' => $live && $onAir !== $station['name'] ? $onAir : '',
            ]);
        }
        if ($song !== null && !isset($song['artist_path'])) {
            $song = ($view->catalog->songOnMac((string) ($song['pid'] ?? '')) ?? [
                'title' => (string) ($song['title'] ?? ''), 'path' => null,
                'artist' => (string) ($song['artist'] ?? ''), 'artist_path' => null,
                'album' => (string) ($song['album'] ?? ''), 'album_path' => null,
            ]) + ['ts' => $song['ts']];
        }
        return $view->partial('nowplaying', ['song' => $song, 'time' => (int) ($song['ts'] ?? 0), 'live' => $live]);
    }
}
