<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use InvalidArgumentException;
use MusicLibrary\I18n\Names;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\DiscogsStore;
use MusicLibrary\Storage\HistoryStore;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Storage\PlayerStore;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Storage\SearchStore;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Storage\UrlStore;

/**
 * Loads what an importer reads (docs/import-format.md), or the changes that the agent sends, into the database.
 * Everything happens in one transaction: with an error, nothing changes.
 */
final class Importer
{
    /** Settings that say that a list is written in the panel now, and imports leave it alone. */
    public const OWN_ALIASES = 'names.own_aliases';
    public const OWN_CREDITS = 'names.own_credits';

    /** Settings with the IDs of what the panel deleted. */
    public const DELETED_STATIONS = 'radios.deleted';
    public const DELETED_PLAYLISTS = 'playlists.deleted';

    /** What update() works out again. */
    public const ALL = 'all';
    public const STATIONS = 'stations';
    public const NOTHING = 'nothing';

    /** Secondary data of the artists, as it goes in the database. */
    private const ARTIST_FIELDS = [
        'country', 'country_source', 'musicbrainz_id', 'country_checked_at', 'photo_checked_at',
    ];

    private readonly LibraryStore $library;
    private readonly HistoryStore $history;
    private readonly UrlStore $urls;
    private readonly SettingsStore $settings;

    public function __construct(private readonly Db $db)
    {
        $this->library = new LibraryStore($db);
        $this->history = new HistoryStore($db);
        $this->urls = new UrlStore($db);
        $this->settings = new SettingsStore($db);
    }

    /**
     * @param string|Source $source what to import, or the path of a folder or file that one of the importers reads
     * @param bool $replace whether the changes of the panel are lost
     * @return array<string, int> totals of the library
     */
    public function import(string|Source $source, bool $replace = false): array
    {
        $package = is_string($source) ? Sources::open($source) : $source;
        $this->db->transaction(function () use ($package, $replace): void {
            if ($replace) {
                $this->library->forgetEdits();
            }
            foreach ($package->records('settings') as $record) {
                $this->settings->set($record['name'], $record['value']);
            }
            $this->aliases($package);
            $this->songs($package);
            $this->artists($package);
            $this->albums($package);
            $this->stations($package);
            $this->playlists($package);
            $this->addresses($package);
            $this->plays($package);
            $this->stationTime($package);
            $this->rebuild();
            $this->settings->set('library.updated_at', time());
            (new AgentStore($this->db))->newRevision();
        });
        return $this->library->totals();
    }

    /**
     * Loads only what has changed: a record that is not in the source stays as it was.
     *
     * @param array<string, list<string>> $removed IDs of what left the library: songs, playlists and stations
     * @param string $rebuild what has to be worked out again: ALL, STATIONS or NOTHING, as with the links of songs
     */
    public function update(Source $changes, array $removed = [], string $rebuild = self::ALL): void
    {
        $this->db->transaction(function () use ($changes, $removed, $rebuild): void {
            foreach ($this->songRows($changes) as $song) {
                $this->library->saveSong($song);
            }
            $this->library->removeSongs($removed['songs'] ?? [], time());
            if ($this->library->isEmpty()) {
                throw new InvalidArgumentException('The library would be left without songs.');
            }
            $this->artists($changes);
            $this->albums($changes);
            $orders = new OrderStore($this->db);
            foreach ($changes->records('stations') as $record) {
                $this->library->updateStation($record['id'], self::stationRow($record), $record['sent'] ?? null);
                $this->library->countStation($record['id'], $record);
                if (!$orders->isLoving($record['id'])) {
                    $this->library->loveStation($record['id'], $record);
                }
            }
            $this->library->removeStations($removed['stations'] ?? []);
            [$playlists, $items] = $this->playlistRows($changes);
            $this->library->updatePlaylists($playlists, $items);
            $this->library->removePlaylists($removed['playlists'] ?? []);
            $this->plays($changes);
            $this->stationTime($changes);
            if ($rebuild === self::ALL && $this->settings->get(Genres::AUTOMATIC)) {
                (new Genres($this->db))->correct(time());
            }
            match ($rebuild) {
                self::ALL => $this->rebuild(),
                self::STATIONS => $this->rebuildStations(),
                self::NOTHING => null,
            };
            $this->settings->set('library.updated_at', time());
        });
    }

