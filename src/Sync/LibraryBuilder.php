<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

/**
 * Works out artists, albums, terms, playlists and addresses from the tags of the songs.
 * It never touches the database: it can run again at any time over the same songs.
 */
final class LibraryBuilder
{
    private const VARIOUS = 'Various Artists';

    /** Folder and name of the page of the compilations, which is also that of Various Artists. */
    private const COMPILATIONS = ['albums', 'compilations'];

    /** Start of the keys of the stations in UrlMap. */
    public const STATION = 'radio:';

    /** @var array<int, array<string, mixed>> */
    public array $songs = [];

    /** @var array<string, array<string, mixed>> */
    public array $artists = [];

    /** @var array<string, array<string, mixed>> */
    public array $albums = [];

    /** @var array<string, array<string, array<string, mixed>>> */
    public array $terms = ['genre' => [], 'grouping' => [], 'language' => [], 'country' => []];

    /** @var array<int, string> path by station ID */
    public array $stations = [];

    /** @var array<int, array<string, mixed>> path by playlist ID, and the songs of the website's own ones */
    public array $playlists = [];

    /**
     * @param iterable<array<string, mixed>> $songs rows of the songs table, in order of arrival
     * @param array<string, string> $countries country by artist key
     * @param array<string, array<string, string>> $members names by key of the artists in each joint credit
     * @param array<string, int> $discogsYears original year by album key, used when no tag has it
     */
    public function __construct(
        iterable $songs,
        private readonly Terms $names,
        private readonly UrlMap $urls,
        private readonly array $countries = [],
        private readonly array $members = [],
        private readonly array $discogsYears = [],
    ) {
        foreach ($songs as $song) {
            $this->songs[$song['id']] = $this->song($song);
        }
        $this->group();
        $this->addresses();
        $this->countries();
        foreach (array_keys($this->terms) as $kind) {
            $this->terms($kind);
        }
        $this->dates();
    }

    /** Decades run from 1961 to 1970, which is "1960s". */
    public static function decade(?int $year): ?string
    {
        return $year ? intdiv($year - 1, 10) * 10 . 's' : null;
    }

    /** @param list<array<string, mixed>> $stations */
    public function addStations(array $stations): void
    {
        $this->stations = self::placeStations($stations, $this->urls);
    }

    /**
     * The addresses of the stations need nothing of the songs.
     *
     * @param list<array<string, mixed>> $stations
     * @return array<int, string> path by ID of the ones that are shown
     */
    public static function placeStations(array $stations, UrlMap $urls): array
    {
        $paths = [];
        foreach ($stations as $station) {
            if ($station['enabled']) {
                $paths[$station['id']] = $urls->assign(
                    self::STATION . $station['uid'],
                    ['radio'],
                    Text::slug($station['name']),
                    ['title' => $station['name']]
                );
            }
        }
        return $paths;
    }

