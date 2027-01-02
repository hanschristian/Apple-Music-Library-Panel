<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\I18n\Cities;
use MusicLibrary\I18n\Names;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Panel\StationLink;
use MusicLibrary\Panel\StreamCheck;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Storage\PanelStore;
use MusicLibrary\Sync\Genres;
use MusicLibrary\Sync\Importer;
use MusicLibrary\Sync\Terms;
use MusicLibrary\Sync\Text;

/** Radio stations: data, logo, and the ones that are not in Music. */
final class Radios extends Section
{
    public const LOGO_SIZE = 300;

    /** Cities that are suggested, or that can be chosen among the ones with the same name. */
    private const MOST_CITIES = 12;

    private ?Cities $cities = null;

    public function show(Request $request): array
    {
        $id = $request->text('id');
        if ($id === '') {
            return [
                'template' => 'radios', 'title' => $this->t('nav.radios'),
                'stations' => array_map(
                    fn (array $s): array => $s + ['place' => $this->place($s)],
                    Text::byName($this->desk->library->stations())
                ),
            ];
        }
        $store = new PanelStore($this->desk->db);
        $station = $id === 'new' ? null : $store->station($id);
        if ($id !== 'new' && $station === null) {
            return ['template' => 'missing', 'title' => $this->t('missing')];
        }
        $isNew = $station === null;
        $station ??= array_fill_keys(LibraryStore::STATION_FIELDS, null)
            + ['uid' => 'new', 'enabled' => 1, 'loved' => 0, 'own_image' => null, 'path' => null, 'imported' => null, 'own' => null];
        if ($isNew && $request->method === 'POST') {
            $station = $this->written($request) + $station;
        }
        $orders = new OrderStore($this->desk->db);
        return [
            'template' => 'radio', 'title' => $isNew ? $this->t('radio.new') : $station['name'], 'station' => $station,
            'isNew' => $isNew, 'isMaking' => !$isNew && $orders->isMaking($id),
            'makingProblem' => $isNew ? null : $orders->makingProblem($id), 'imported' => json_decode($station['imported'] ?? 'null', true) ?? [],
            'genres' => Terms::values($station['genre']), 'place' => $this->place($station),
            'suggested' => [
                'genre' => $this->genres($store), 'country' => $this->desk->countries(), 'language' => $store->terms('language'),
            ],
            'parent' => ['radios/', $this->t('nav.radios')],
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $id = $request->text('id') ?: $request->field('id');
        if ($id === 'new') {
            return $action === 'create' ? $this->create($request) : Outcome::error('form');
        }
        if ($action === 'copy') {
            return $this->copy();
        }
        $store = new PanelStore($this->desk->db);
        $station = $store->station($id);
        if ($station === null) {
            return Outcome::error('form');
        }
        switch ($action) {
            case 'save':
                return $this->save($station, $request);
            case 'test':
                [$key, $values] = StreamCheck::check($station['stream']);
                return $key === 'stream_ok' ? Outcome::done($key) : Outcome::error($key, $values);
            case 'to-music':
                if ($station['imported'] !== null) {
                    return Outcome::error('form');
                }
                (new OrderStore($this->desk->db))->makeStation($id, $station['name'], $this->desk->now);
                return Outcome::done('station_to_music', ['name' => $station['name']]);
            case 'logo':
                $image = $this->desk->pictures->save($request->files['logo'] ?? null, self::LOGO_SIZE);
                if ($image === null) {
                    return Outcome::error('image', field: 'logo');
                }
                $store->updateStation($id, ['own_image' => $image]);
                $this->forgetImage($store, $station['own_image']);
                return Outcome::done();
            case 'logo-remove':
                $store->updateStation($id, ['own_image' => null]);
                $this->forgetImage($store, $station['own_image']);
                return Outcome::done('removed');
            case 'delete':
                if (!self::isDeletable($station)) {
                    return Outcome::error('form');
                }
                $this->desk->db->transaction(function () use ($id): void {
                    $this->desk->library->deleteStation($id);
                    $deleted = $this->desk->settings->get(Importer::DELETED_STATIONS, []);
                    $this->desk->settings->edit(Importer::DELETED_STATIONS, [...$deleted, $id]);
                    $this->desk->rebuildStations();
                });
                $this->forgetImage($store, $station['own_image']);
                return Outcome::done('deleted', ['name' => $station['name']], 'radios/');
            default:
                return Outcome::error('form');
        }
    }

    /**
     * The stations of Music come back with each import: they can only be hidden.
     *
     * @param array<string, mixed> $station
     */
    public static function isDeletable(array $station): bool
    {
        return str_starts_with($station['uid'], 'web-');
    }

    /** @param array<string, mixed> $station */
    private static function isInMusic(array $station): bool
    {
        return $station['imported'] !== null && preg_match('/^[0-9A-F]{16}$/', $station['uid']);
    }

    /** Asks the Mac to write in Music what the website has of every station. */
    private function copy(): Outcome
    {
        $stations = array_values(array_filter($this->desk->library->stations(), self::isInMusic(...)));
        (new OrderStore($this->desk->db))->copyStations($stations, $this->desk->now);
        return Outcome::done('stations_copied', ['stations' => $this->desk->view->text->n('units.radio_station', count($stations))]);
    }

    private function create(Request $request): Outcome
    {
        [$values, $error] = $this->values($request);
        if ($error !== null) {
            return $error;
        }
        foreach (['name', 'stream'] as $field) {
            if (($values[$field] ?? '') === '') {
                return Outcome::error('required', field: $field);
            }
        }
        $slug = Text::slug($values['name']) ?: 'radio';
        $id = "web-$slug";
        $store = new PanelStore($this->desk->db);
        for ($n = 2; $store->station($id) !== null; $n++) {
            $id = "web-$slug-$n";
        }
        $this->desk->db->transaction(function () use ($id, $values): void {
            $position = count($this->desk->library->stations());
            $this->desk->library->saveStation($id, null, $values + ['enabled' => 1], $position);
            $this->desk->rebuildStations();
        });
        return Outcome::done('created', ['name' => $values['name']], 'radios/?id=' . rawurlencode($id));
    }

    /** @param array<string, mixed> $station */
    private function save(array $station, Request $request): Outcome
    {
        [$values, $error] = $this->values($request);
        if ($error !== null) {
            return $error;
        }
        $imported = json_decode($station['imported'] ?? 'null', true);
        $own = json_decode($station['own'] ?? '{}', true) ?? [];
        foreach ($values as $field => $value) {
            // An empty field, or one with the value of Music, follows Music. The genres can be none.
            if ($imported !== null && in_array($value, [$field === 'genre' ? null : '', $imported[$field] ?? ''], true)) {
                unset($own[$field]);
            } else {
                $own[$field] = $value;
            }
        }
        foreach (['name', 'stream'] as $field) {
            if (($own[$field] ?? $imported[$field] ?? '') === '') {
                return Outcome::error('required', field: $field);
            }
        }
        $isLoved = isset($request->form['loved']) ? $request->field('loved') === '1' : null;
        $this->desk->db->transaction(function () use ($station, $imported, $own, $values, $isLoved): void {
            if ($isLoved !== null) {
                (new OrderStore($this->desk->db))->loveStation($station['uid'], $isLoved, $this->desk->now);
            }
            $this->desk->library->saveStation($station['uid'], $imported, $own, $station['position']);
            if (self::isInMusic($station)) {
                $new = (new PanelStore($this->desk->db))->station($station['uid']);
                (new OrderStore($this->desk->db))->changeStation($station['uid'], $station, $new, $this->desk->now);
            }
            if (isset($values['name']) || isset($values['enabled'])) {
                $this->desk->rebuildStations();
            }
        });
        return Outcome::done();
    }

    /** @return array{0: array<string, string|int>, 1: ?Outcome} the fields that the form has, or what is wrong */
    private function values(Request $request): array
    {
        $values = $this->written($request);
        if (isset($values['country'], $values['city'])) {
            $country = Names::countryCalled($values['country']) ?? '';
            if ($country === '' && $values['country'] !== '') {
                return [[], Outcome::error('country_unknown', field: 'country')];
            }
            [$values['city'], $values['country']] = $this->cities()->split($values['city'], $country);
        }
        foreach (['stream', 'website'] as $field) {
            if (($values[$field] ?? '') !== '' && !preg_match('~^https?://[^\s/]+~i', $values[$field])) {
                return [[], Outcome::error('address', field: $field)];
            }
        }
        if (($values['stream'] ?? '') !== '') {
            if (StationLink::site($values['stream']) !== null) {
                [$stream, $error, $details] = (new StationLink(StreamCheck::ask(...)))->stream($values['stream']);
                if ($stream === null) {
                    return [[], Outcome::error($error, $details, 'stream')];
                }
                $values['stream'] = $stream;
            }
            $values['stream'] = StreamCheck::resolve($values['stream']);
        }
        if (isset($request->form['enabled'])) {
            $values['enabled'] = (int) ($request->field('enabled') === '1');
        }
        return [$values, null];
    }

    /** @return array<string, string> the fields that the form has. The genres go in one, separated by slashes */
    private function written(Request $request): array
    {
        $values = [];
        foreach (array_intersect(LibraryStore::STATION_FIELDS, array_keys($request->form)) as $field) {
            $values[$field] = $request->field($field, $field === 'description' ? 2000 : 500);
        }
        if (isset($values['genre'])) {
            $values['genre'] = implode('/', $this->separate($values['genre']));
        }
        return $values;
    }

    /** @return list<string> the genres of a text with commas or slashes, from A to Z and as the library writes them. Some of its genres have a comma */
    private function separate(string $text): array
    {
        $known = [];
        foreach ($this->genres(new PanelStore($this->desk->db)) as $name) {
            $known[Text::fold($name)] = $name;
        }
        $parts = array_values(array_filter(array_map(trim(...), preg_split('~[,、/]~u', $text) ?: []), static fn (string $p): bool => $p !== ''));
        $genres = [];
        for ($i = 0; $i < count($parts); $i++) {
            $pair = $known[Text::fold($parts[$i] . ', ' . ($parts[$i + 1] ?? ''))] ?? null;
            $name = Genres::withoutHyphens($pair ?? $known[Text::fold($parts[$i])] ?? $parts[$i]);
            $genres[Text::fold($name)] = $name;
            $i += $pair === null ? 0 : 1;
        }
        uasort($genres, static fn (string $a, string $b): int => strcmp(Text::sortKey($a), Text::sortKey($b)));
        return array_values($genres);
    }

    /** @return list<string> genres of the library and of the other stations, from A to Z */
    private function genres(PanelStore $store): array
    {
        $names = [];
        foreach ([...$store->terms('genre'), ...array_merge(...array_map(
            static fn (array $s): array => Terms::values($s['genre']),
            $this->desk->library->stations()
        ), ...[[]])] as $name) {
            $names[Text::fold($name)] ??= $name;
        }
        ksort($names);
        return array_values($names);
    }

    private function cities(): Cities
    {
        return $this->cities ??= new Cities();
    }

    /**
     * Where a station is on the map, or why it is not there.
     *
     * @param array<string, mixed> $station
     * @return array{state: string, names: list<string>} found, several, unknown or none, and the cities that it can be
     */
    private function place(array $station): array
    {
        $language = $this->desk->view->text->language;
        $found = $this->cities()->find((string) $station['city'], (string) $station['country']);
        return [
            'state' => match (true) {
                ($station['city'] ?? '') === '' => 'none',
                !$found => 'unknown',
                default => count($found) === 1 ? 'found' : 'several',
            },
            'names' => array_map(fn (array $c): string => $this->cities()->write($c, $language), array_slice($found, 0, self::MOST_CITIES)),
        ];
    }

    /** The cities that start with ?q=, for the field of the form. */
    public function file(Request $request): ?array
    {
        if ($request->text('file') !== 'cities') {
            return null;
        }
        $country = Names::countryCalled($request->text('country')) ?? '';
        $cities = $this->cities()->suggest($request->text('q'), $country, $this->desk->view->text->language, self::MOST_CITIES);
        return ['name' => 'cities.json', 'type' => 'application/json', 'content' => json_encode((object) $cities, JSON_THROW_ON_ERROR)];
    }

    private function forgetImage(PanelStore $store, ?string $name): void
    {
        if ($name !== null && !$store->usesImage($name)) {
            $this->desk->pictures->delete($name);
        }
    }
}
