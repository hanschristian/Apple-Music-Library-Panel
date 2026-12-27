<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\ComparisonStore;
use MusicLibrary\Storage\YearStore;
use MusicLibrary\Sync\Text;

/** The plays of a visitor in Last.fm, next to those of the owner (docs/visitors.md). */
final class Comparison
{
    /** Comparisons of one visitor in an hour, and of all of them. */
    private const HOURLY = 10;
    private const ALL = 200;

    private const COMMON = 25;
    private const NEW = 10;

    public function __construct(
        private readonly ComparisonStore $store,
        private readonly string $secret,
        private readonly string $visitor,
        private readonly int $now,
    ) {
    }

    /** @return array<string, int>|string plays of the visitor by artist, or the name of a problem */
    public function artists(string $user, string $key): array|string
    {
        if (!Lastfm::isUser($user)) {
            return 'user';
        }
        if ($this->store->count($this->now, $this->visitor) >= self::HOURLY || $this->store->count($this->now) >= self::ALL) {
            return 'many';
        }
        $account = self::account($user, $this->secret, $this->now);
        $known = $this->store->recent($account, $this->now);
        $artists = $known ?? Lastfm::artists($user, $key);
        $this->store->add($this->visitor, $account, $known === null && is_array($artists) ? $artists : null, $this->now);
        return $artists;
    }

    /** Code of an account, from which its name cannot be known without session_secret. */
    public static function account(string $user, string $secret, int $now): string
    {
        return substr(hash_hmac('sha256', 'lastfm:' . gmdate('Y-m-d', $now) . ':' . strtolower($user), $secret), 0, 32);
    }

    /**
     * Affinity is what the parts of each artist in the plays of both have in common (Bhattacharyya coefficient): 1 when
     * they are the same, and 0 without any artist in common.
     *
     * @param array<string, int> $theirs from artists()
     * @return array{affinity: float, total: int, common: list<array<string, mixed>>, for_you: list<array<string, mixed>>, for_me: list<array<string, mixed>>}
     */
    public static function between(YearStore $years, array $theirs): array
    {
        $mine = [];
        foreach ($years->artists() as $artists) {
            foreach ($artists as $key => $plays) {
                $mine[$key] = ($mine[$key] ?? 0) + $plays;
            }
        }
        $names = $yours = [];
        foreach ($theirs as $name => $plays) {
            $key = Text::artistKey((string) $name);
            $names[$key] ??= (string) $name;
            $yours[$key] = ($yours[$key] ?? 0) + $plays;
        }
        unset($yours[Text::artistKey('Various Artists')]);
        $affinity = 0.0;
        $common = [];
        foreach (array_intersect_key($yours, $mine) as $key => $plays) {
            $common[$key] = sqrt($plays / array_sum($yours) * $mine[$key] / array_sum($mine));
            $affinity += $common[$key];
        }
        arsort($common);
        arsort($mine);
        arsort($yours);
        $row = static fn (int|string $key): array => (isset($mine[$key]) ? $years->artist($key) : ['artist' => $names[$key], 'artist_path' => null])
            + ['mine' => $mine[$key] ?? 0, 'yours' => $yours[$key] ?? 0];
        $rows = static fn (array $of, int $limit): array => array_map($row, array_slice(array_keys($of), 0, $limit));
        return [
            'affinity' => min(1.0, $affinity), 'total' => count($common), 'common' => $rows($common, self::COMMON),
            'for_you' => $rows(array_diff_key($mine, $yours), self::NEW), 'for_me' => $rows(array_diff_key($yours, $mine), self::NEW),
        ];
    }
}
