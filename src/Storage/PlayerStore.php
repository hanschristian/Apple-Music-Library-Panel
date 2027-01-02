<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/**
 * What the owner plays on the website (docs/website.md#plays-of-the-owner). It counts at once, and waits for the agent,
 * which adds it to Music. Until then it is added to what Music counts, so that no synchronisation takes it away.
 *
 * The website and Music have the same plays: when they differ, the higher number goes to the other one.
 */
final class PlayerStore
{
    /** Seconds after which a station counts as played. */
    public const STATION_PLAY = 30;

    /** Seconds after the end of a play in which Music can still count it by itself. */
    private const SETTLED = 3600;

    /** What the website counts more times than Music, ?1 being the time now. What waits is added by itself first. */
    private const BEHIND = "SELECT 'song' AS kind, s.uid, s.plays AS count, s.heard_at AS at FROM songs s
             WHERE s.plays > s.music_count AND s.path IS NOT NULL AND s.persistent_id IS NOT NULL
                 AND COALESCE(s.heard_at, 0) + COALESCE(s.length, 0) + " . self::SETTLED . " < CAST(?1 AS INTEGER)
                 AND NOT EXISTS (SELECT 1 FROM plays_for_music w WHERE w.kind = 'song' AND w.uid = s.uid)
         UNION ALL SELECT 'station', t.uid, t.play_count, t.last_played_at FROM stations t
             WHERE t.play_count > t.music_count AND t.imported IS NOT NULL AND t.uid NOT LIKE 'web-%'
                 AND COALESCE(t.last_played_at, 0) + " . self::SETTLED . " < CAST(?1 AS INTEGER)
                 AND NOT EXISTS (SELECT 1 FROM plays_for_music w WHERE w.kind = 'station' AND w.uid = t.uid)";

    public function __construct(private readonly Db $db)
    {
    }

    /** Counts a song that started to play at a moment. The same one is never counted twice. */
    public function song(string $uid, int $at): bool
    {
        return $this->db->transaction(function () use ($uid, $at): bool {
            $song = $this->db->rows(
                'SELECT id, title, artist_tag, album_tag FROM songs WHERE uid = ? AND path IS NOT NULL',
                [$uid]
            )[0] ?? null;
            if ($song === null) {
                return false;
            }
            $isNew = (new HistoryStore($this->db))
                ->addPlay($at, $song['artist_tag'], $song['title'], $song['album_tag'], 'music', $uid, $song['id']);
            if ($isNew) {
                $this->count('songs', 'song', $uid, $at);
                (new LibraryStore($this->db))->summarise();
            }
            return true;
        });
    }

    /** Saves for how long a station has played since a moment. It is one play from STATION_PLAY on. */
    public function station(string $uid, int $at, int $seconds): bool
    {
        return $this->db->transaction(function () use ($uid, $at, $seconds): bool {
            $station = $this->db->rows('SELECT imported FROM stations WHERE uid = ? AND path IS NOT NULL', [$uid])[0] ?? null;
            if ($station === null) {
                return false;
            }
            $before = (int) $this->db->value('SELECT seconds FROM station_time WHERE station = ? AND at = ?', [$uid, $at]);
            (new LibraryStore($this->db))->addStationTime($uid, '', $at, $seconds);
            if ($before < self::STATION_PLAY && $seconds >= self::STATION_PLAY) {
                // The ones that were added in the panel are not in Music.
                $this->count('stations', $station['imported'] === null ? null : 'station', $uid, $at);
            }
            return true;
        });
    }

    /** @param string|null $kind null when Music does not have it */
    private function count(string $table, ?string $kind, string $uid, int $at): void
    {
        $this->db->run(
            "UPDATE $table SET play_count = COALESCE(play_count, 0) + 1, last_played_at = MAX(COALESCE(last_played_at, 0), ?) WHERE uid = ?",
            [$at, $uid]
        );
        if ($kind !== null) {
            $this->db->run('INSERT INTO plays_for_music (kind, uid, at) VALUES (?, ?, ?)', [$kind, $uid, $at]);
        }
    }

    /**
     * What Music says of a song or a station, with the plays that it does not have yet. When Music says fewer
     * than before, the most that it has said stays.
     *
     * @param array<string, mixed> $record with play_count and last_played_at, which can be missing
     * @return array<string, mixed> also with music_count and music_most
     */
    public function complete(string $kind, string $uid, array $record): array
    {
        $waiting = $this->db->rows(
            'SELECT COUNT(*) AS plays, MAX(at) AS last FROM plays_for_music WHERE kind = ? AND uid = ?',
            [$kind, $uid]
        )[0];
        $table = $kind === 'song' ? 'songs' : 'stations';
        $most = (int) $this->db->value("SELECT music_most FROM $table WHERE uid = ?", [$uid]);
        $count = $record['play_count'] ?? 0;
        $most = max($most, $count);
        return [
            'play_count' => $most + $waiting['plays'],
            'music_count' => $count,
            'music_most' => $most,
            'last_played_at' => max($record['last_played_at'] ?? 0, $waiting['last'] ?? 0) ?: null,
        ] + $record;
    }

    // For the agent

    public function countWaiting(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM plays_for_music');
    }

    /** @return list<array{id: int, kind: string, uid: string, at: int}> the oldest ones first */
    public function waiting(int $limit): array
    {
        return $this->db->rows('SELECT id, kind, uid, at FROM plays_for_music ORDER BY id LIMIT ?', [$limit]);
    }

    public function countBehind(int $now): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM (' . self::BEHIND . ')', [$now]);
    }

    /** @return list<array{kind: string, uid: string, count: int, at: ?int}> the plays that each one has to have in Music */
    public function behind(int $now): array
    {
        return $this->db->rows(self::BEHIND, [$now]);
    }

    /** Music has them now. @param list<int> $ids */
    public function forget(array $ids): void
    {
        $this->db->run('DELETE FROM plays_for_music WHERE id IN (SELECT value FROM json_each(?))', [json_encode($ids)]);
    }
}
