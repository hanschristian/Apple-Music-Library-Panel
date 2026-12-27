<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Field;
use MusicLibrary\Panel\InvalidValue;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Storage\PanelStore;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Sync\Importer;
use MusicLibrary\Sync\LibraryBuilder;
use MusicLibrary\Sync\SmartPlaylist;
use MusicLibrary\Sync\Text;

/** Playlists of rules, which are made here, and names, folders, descriptions and images of the ones of Music. */
final class Playlists extends Section
{
    public const SORTS = ['title', 'artist', 'year', 'plays', 'added'];

    public const IMAGE_SIZE = 1200;

    public function show(Request $request): array
    {
        $id = $request->text('id');
        if ($id === '') {
            $playlists = $this->tree();
            return [
                'template' => 'playlists', 'title' => $this->t('nav.playlists'), 'playlists' => $playlists,
                'folders' => array_filter($playlists, static fn (array $p): bool => $p['kind'] === 'folder'),
                'counts' => (new OrderStore($this->desk->db))->counts(),
            ];
        }
        $store = new PanelStore($this->desk->db);
        $playlist = $id === 'new' ? null : $store->playlist($id);
        if ($id !== 'new' && $playlist === null) {
            return ['template' => 'missing', 'title' => $this->t('missing')];
        }
        $rules = json_decode($playlist['rules'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
        $isNew = $playlist === null;
        $playlist ??= [
            'uid' => 'new', 'name' => '', 'description' => null, 'kind' => 'web', 'parent_uid' => null, 'path' => null,
            'own_description' => null, 'own_image' => null, 'items' => 0, 'in_music' => 0, 'music_pid' => null,
        ];
        if ($isNew && $request->method === 'POST') {
            // What was written is still there after an error, or after counting the songs.
            $playlist = [
                'name' => $request->field('name'), 'description' => $request->field('description', 2000),
                'parent_uid' => $request->field('parent_uid'), 'in_music' => (int) $request->field('in_music'),
            ] + $playlist;
            try {
                $rules = $this->rules($request->form['rules'] ?? [], []);
            } catch (InvalidValue) {
                $rules = [];
            }
        }
        $terms = [];
        foreach (['genre', 'grouping', 'language'] as $kind) {
            $terms[$kind] = $store->terms($kind);
        }
        return [
            'template' => 'playlist', 'title' => $isNew ? $this->t('playlist.new') : $playlist['name'],
            'playlist' => $playlist, 'rules' => $rules, 'terms' => $terms, 'isNew' => $isNew,
            'found' => $playlist['kind'] === 'web' && ($rules || !$isNew) ? $this->count($rules) : null,
            'folders' => $this->foldersFor($playlist['uid']), 'isInMusic' => self::isOfMusic($playlist),
            'decades' => $this->decades(), 'parent' => ['playlists/', $this->t('nav.playlists')],
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new PanelStore($this->desk->db);
        $id = $request->text('id');
        if ($id === '') {
            return $action === 'folder' ? $this->makeFolder($request) : Outcome::error('form');
        }
        if ($id === 'new') {
            return $action === 'count'
                ? Outcome::show('counted', $this->show($request))
                : ($action === 'create' ? $this->create($request) : Outcome::error('form'));
        }
        $playlist = $store->playlist($id);
        if ($playlist === null) {
            return Outcome::error('form');
        }
        $isOwn = $playlist['kind'] === 'web';
        switch ($action) {
            case 'image':
                $image = $this->desk->pictures->save($request->files['image'] ?? null, self::IMAGE_SIZE);
                if ($image === null) {
                    return Outcome::error('image', field: 'image');
                }
                $store->updatePlaylist($id, ['own_image' => $image]);
                $this->forgetImage($playlist['own_image']);
                return Outcome::done();
            case 'image-remove':
                $store->updatePlaylist($id, ['own_image' => null]);
                $this->forgetImage($playlist['own_image']);
                return Outcome::done('removed');
            case 'change':
                return $isOwn ? Outcome::error('form') : $this->change($playlist, $request);
            case 'save':
                return $isOwn ? $this->save($playlist, $request) : Outcome::error('form');
            case 'delete':
                if (!$isOwn) {
                    return Outcome::error('form');
                }
                $this->desk->db->transaction(function () use ($id): void {
                    $this->desk->library->deletePlaylist($id);
                    $deleted = $this->desk->settings->get(Importer::DELETED_PLAYLISTS, []);
                    $this->desk->settings->edit(Importer::DELETED_PLAYLISTS, [...$deleted, $id]);
                    $this->desk->rebuild();
                });
                $this->forgetImage($playlist['own_image']);
                return Outcome::done('deleted', ['name' => $playlist['name']], 'playlists/');
            default:
                return Outcome::error('form');
        }
    }

    /** Whether Music has it, and not only the website. @param array<string, mixed> $playlist */
    private static function isOfMusic(array $playlist): bool
    {
        return $playlist['kind'] !== 'web' && preg_match('/^[0-9A-F]{16}$/', $playlist['uid']);
    }

    /**
     * Name, folder and description of a playlist or a folder of Music: the Mac is asked to change them there too.
     * Only the fields that the form has are changed.
     *
     * @param array<string, mixed> $playlist
     */
    private function change(array $playlist, Request $request): Outcome
    {
        $form = $request->form;
        $id = $playlist['uid'];
        $changes = [];
        $own = [];
        if (isset($form['name'])) {
            $changes['name'] = $request->field('name', 200);
            if ($changes['name'] === '') {
                return Outcome::error('required', field: 'name');
            }
        }
        if (isset($form['parent_uid'])) {
            $changes['folder'] = $request->field('parent_uid') ?: null;
            if ($changes['folder'] !== null && !in_array($changes['folder'], array_column($this->foldersFor($id), 'uid'), true)) {
                return Outcome::error('form', field: 'parent_uid');
            }
        }
        if (isset($form['description'])) {
            $text = $request->field('description', 2000);
            $isShownInMusic = $playlist['kind'] !== 'folder' && self::isOfMusic($playlist);
            $own['own_description'] = $text === '' || $isShownInMusic ? null : $text;
            if ($isShownInMusic) {
                $changes['description'] = $text === '' ? null : $text;
            }
        }
        if (!self::isOfMusic($playlist) && $changes) {
            return Outcome::error('form');
        }
        $this->desk->db->transaction(function () use ($id, $changes, $own): void {
            if ($own) {
                (new PanelStore($this->desk->db))->updatePlaylist($id, $own);
            }
            $isChanged = (new OrderStore($this->desk->db))->changeList($id, $changes, $this->desk->now);
            if ($isChanged && array_diff_key($changes, ['description' => 0])) {
                $this->desk->rebuild();
            }
        });
        (new SearchIndex($this->desk->db))->refresh('library');
        return Outcome::done();
    }

    private function makeFolder(Request $request): Outcome
    {
        $name = $request->field('name', 200);
        $folder = $request->field('parent_uid') ?: null;
        if ($name === '') {
            return Outcome::error('required', field: 'name');
        }
        if ($folder !== null && !in_array($folder, array_column($this->foldersFor(''), 'uid'), true)) {
            return Outcome::error('form', field: 'parent_uid');
        }
        (new OrderStore($this->desk->db))->makeFolder($name, $folder, $this->desk->now);
        return Outcome::done('folder_asked', ['name' => $name]);
    }

    /** @return list<array<string, mixed>> folders of Music where a playlist can be: not inside of itself */
    private function foldersFor(string $id): array
    {
        $folders = [];
        $inside = null;
        foreach ($this->tree() as $playlist) {
            if ($inside !== null && $playlist['depth'] > $inside) {
                continue;
            }
            $inside = $playlist['uid'] === $id ? $playlist['depth'] : null;
            if ($playlist['kind'] === 'folder' && $inside === null) {
                $folders[] = $playlist;
            }
        }
        return $folders;
    }

    private function create(Request $request): Outcome
    {
        $name = $request->field('name', 200);
        if ($name === '') {
            return Outcome::error('required', field: 'name');
        }
        try {
            $rules = $this->rules($request->form['rules'] ?? [], []);
        } catch (InvalidValue $error) {
            return Outcome::error($error->key, $error->values, 'rules');
        }
        if (!array_diff_key($rules, array_flip(['match', 'sort', 'reverse', 'limit']))) {
            return Outcome::error('no_rule');
        }
        $slug = Text::slug($name) ?: 'playlist';
        $id = "web:$slug";
        for ($n = 2; (new PanelStore($this->desk->db))->playlist($id) !== null; $n++) {
            $id = "web:$slug-$n";
        }
        $isInMusic = $request->field('in_music') === '1';
        $this->store($id, $name, $request->field('description', 2000), $request->field('parent_uid'), $rules, $isInMusic);
        return Outcome::done('created', ['name' => $name], 'playlists/?id=' . rawurlencode($id));
    }

    /**
     * Only the fields that the form has are changed.
     *
     * @param array<string, mixed> $playlist
     */
    private function save(array $playlist, Request $request): Outcome
    {
        $form = $request->form;
        $name = isset($form['name']) ? $request->field('name', 200) : $playlist['name'];
        if ($name === '') {
            return Outcome::error('required', field: 'name');
        }
        try {
            $rules = json_decode($playlist['rules'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
            $rules = $this->rules($form['rules'] ?? [], $rules);
        } catch (InvalidValue $error) {
            return Outcome::invalid($error, 'rules');
        }
        $this->store(
            $playlist['uid'],
            $name,
            isset($form['description']) ? $request->field('description', 2000) : (string) $playlist['description'],
            isset($form['parent_uid']) ? $request->field('parent_uid') : (string) $playlist['parent_uid'],
            $rules,
            isset($form['in_music']) ? $request->field('in_music') === '1' : (bool) $playlist['in_music']
        );
        return Outcome::done();
    }

    /** @param array<string, mixed> $rules */
    private function store(string $id, string $name, string $description, string $folder, array $rules, bool $isInMusic): void
    {
        $this->desk->db->transaction(function () use ($id, $name, $description, $folder, $rules, $isInMusic): void {
            $this->desk->library->savePlaylist($id, [
                'name' => $name, 'sort' => Text::sortKey($name), 'description' => $description === '' ? null : $description,
                'parent_uid' => $folder === '' ? null : $folder, 'in_music' => (int) $isInMusic,
                'rules' => json_encode($rules ?: new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
            $this->desk->rebuild();
        });
    }

    /**
     * The rules of the form over the ones that there were. The empty ones are left out.
     *
     * @param array<string, mixed> $rules
     * @return array<string, mixed>
     * @throws InvalidValue
     */
    private function rules(mixed $form, array $rules): array
    {
        $form = is_array($form) ? $form : [];
        $numbers = ['year_from' => 2999, 'year_to' => 2999, 'min_plays' => 1000000, 'limit' => 10000];
        foreach ($form as $name => $input) {
            $text = is_string($input) ? trim($input) : '';
            $rules[$name] = match (true) {
                in_array($name, ['genre', 'grouping', 'language'], true) => array_values(array_filter(
                    is_array($input) ? $input : [$input],
                    static fn (mixed $value): bool => is_string($value) && $value !== ''
                )),
                isset($numbers[$name]) => $text === '' ? null : (new Field('whole', null, 1, $numbers[$name]))->read($text),
                $name === 'match' => $text === 'all' ? 'all' : null,
                $name === 'sort' => in_array($text, self::SORTS, true) ? $text : null,
                in_array($name, ['loved', 'reverse'], true) => $text === '1',
                $name === 'decade' => preg_match('/^\d{4}s$/', $text) ? $text : null,
                $name === 'added_after' => $text === '' ? null
                    : (date_create_immutable($text) && preg_match('/^\d{4}-\d\d-\d\d$/', $text)
                        ? $text
                        : throw new InvalidValue('date')),
                default => null,
            };
        }
        return array_filter($rules);
    }

    /**
     * @param array<string, mixed> $rules
     * @return array{songs: int, albums: int}
     */
    private function count(array $rules): array
    {
        $albums = [];
        $songs = [];
        foreach ($this->desk->library->songsForRules() as $song) {
            $songs[] = $song;
            $albums[$song['id']] = $song['album_id'];
        }
        $found = SmartPlaylist::songs($rules, $songs);
        return [
            'songs' => count($found), 'albums' => count(array_unique(array_intersect_key($albums, array_flip($found)))),
        ];
    }

    /** @return list<array<string, mixed>> every playlist after its folder, with the column depth */
    private function tree(): array
    {
        $children = [];
        $playlists = $this->desk->view->catalog->playlists();
        $known = array_column($playlists, 'uid', 'uid');
        foreach ($playlists as $playlist) {
            $children[$known[$playlist['parent_uid'] ?? ''] ?? ''][] = $playlist;
        }
        $tree = [];
        $add = static function (string $folder, int $depth) use (&$add, &$tree, $children): void {
            foreach ($children[$folder] ?? [] as $playlist) {
                $tree[] = $playlist + ['depth' => $depth];
                $add($playlist['uid'], $depth + 1);
            }
        };
        $add('', 0);
        return $tree;
    }

    /** @return list<string> */
    private function decades(): array
    {
        $years = array_keys($this->desk->view->catalog->years());
        return array_values(array_unique(array_map(LibraryBuilder::decade(...), $years)));
    }

    private function forgetImage(?string $name): void
    {
        if ($name !== null && !(new PanelStore($this->desk->db))->usesImage($name)) {
            $this->desk->pictures->delete($name);
        }
    }
}