    /** The addresses of the stations and what the search finds of them, which is all that depends on them. */
    public function rebuildStations(): void
    {
        $this->db->transaction(function (): void {
            $urls = new UrlMap($this->urls->load());
            $this->library->placeStations(LibraryBuilder::placeStations($this->library->stations(), $urls));
            $this->urls->replace($urls->pages(LibraryBuilder::STATION));
            (new SearchIndex($this->db))->refresh('library');
        });
    }

    /** Works everything out again from the songs that are already in the database. */
    public function rebuild(): void
    {
        $this->db->transaction(function (): void {
            (new DiscogsStore($this->db))->chooseOldest();
            $urls = new UrlMap($this->urls->load());
            $paths = $this->library->artistPaths();
            $countries = $this->library->countries();
            $build = new LibraryBuilder(
                $this->library->songs(),
                new Terms($this->library->aliases()),
                $urls,
                $countries,
                $this->library->credits(),
                $this->library->discogsYears(),
            );
            $renamed = $this->library->followNames($build->songs);
            foreach ($renamed['albums'] as $old => $new) {
                $urls->merge("album:$old", "album:$new");
            }
            foreach ($renamed['artists'] as $old => $new) {
                $urls->mergePath($paths[$old] ?? '', $build->artists[$new]['path']);
            }
            $build->addStations($this->library->stations());
            $build->addPlaylists($this->library->playlists());
            $this->library->saveBuild(
                $build->terms,
                $build->artists,
                $build->albums,
                $build->songs,
                $build->stations,
                $build->playlists
            );
            $this->urls->replace($urls->pages());
            $matcher = new SongMatcher(array_map(
                static fn (array $s): array => [
                    'id' => $s['id'],
                    'title' => $s['title'],
                    'artist' => $s['artist'],
                    'album_artist' => $s['album_artist'],
                    'album' => $build->albums[$s['album_key']]['title'],
                    'added_at' => $s['added_at'],
                ],
                $build->songs
            ));
            $this->history->match($matcher->find(...));
            $this->library->summarise();
            (new SearchStore($this->db))->fill();
            (new SearchIndex($this->db))->fill();
            // The country was looked for by the name. Now the artist has it with the new one.
            $names = array_flip($renamed['artists']);
            if (array_intersect_key($this->library->countries(), $names) != array_intersect_key($countries, $names)) {
                $this->rebuild();
            }
        });
    }

    private function plays(Source $package): void
    {
        foreach ($package->records('plays') as $r) {
            $this->history->addPlay(
                $r['at'],
                $r['artist'],
                $r['title'],
                $r['album'] ?? '',
                $r['source'],
                $r['song'] ?? ''
            );
        }
        foreach ($package->records('loved') as $r) {
            $key = Text::albumKey($r['artist'], $r['title']);
            $this->history->addLoved($key, $r['artist'], $r['title'], $r['at'] ?? null);
        }
    }

    private function aliases(Source $package): void
    {
        if (!$package->has('aliases') || $this->settings->get(self::OWN_ALIASES)) {
            return;
        }
        $aliases = [];
        foreach ($package->records('aliases') as $record) {
            foreach ([$record['name'], ...$record['variants']] as $variant) {
                $aliases[] = [
                    'kind' => $record['kind'],
                    'key' => Text::fold($variant),
                    'variant' => $variant,
                    'canonical' => $record['name'],
                ];
            }
        }
        $this->library->replaceAliases($aliases);
    }

    private function songs(Source $package): void
    {
        if (!$package->has('songs')) {
            return;
        }
        $count = $this->library->replaceSongs($this->songRows($package), time());
        if ($count === 0) {
            throw new InvalidArgumentException('There are no songs: the library would be left without songs.');
        }
    }

