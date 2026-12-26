<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

use MusicLibrary\I18n\Languages;
use MusicLibrary\I18n\Names;
use MusicLibrary\I18n\Translator;
use MusicLibrary\Sync\LibraryBuilder;

/** What the pages of the library have: songs with their lyrics, albums, artists with their biography, and the rest. */
final class LibrarySource implements SearchSource
{
    /** Tags of the songs that their pages show, by the field that names them. */
    private const SONG_FIELDS = [
        'composer', 'lyricist', 'conductor', 'remixer', 'work', 'label', 'catalog_number', 'isrc', 'copyright',
    ];

    /** @var array<int, array{0: string, 1: string, 2: string}> detail of each term */
    private array $terms = [];

    /** @var array<string, string> every name of each decade */
    private array $decades = [];

    public function entries(Db $db): iterable
    {
        yield from $this->terms($db);
        yield from $this->dates($db);
        yield from $this->artists($db);
        yield from $this->albums($db);
        yield from $this->songs($db);
        yield from $this->playlists($db);
        yield from $this->stations($db);
    }

    /** @return iterable<SearchEntry> */
    private function terms(Db $db): iterable
    {
        foreach ($db->rows('SELECT id, kind, name, songs FROM terms') as $row) {
            // Countries and languages are found by their name in every language of the interface.
            $names = in_array($row['kind'], ['country', 'language'], true)
                ? Names::everywhere($row['kind'], $row['name'])
                : [$row['name']];
            $this->terms[$row['id']] = [$row['kind'], $row['name'], implode(' / ', $names)];
            yield new SearchEntry($row['kind'], $row['id'], $names, popularity: $row['songs']);
        }
    }

    /** @return iterable<SearchEntry> years, and decades by the ways of naming them in every language */
    private function dates(Db $db): iterable
    {
        $years = $db->pairs(
            'SELECT year, COUNT(*) FROM songs WHERE path IS NOT NULL AND year > 0 GROUP BY year ORDER BY year'
        );
        $decades = [];
        foreach ($years as $year => $songs) {
            yield new SearchEntry('year', $year, [(string) $year], popularity: $songs);
            $decade = (int) LibraryBuilder::decade($year);
            $decades[$decade] = ($decades[$decade] ?? 0) + $songs;
        }
        $texts = array_map(static fn (string $l): Translator => new Translator($l), array_keys(Languages::ALL));
        foreach ($decades as $decade => $songs) {
            $numbers = $decade < 2000 ? [(string) $decade, substr((string) $decade, 2)] : [(string) $decade];
            $names = [];
            foreach ($numbers as $number) {
                $names[] = "{$number}s";
                foreach ($texts as $text) {
                    array_push($names, $text->decade("{$number}s"), $text->t('search.decade', ['n' => $number]));
                }
            }
            $names = array_values(array_unique($names));
            $this->decades["{$decade}s"] = implode(' / ', $names);
            yield new SearchEntry('decade', $decade, $names, popularity: $songs);
        }
    }

    /** @return iterable<SearchEntry> */
    private function artists(Db $db): iterable
    {
        $variants = [];
        foreach ($db->rows("SELECT canonical, variant FROM aliases WHERE kind = 'artist'") as $row) {
            $variants[$row['canonical']][] = $row['variant'];
        }
        $rows = $db->each('SELECT id, name, plays, country_id, discogs FROM artists WHERE path IS NOT NULL');
        foreach ($rows as $row) {
            $discogs = self::decode($row['discogs']);
            $details = isset($this->terms[$row['country_id'] ?? 0]) ? [$this->terms[$row['country_id']]] : [];
            foreach (['real_name' => 'realname', 'members' => 'members', 'groups' => 'groups', 'aliases' => 'aliases'] as $field => $name) {
                $details[] = [$field, implode(', ', (array) ($discogs[$name] ?? []))];
            }
            yield new SearchEntry(
                'artist',
                $row['id'],
                array_values(array_unique([$row['name'], ...$variants[$row['name']] ?? []])),
                details: $details,
                text: $discogs['profile'] ?? '',
                popularity: $row['plays']
            );
        }
    }