    /** @param list<array<string, mixed>> $playlists */
    public function addPlaylists(array $playlists): void
    {
        $known = array_column($playlists, 'id', 'uid');
        $children = [];
        foreach ($playlists as $playlist) {
            $parent = $playlist['parent_uid'] ?? '';
            $children[isset($known[$parent]) ? $parent : ''][] = $playlist;
        }
        $this->playlistFolder($children, '', ['playlist']);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function song(array $row): array
    {
        $row['artist'] = $this->names->name('artist', $row['artist_tag']);
        $row['album_artist'] = $this->names->name('artist', $row['album_artist_tag']);
        $row['album'] = $this->names->name('album', $row['album_tag']);
        $row['artist_key'] = Text::artistKey($row['artist']);
        $row['album_artist_key'] = Text::artistKey($row['album_artist']);
        $row['album_key'] = Text::albumKey($row['album_artist'], $row['album']);
        $row['title_key'] = $row['album_artist_key'] . "\x1f" . Text::fold($row['title']);
        $row['sort'] = Text::sortKey($row['title']);
        $row['terms'] = ['country' => []];
        foreach (['genre', 'grouping', 'language'] as $kind) {
            $row['terms'][$kind] = $this->names->split($kind, $row[$kind . '_tag']);
        }
        return $row;
    }

    private function group(): void
    {
        $names = $titles = $tracks = [];
        foreach ($this->sorted($this->songs, static fn (array $s): array => [$s['added_at'] ?? 0]) as $song) {
            foreach (['album_artist', 'artist'] as $role) {
                $count = &$names[$song[$role . '_key']][$song[$role]];
                $count = ($count ?? 0) + 1;
                unset($count);
            }
            $count = &$titles[$song['album_key']][$song['album']];
            $count = ($count ?? 0) + 1;
            unset($count);
            $tracks[$song['album_key']][] = $song;
        }
        foreach ($this->members as $joint => $members) {
            foreach (isset($names[$joint]) ? $members : [] as $key => $name) {
                $names[$key] ??= [$name => 0];
            }
        }
        foreach ($names as $key => $spellings) {
            uksort($spellings, static fn ($a, $b): int => $spellings[$b] <=> $spellings[$a]
                ?: strcmp((string) $b, (string) $a));
            $name = (string) array_key_first($spellings);
            $this->artists[$key] = [
                'key' => (string) $key,
                'name' => $name,
                'sort' => Text::sortKey($name),
                'spellings' => array_map(strval(...), array_keys($spellings)),
                'is_various' => (int) ((string) $key === Text::artistKey(self::VARIOUS)),
            ];
        }
        foreach ($tracks as $key => $songs) {
            $this->albums[$key] = $this->album((string) $key, self::mostUsed($titles[$key]), $songs);
        }
    }

    /**
     * @param list<array<string, mixed>> $songs
     * @return array<string, mixed>
     */
    private function album(string $key, string $title, array $songs): array
    {
        $songs = $this->sorted($songs, static fn (array $s): array => [
            $s['disc'] ?: 1, $s['track'] ?: 999, $s['sort'],
        ]);
        $first = static function (string $field) use ($songs): string|int|null {
            foreach ($songs as $song) {
                if ($song[$field]) {
                    return $song[$field];
                }
            }
            return null;
        };
        $artist = $this->artists[$songs[0]['album_artist_key']];
        $years = array_filter(array_column($songs, 'year'));
        $cover = array_filter($songs, static fn (array $s): bool => (bool) $s['has_cover']);
        return [
            'key' => $key,
            'artist_key' => $artist['key'],
            'title' => $title,
            'sort' => Text::sortKey($title),
            'year' => match (true) {
                !$years => null,
                (bool) $artist['is_various'] => max($years),
                default => (int) self::mostUsed(array_count_values($years)),
            },
            'original_year' => $first('original_year') ?? $this->discogsYears[$key] ?? null,
            'label' => $first('label'),
            'catalog_number' => $first('catalog_number'),
            'release_country' => $first('release_country'),
            'copyright' => $first('copyright'),
            'added_at' => max(array_map(static fn (array $s): int => $s['added_at'] ?? 0, $songs)) ?: null,
            'loved' => (int) (max(array_column($songs, 'album_loved')) > 0),
            'compilation' => (int) ($artist['is_various'] || max(array_column($songs, 'compilation')) > 0),
            'cover_song_id' => $cover ? reset($cover)['id'] : null,
        ];
    }

    private function addresses(): void
    {
        foreach ($this->sorted($this->artists, static fn (array $a): array => [$a['sort']]) as $artist) {
            // The key of a known spelling is used again, so the address survives when spellings are unified.
            $keys = array_map(
                static fn (string $name): string => 'artist:' . Text::fold($name),
                [$artist['name'], ...$this->sorted($artist['spellings'], static fn (string $n): array => [$n])]
            );
            $known = array_values(array_filter($keys, $this->urls->has(...)));
            $key = $known[0] ?? $keys[0];
            [$folder, $slug] = $artist['is_various'] ? self::COMPILATIONS : ['artist', Text::slug($artist['name'])];
            $path = $this->urls->assign($key, [$folder], $slug, ['title' => $artist['name']]);
            foreach ($known as $other) {
                $this->urls->merge($other, $key);
            }
            $this->artists[$artist['key']]['path'] = $path;
        }
        foreach ($this->albums as $key => $album) {
            $artist = $this->artists[$album['artist_key']];
            $this->albums[$key]['path'] = $this->urls->assign(
                'album:' . $key,
                ['album', self::folder($artist)],
                Text::slug($album['title']),
                ['title' => $album['title'], 'artist' => $artist['name']]
            );
        }
        // The version of a song that arrived first keeps the clean address.
        $versions = [];
        $byArrival = static fn (array $s): array => [$s['added_at'] ?? PHP_INT_MAX, $s['persistent_id'] ?? $s['uid']];
        foreach ($this->sorted($this->songs, $byArrival) as $song) {
            $versions[$song['title_key']][] = $song['id'];
        }
        foreach (array_merge(...array_values($versions)) as $id) {
            $song = $this->songs[$id];
            $artist = $this->artists[$song['album_artist_key']];
            $slug = Text::slug($song['title']);
            $this->songs[$id]['path'] = $this->urls->assign(
                'song:' . $song['uid'],
                ['song', self::folder($artist)],
                $slug,
                ['title' => $song['title'], 'artist' => $artist['name'], 'parent' => $artist['path']],
                [$slug . '-' . self::lastPart($this->albums[$song['album_key']]['path'])]
            );
        }
    }

    /** A song has the country of its artist. The one of the artist of its album says nothing of it. */
    private function countries(): void
    {
        foreach ($this->artists as $key => $artist) {
            $country = $this->countries[$key] ?? null;
            foreach (array_keys($this->members[$key] ?? []) as $member) {
                $country ??= $this->countries[$member] ?? null;
            }
            $this->artists[$key]['country'] = $artist['is_various'] ? null : $country;
        }
        foreach (array_keys($this->songs) as $id) {
            $song = $this->songs[$id];
            $country = $this->artists[$song['artist_key']]['country'];
            $this->songs[$id]['terms']['country'] = $country === null ? [] : [$country];
        }
    }

    private function terms(string $kind): void
    {
        $names = [];
        foreach ($this->songs as $song) {
            foreach ($song['terms'][$kind] as $name) {
                $key = Text::fold($name);
                $names[$key][$name] = ($names[$key][$name] ?? 0) + 1;
            }
        }
        // An artist can have a country and no song of its own, as the one of an album with songs by others.
        foreach ($kind === 'country' ? array_filter(array_column($this->artists, 'country')) : [] as $name) {
            $names[Text::fold($name)][$name] ??= 0;
        }
        foreach ($names as $key => $spellings) {
            $name = self::mostUsed($spellings);
            $this->terms[$kind][$key] = [
                'kind' => $kind,
                'key' => (string) $key,
                'name' => $name,
                'sort' => Text::sortKey($name),
                'path' => $this->urls->assign("$kind:$key", [$kind], Text::slug($name), ['title' => $name]),
                'spellings' => array_map(strval(...), array_keys($spellings)),
            ];
        }
    }

    private function dates(): void
    {
        foreach (array_unique(array_filter(array_column($this->songs, 'year'))) as $year) {
            $decade = (string) self::decade($year);
            $this->urls->assign("decade:$decade", ['date'], $decade, ['title' => $decade]);
            $this->urls->assign("year:$year", ['date', $decade], (string) $year, ['title' => (string) $year]);
        }
    }

    /**
     * @param array<string, list<array<string, mixed>>> $children
     * @param list<string> $folders
     */
    private function playlistFolder(array $children, string $parent, array $folders): void
    {
        // Folders go first, so that they keep the clean address.
        $order = static fn (array $p): array => [$p['kind'] === 'folder' ? 0 : 1, Text::sortKey($p['name'])];
        foreach ($this->sorted($children[$parent] ?? [], $order) as $playlist) {
            $path = $this->urls->assign(
                'playlist:' . $playlist['uid'],
                $folders,
                Text::slug($playlist['name']),
                ['title' => $playlist['name']]
            );
            $this->playlists[$playlist['id']] = ['path' => $path];
            if ($playlist['kind'] === 'folder') {
                $this->playlistFolder($children, $playlist['uid'], [...$folders, self::lastPart($path)]);
            } elseif ($playlist['kind'] === 'web') {
                $rules = json_decode($playlist['rules'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
                $this->playlists[$playlist['id']]['songs'] = SmartPlaylist::songs($rules, $this->songs);
            }
        }
    }

    /** Folder of the albums and the songs of an artist. @param array<string, mixed> $artist */
    private static function folder(array $artist): string
    {
        return $artist['is_various'] ? Text::slug($artist['name']) : self::lastPart($artist['path']);
    }

    private static function lastPart(string $path): string
    {
        $path = rtrim($path, '/');
        return substr($path, (int) strrpos($path, '/') + 1);
    }

    /** @param array<string|int, int> $counts the first one wins a tie */
    private static function mostUsed(array $counts): string
    {
        return (string) array_search(max($counts), $counts, true);
    }

    /**
     * @template T
     * @param array<T> $items
     * @param callable(T): list<string|int> $order
     * @return list<T>
     */
    private function sorted(array $items, callable $order): array
    {
        $keys = array_map($order, $items);
        uasort($keys, SmartPlaylist::compare(...));
        return array_values(array_map(static fn ($k) => $items[$k], array_keys($keys)));
    }
}