    /** @return iterable<array<string, scalar|null>> */
    private function songRows(Source $package): iterable
    {
        $names = [
            'id' => 'uid', 'artist' => 'artist_tag', 'album_artist' => 'album_artist_tag', 'album' => 'album_tag',
            'genre' => 'genre_tag', 'grouping' => 'grouping_tag', 'language' => 'language_tag',
        ];
        $corrected = (new OrderStore($this->db))->pending('song');
        $player = new PlayerStore($this->db);
        foreach ($package->records('songs') as $record) {
            foreach (['id', 'title', 'artist', 'album_artist', 'album'] as $field) {
                if (($record[$field] ?? '') === '') {
                    throw new InvalidArgumentException("A song has no $field: " . json_encode($record));
                }
            }
            $row = [];
            foreach ($record as $field => $value) {
                $row[$names[$field] ?? $field] = is_bool($value) ? (int) $value : $value;
            }
            $unknown = array_diff(array_keys($row), LibraryStore::SONG_FIELDS);
            if ($unknown) {
                throw new InvalidArgumentException('Unknown song field: ' . implode(', ', $unknown));
            }
            // Fields that are missing are empty in the file: an old value must not stay.
            $defaults = array_fill_keys(LibraryStore::SONG_FIELDS, null);
            foreach (['has_cover', 'play_count', 'skip_count', 'loved', 'album_loved', 'compilation'] as $field) {
                $defaults[$field] = 0;
            }
            // What was corrected in the panel stays until the file has it.
            yield array_merge($defaults, $player->complete('song', $row['uid'], $row), $corrected[$row['uid']] ?? []);
        }
    }

    private function artists(Source $package): void
    {
        foreach ($package->records('artists') as $record) {
            $row = $this->artistRow($record['name']);
            foreach (self::ARTIST_FIELDS as $field) {
                if (array_key_exists($field, $record)) {
                    $row[$field] = $record[$field];
                }
            }
            if (isset($record['country_code'])) {
                $row['country'] = Names::country($record['country_code']);
            }
            $this->library->saveArtist($row + self::json($record, ['discogs', 'photo']));
        }
        if ($package->has('credits') && !$this->settings->get(self::OWN_CREDITS)) {
            $credits = [];
            foreach ($package->records('credits') as $record) {
                foreach ([$record['name'], ...$record['members']] as $name) {
                    $this->library->saveArtist($this->artistRow($name));
                }
                $credits[Text::artistKey($record['name'])] = array_map(Text::artistKey(...), $record['members']);
            }
            $this->library->replaceCredits($credits);
        }
    }

    /** @return array<string, string> */
    private function artistRow(string $name): array
    {
        return ['key' => Text::artistKey($name), 'name' => $name, 'sort' => Text::sortKey($name)];
    }

    private function albums(Source $package): void
    {
        $names = new Terms($this->library->aliases());
        foreach ($package->records('albums') as $record) {
            $title = $names->name('album', $record['title']);
            $key = Text::albumKey($names->name('artist', $record['artist']), $title);
            $row = ['key' => $key, 'title' => $title, 'sort' => Text::sortKey($title)];
            // The reading without the releases does not know the records that only they gave.
            if (in_array($record['discogs_status'] ?? null, ['none', 'review'], true) && $this->library->hasRelease($key)) {
                unset($record['discogs_status'], $record['discogs']);
            }
            if (array_key_exists('discogs_status', $record)) {
                $row['found_status'] = $record['discogs_status'];
            }
            if (isset($record['discogs'])) {
                $record['discogs'] = $this->library->completeDiscogs($key, $record['discogs']);
            }
            $found = self::json($record, ['discogs', 'chosen']);
            if (isset($found['chosen'])) {
                $this->library->completeChoice($key, $found['chosen']);
            }
            $this->library->saveAlbum($row + (array_key_exists('discogs', $found) ? ['found' => $found['discogs']] : []));
            foreach ($record['links'] ?? [] as $service => $link) {
                $this->library->saveAlbumLink($key, $service, self::link($link));
            }
        }
        foreach ($package->records('discogs-masters') as $record) {
            $this->library->saveDiscogsMaster([
                'id' => $record['id'], 'title' => $record['title'], 'artist' => $record['artist'],
                'year' => $record['year'] ?? null,
            ] + self::json($record + ['genres' => [], 'styles' => []], ['genres', 'styles']));
        }
        $this->library->applyDiscogs();
        foreach ($package->records('song-links') as $record) {
            $this->library->saveSongLink($record['song'], $record['service'], self::link($record));
        }
    }

