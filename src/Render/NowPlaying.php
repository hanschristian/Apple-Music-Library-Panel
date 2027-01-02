<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\Playing;

/** What plays in Music on the Mac or on the website or, when nothing plays, the last one for a while. */
final class NowPlaying
{
    /** Place of the block in a page of the cache: it is filled in on every visit. */
    public const MARK = '<!--now-playing-->';

    public function __construct(private readonly Playing $playing)
    {
    }

    public function html(View $view, int $now): string
    {
        $song = $this->playing->isOnTheWebsite() ? $this->onTheWebsite($view) : $this->playing->music();
        $live = $song !== null;
        $song ??= $this->playing->said()['last'] ?? null;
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

    /** @return array<string, mixed>|null the song or the station, as the agent says the ones of Music */
    private function onTheWebsite(View $view): ?array
    {
        $web = $this->playing->web();
        if ($web['kind'] === 'station') {
            return ['ts' => $web['since'], 'pid' => $web['uid']];
        }
        $song = $view->catalog->songWithId($web['uid']);
        return $song === null ? null : ['ts' => $web['since']] + $song;
    }
}