    /** @return iterable<SearchEntry> */
    private function albums(Db $db): iterable
    {
        $rows = $db->each(
            'SELECT b.id, b.title, a.name AS artist, b.year, b.label, b.catalog_number, b.copyright, b.discogs, b.plays,
                 (SELECT GROUP_CONCAT(DISTINCT l.term_id) FROM songs s JOIN song_terms l ON l.song_id = s.id
                  WHERE s.album_id = b.id AND s.path IS NOT NULL) AS terms
             FROM albums b JOIN artists a ON a.id = b.artist_id WHERE b.path IS NOT NULL'
        );
        foreach ($rows as $row) {
            $discogs = self::decode($row['discogs']);
            $credits = array_map(
                static fn (array $credit): string => "$credit[0]: " . implode(', ', $credit[1]),
                $discogs['credits'] ?? []
            );
            yield new SearchEntry('album', $row['id'], [$row['title']], [$row['artist']], [
                ...$this->details($row['terms'], $row['year']),
                ['label', $discogs['label'] ?? $row['label'] ?? ''],
                ['catalog_number', $discogs['catalog_number'] ?? $row['catalog_number'] ?? ''],
                ['copyright', $row['copyright'] ?? ''],
                ['format', $discogs['format'] ?? ''],
                ['styles', implode(', ', $discogs['styles'] ?? [])],
                ['credits', implode('. ', $credits)],
            ], $discogs['notes'] ?? '', $row['plays']);
        }
    }

    /** @return iterable<SearchEntry> */
    private function songs(Db $db): iterable
    {
        $rows = $db->each(
            'SELECT s.id, s.title, a.name AS artist, b.title AS album, o.name AS album_artist, s.year, s.plays,
                 s.lyrics, s.comments, s.' . implode(', s.', self::SONG_FIELDS) . ',
                 (SELECT GROUP_CONCAT(l.term_id) FROM song_terms l WHERE l.song_id = s.id) AS terms
             FROM songs s JOIN artists a ON a.id = s.artist_id JOIN albums b ON b.id = s.album_id
             JOIN artists o ON o.id = b.artist_id WHERE s.path IS NOT NULL'
        );
        foreach ($rows as $row) {
            $details = $this->details($row['terms'], $row['year']);
            foreach (self::SONG_FIELDS as $field) {
                $details[] = [$field, $row[$field] ?? ''];
            }
            $details[] = ['comments', $row['comments'] ?? ''];
            $related = array_values(array_unique([$row['artist'], $row['album'], $row['album_artist']]));
            yield new SearchEntry('song', $row['id'], [$row['title']], $related, $details, $row['lyrics'] ?? '', $row['plays']);
        }
    }

    /** @return iterable<SearchEntry> */
    private function playlists(Db $db): iterable
    {
        $rows = $db->each(
            "SELECT p.id, p.name, COALESCE(p.own_description, p.description, '') AS description,
                 (SELECT COUNT(*) FROM playlist_items i WHERE i.playlist_id = p.id) AS items
             FROM playlists p WHERE p.path IS NOT NULL AND p.kind <> 'folder'"
        );
        foreach ($rows as $row) {
            yield new SearchEntry('playlist', $row['id'], [$row['name']], text: $row['description'], popularity: $row['items']);
        }
    }

    /** @return iterable<SearchEntry> */
    private function stations(Db $db): iterable
    {
        foreach ($db->each('SELECT * FROM stations WHERE path IS NOT NULL AND enabled = 1') as $row) {
            $details = [];
            foreach (['genre', 'city'] as $field) {
                $details[] = [$field, $row[$field] ?? ''];
            }
            foreach (['country', 'language'] as $kind) {
                $name = $row[$kind] ?? '';
                $details[] = [$kind, $name, $name === '' ? '' : implode(' / ', Names::everywhere($kind, $name))];
            }
            yield new SearchEntry('radio', $row['id'], [$row['name']], details: $details, text: $row['description'] ?? '');
        }
    }

    /**
     * @param string|null $terms IDs separated by commas
     * @return list<array{0: string, 1: string, 2?: string}>
     */
    private function details(?string $terms, ?int $year): array
    {
        $details = array_map(
            fn (string $id): array => $this->terms[(int) $id],
            $terms === null ? [] : explode(',', $terms)
        );
        if ($year) {
            $decade = (string) LibraryBuilder::decade($year);
            array_push($details, ['year', (string) $year], ['decade', $decade, $this->decades[$decade] ?? $decade]);
        }
        return $details;
    }

    /** @return array<string, mixed> */
    private static function decode(?string $json): array
    {
        return $json === null ? [] : json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }
}