    private function stations(Source $package): void
    {
        if (!$package->has('stations')) {
            return;
        }
        $stations = [];
        $deleted = $this->settings->get(self::DELETED_STATIONS, []);
        foreach ($package->records('stations') as $record) {
            if (in_array($record['id'], $deleted, true)) {
                continue;
            }
            $stations[] = ['uid' => $record['id']] + self::stationRow($record)
                + array_fill_keys([...LibraryStore::STATION_FIELDS, 'image'], null) + ['enabled' => 1];
        }
        $this->library->replaceStations($stations);
        foreach ($package->records('stations') as $record) {
            $this->library->countStation($record['id'], $record);
            $this->library->loveStation($record['id'], $record);
        }
    }

    private function stationTime(Source $package): void
    {
        foreach ($package->records('station-time') as $r) {
            $this->library->addStationTime($r['station'], $r['stream'] ?? '', $r['at'], $r['seconds']);
        }
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, scalar|null> only the fields that the record has
     */
    private static function stationRow(array $record): array
    {
        $row = array_intersect_key($record, array_flip([...LibraryStore::STATION_FIELDS, 'image', 'enabled']));
        return isset($row['enabled']) ? ['enabled' => (int) $row['enabled']] + $row : $row;
    }

    private function playlists(Source $package): void
    {
        if ($package->has('playlists')) {
            $this->library->replacePlaylists(...$this->playlistRows($package));
        }
    }

    /** @return array{list<array<string, scalar|null>>, array<string, list<string>>} playlists, and their items by ID */
    private function playlistRows(Source $package): array
    {
        $playlists = $items = [];
        $deleted = $this->settings->get(self::DELETED_PLAYLISTS, []);
        $changed = (new OrderStore($this->db))->pending('list');
        foreach ($package->records('playlists') as $record) {
            if (in_array($record['id'], $deleted, true)) {
                continue;
            }
            $playlists[] = ($changed[$record['id']] ?? []) + [
                'uid' => $record['id'],
                'parent_uid' => $record['parent'] ?? null,
                'kind' => $record['kind'],
                'name' => $record['name'],
                'sort' => Text::sortKey($record['name']),
                'description' => $record['description'] ?? null,
                'music_cover' => $record['cover'] ?? null,
                'sent' => $record['sent'] ?? null,
            ] + self::json($record + ['rules' => null], ['rules']);
            $items[$record['id']] = $record['items'] ?? [];
        }
        return [$playlists, $items];
    }

    /** Addresses from an earlier website, so that all of them keep working. */
    private function addresses(Source $package): void
    {
        if (!$package->has('urls')) {
            return;
        }
        $pages = $this->urls->load();
        foreach ($package->records('urls') as $record) {
            $pages[$record['key']] ??= $record + ['wanted' => $record['path'], 'old' => [], 'state' => 'archived'];
        }
        $this->urls->replace($pages);
    }

    /**
     * @param array<string, mixed> $record
     * @param list<string> $fields
     * @return array<string, ?string>
     */
    private static function json(array $record, array $fields): array
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        return array_map(
            static fn (mixed $value): ?string => $value === null ? null : json_encode($value, $flags),
            array_intersect_key($record, array_flip($fields))
        );
    }

    /**
     * @param array<string, mixed> $link
     * @return array{url: ?string, score: ?float, checked_at: ?int}
     */
    private static function link(array $link): array
    {
        return [
            'url' => $link['url'] ?? null,
            'score' => $link['score'] ?? null,
            'checked_at' => $link['checked_at'] ?? null,
        ];
    }
}
