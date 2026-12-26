<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use InvalidArgumentException;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\HistoryStore;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\SearchStore;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Storage\UrlStore;

/**
 * Loads an import package (docs/import-format.md) into the database.
 * Everything happens in one transaction: a package with an error changes nothing.
 */
final class Importer
{
    /** Settings that say that a list is written in the panel now, and imports leave it alone. */
    public const OWN_ALIASES = 'names.own_aliases';
    public const OWN_CREDITS = 'names.own_credits';

    /** Setting with the order of the stations of the panel, and settings with the IDs of what it deleted. */
    public const STATION_ORDER = 'radios.order';
    public const DELETED_STATIONS = 'radios.deleted';
    public const DELETED_PLAYLISTS = 'playlists.deleted';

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
     * @param bool $replace whether the changes of the panel are lost
     * @return array<string, int> totals of the library
     */
    public function import(string $folder, bool $replace = false): array
    {
        if (!is_dir($folder)) {
            throw new InvalidArgumentException("Folder not found: $folder");
        }
        $package = new Package($folder);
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
            $this->rebuild();
            $this->settings->set('library.updated_at', time());
        });
        return $this->library->totals();
    }

    /** Works everything out again from the songs that are already in the database. */
    public function rebuild(): void
    {
        $this->db->transaction(function (): void {
            $urls = new UrlMap($this->urls->load());
            $build = new LibraryBuilder(
                $this->library->songs(),
                new Terms($this->library->aliases()),
                $urls,
                $this->library->countries(),
                $this->library->credits(),
                $this->library->discogsYears(),
            );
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
        });
    }

    private function aliases(Package $package): void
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

    private function songs(Package $package): void
    {
        if (!$package->has('songs')) {
            return;
        }
        $count = $this->library->replaceSongs($this->songRows($package), time());
        if ($count === 0) {
            throw new InvalidArgumentException('songs.jsonl is empty: the library would be left without songs.');
        }
    }

    /** @return iterable<array<string, scalar|null>> */
    private function songRows(Package $package): iterable
    {
        $names = [
            'id' => 'uid', 'artist' => 'artist_tag', 'album_artist' => 'album_artist_tag', 'album' => 'album_tag',
            'genre' => 'genre_tag', 'grouping' => 'grouping_tag', 'language' => 'language_tag',
        ];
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
            foreach (['has_cover', 'play_count', 'skip_count', 'loved', 'album_loved'] as $field) {
                $defaults[$field] = 0;
            }
            yield array_merge($defaults, $row);
        }
    }

    private function artists(Package $package): void
    {
        foreach ($package->records('artists') as $record) {
            $row = $this->artistRow($record['name']);
            foreach (['country', 'country_source', 'musicbrainz_id'] as $field) {
                if (array_key_exists($field, $record)) {
                    $row[$field] = $record[$field];
                }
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

    private function albums(Package $package): void
    {
        $names = new Terms($this->library->aliases());
        foreach ($package->records('albums') as $record) {
            $title = $names->name('album', $record['title']);
            $key = Text::albumKey($names->name('artist', $record['artist']), $title);
            $row = ['key' => $key, 'title' => $title, 'sort' => Text::sortKey($title)];
            if (array_key_exists('discogs_status', $record)) {
                $row['found_status'] = $record['discogs_status'];
            }
            $found = self::json($record, ['discogs']);
            $this->library->saveAlbum($row + ($found ? ['found' => $found['discogs']] : []));
            foreach ($record['links'] ?? [] as $service => $link) {
                $this->library->saveAlbumLink($key, $service, self::link($link));
            }
        }
        $this->library->applyDiscogs();
        foreach ($package->records('discogs-masters') as $record) {
            $this->library->saveDiscogsMaster([
                'id' => $record['id'], 'title' => $record['title'], 'artist' => $record['artist'],
                'year' => $record['year'] ?? null,
            ] + self::json($record + ['genres' => [], 'styles' => []], ['genres', 'styles']));
        }
        foreach ($package->records('song-links') as $record) {
            $this->library->saveSongLink($record['song'], $record['service'], self::link($record));
        }
    }

    private function stations(Package $package): void
    {
        if (!$package->has('stations')) {
            return;
        }
        $fields = ['name', 'stream', 'website', 'genre', 'city', 'country', 'language', 'description', 'image'];
        $stations = [];
        $deleted = $this->settings->get(self::DELETED_STATIONS, []);
        foreach ($package->records('stations') as $record) {
            if (in_array($record['id'], $deleted, true)) {
                continue;
            }
            $station = ['uid' => $record['id'], 'enabled' => (int) ($record['enabled'] ?? true)];
            foreach ($fields as $field) {
                $station[$field] = $record[$field] ?? null;
            }
            $stations[] = $station;
        }
        $this->library->replaceStations($stations, $this->settings->get(self::STATION_ORDER, []));
    }

    private function playlists(Package $package): void
    {
        if (!$package->has('playlists')) {
            return;
        }
        $playlists = $items = [];
        $deleted = $this->settings->get(self::DELETED_PLAYLISTS, []);
        foreach ($package->records('playlists') as $record) {
            if (in_array($record['id'], $deleted, true)) {
                continue;
            }
            $playlists[] = [
                'uid' => $record['id'],
                'parent_uid' => $record['parent'] ?? null,
                'kind' => $record['kind'],
                'name' => $record['name'],
                'sort' => Text::sortKey($record['name']),
                'description' => $record['description'] ?? null,
            ] + self::json($record + ['rules' => null], ['rules']);
            $items[$record['id']] = $record['items'] ?? [];
        }
        $this->library->replacePlaylists($playlists, $items);
    }

    /** Addresses from an earlier website, so that all of them keep working. */
    private function addresses(Package $package): void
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
