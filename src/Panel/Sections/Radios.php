<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Panel\StreamCheck;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Storage\PanelStore;
use MusicLibrary\Sync\Importer;
use MusicLibrary\Sync\Text;

/** Radio stations: order, data, logo, and the ones that are not in Music. */
final class Radios extends Section
{
    public const LOGO_SIZE = 300;

    public function show(Request $request): array
    {
        $id = $request->text('id');
        if ($id === '') {
            return [
                'template' => 'radios', 'title' => $this->t('nav.radios'), 'stations' => $this->desk->library->stations(),
            ];
        }
        $store = new PanelStore($this->desk->db);
        $station = $id === 'new' ? null : $store->station($id);
        if ($id !== 'new' && $station === null) {
            return ['template' => 'missing', 'title' => $this->t('missing')];
        }
        $isNew = $station === null;
        $station ??= array_fill_keys(LibraryStore::STATION_FIELDS, null)
            + ['uid' => 'new', 'enabled' => 1, 'own_image' => null, 'path' => null, 'imported' => null, 'own' => null];
        foreach ($isNew && $request->method === 'POST' ? LibraryStore::STATION_FIELDS : [] as $field) {
            $station[$field] = $request->field($field, 2000);
        }
        return [
            'template' => 'radio', 'title' => $isNew ? $this->t('radio.new') : $station['name'], 'station' => $station,
            'isNew' => $isNew, 'imported' => json_decode($station['imported'] ?? 'null', true) ?? [],
            'suggested' => [
                'genre' => $store->terms('genre'), 'country' => $store->terms('country'),
                'language' => $store->terms('language'),
            ],
            'parent' => ['radios/', $this->t('nav.radios')],
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        if ($action === 'order') {
            return $this->order($request->field('do'));
        }
        $id = $request->text('id') ?: $request->field('id');
        if ($id === 'new') {
            return $action === 'create' ? $this->create($request) : Outcome::error('form');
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

    /** @param string $do up, down or place, and ID and index, separated by colons */
    private function order(string $do): Outcome
    {
        [$do, $id, $index] = explode(':', $do) + ['', '', ''];
        $order = array_column($this->desk->library->stations(), 'uid');
        $place = array_search($id, $order, true);
        if ($place === false) {
            return Outcome::error('form');
        }
        array_splice($order, $place, 1);
        $place = match ($do) {
            'up' => $place - 1,
            'down' => $place + 1,
            default => (int) $index,
        };
        array_splice($order, max(0, min($place, count($order))), 0, [$id]);
        $this->desk->db->transaction(function () use ($order): void {
            $this->desk->library->orderStations($order);
            $this->desk->settings->edit(Importer::STATION_ORDER, $order);
        });
        return Outcome::done();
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
            // An empty field, or one with the value of Music, follows Music.
            if ($imported !== null && in_array($value, ['', $imported[$field] ?? ''], true)) {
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
        $this->desk->db->transaction(function () use ($station, $imported, $own, $values): void {
            $this->desk->library->saveStation($station['uid'], $imported, $own, $station['position']);
            if ($imported !== null && preg_match('/^[0-9A-F]{16}$/', $station['uid'])) {
                $new = array_intersect_key($values, array_flip(OrderStore::STATION_FIELDS));
                $new = array_filter($new, static fn (string $value): bool => $value !== '');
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
        $values = [];
        foreach (array_intersect(LibraryStore::STATION_FIELDS, array_keys($request->form)) as $field) {
            $values[$field] = $request->field($field, $field === 'description' ? 2000 : 500);
        }
        foreach (['stream', 'website'] as $field) {
            if (($values[$field] ?? '') !== '' && !preg_match('~^https?://[^\s/]+~i', $values[$field])) {
                return [[], Outcome::error('address', field: $field)];
            }
        }
        if (($values['stream'] ?? '') !== '') {
            $values['stream'] = StreamCheck::resolve($values['stream']);
        }
        if (isset($request->form['enabled'])) {
            $values['enabled'] = (int) ($request->field('enabled') === '1');
        }
        return [$values, null];
    }

    private function forgetImage(PanelStore $store, ?string $name): void
    {
        if ($name !== null && !$store->usesImage($name)) {
            $this->desk->pictures->delete($name);
        }
    }
}
