<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use InvalidArgumentException;
use MusicLibrary\Panel\Sections\OwnPages;
use MusicLibrary\Render\Images;
use MusicLibrary\Render\Theme;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\LibraryStore;
use MusicLibrary\Storage\OrderStore;
use MusicLibrary\Storage\OwnStore;
use MusicLibrary\Storage\PanelStore;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Sync\ImageFiles;
use MusicLibrary\Sync\Importer;
use MusicLibrary\Sync\Text;

/**
 * Takes what the owner has set up in one copy of the website to another one: only the things that are named,
 * and never the database (docs/publishing.md).
 *
 * A thing is the name of a setting, such as site.title, or blocks.* for all that start so, or one of these:
 *   image:<address>     the image that the owner chose for an album or an artist, and those behind the page
 *   page:<address>      a page of the owner
 *   translations:<address>  the languages that a page of the owner, and the texts on any page, do not have there.
 *                       What is written there stays. Without an address, those of the home page
 *   playlist:<address>  the description of a playlist
 *   cover:<address>     the image that the owner chose for a playlist
 *   station:<address>   what the owner wrote of a radio station, and its logo. station:* are all of them
 */
final class Transfer
{
    /** File of the folder with everything but the images and the fonts. */
    private const LIST = 'things.json';

    private const COVER_ENDS = ['', '-300', '-full'];

    private readonly SettingsStore $settings;
    private readonly OwnStore $own;
    private readonly PanelStore $panel;
    private readonly string $files;

    /** @param string $images folder of the setting storage.images */
    public function __construct(private readonly Db $db, private readonly string $images)
    {
        $this->settings = new SettingsStore($db);
        $this->own = new OwnStore($db);
        $this->panel = new PanelStore($db);
        $this->files = rtrim($images, '/') . '/' . rtrim(Images::OWN, '/');
    }

    // From here

    /**
     * Writes the things in a folder, with their files.
     *
     * @param list<string> $names
     * @throws InvalidArgumentException when something is not known, or cannot be taken
     */
    public function pack(array $names, string $folder): void
    {
        $things = [];
        foreach ($names as $name) {
            [$kind, $path] = explode(':', $name, 2) + [1 => null];
            $things = [...$things, ...match (true) {
                $path === null => $this->packSettings($name),
                $kind === 'image' => [$this->packImages($path)],
                $kind === 'page' => [$this->packPage($path)],
                $kind === 'translations' => [$this->packTranslations($path)],
                $kind === 'station' => $this->packStations($path),
                in_array($kind, ['playlist', 'cover'], true) => [$this->packPlaylist($path, $kind)],
                default => throw new InvalidArgumentException("$name is not known."),
            }];
        }
        is_dir($folder) || mkdir($folder, 0700, true);
        foreach (array_merge([], ...array_map(self::filesOf(...), $things)) as $file) {
            if (!is_file("$this->files/$file") || !copy("$this->files/$file", "$folder/$file")) {
                throw new InvalidArgumentException("The file $file is missing.");
            }
        }
        file_put_contents("$folder/" . self::LIST, json_encode($things, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Whether a setting is of those that the owner chooses. The others belong to one copy of the website. */
    private static function isMovable(string $name): bool
    {
        return Fields::find($name) !== null
            || preg_match('/^blocks\.[a-z_]+$/', $name)
            || in_array($name, array_map(static fn (string $e): string => "theme.fonts.$e", Theme::FONTS), true);
    }

    /** @return list<array<string, mixed>> */
    private function packSettings(string $name): array
    {
        $names = str_ends_with($name, '*')
            ? array_values(array_filter(
                array_keys($this->settings->all()),
                static fn (string $n): bool => str_starts_with($n, substr($name, 0, -1)) && self::isMovable($n)
            ))
            : (self::isMovable($name) ? [$name] : []);
        if (!$names) {
            throw new InvalidArgumentException("$name is not a setting that can be taken.");
        }
        $installed = $this->settings->get(Theme::INSTALLED, []);
        $things = [];
        foreach ($names as $one) {
            $value = $this->settings->get($one);
            if (str_starts_with($one, 'theme.fonts.') && isset($installed[$value])) {
                $things[] = ['kind' => 'font', 'name' => $value, 'value' => $installed[$value]];
            }
            $things[] = ['kind' => 'setting', 'name' => $one, 'value' => $value];
        }
        return $things;
    }

    /** @return array<string, mixed> */
    private function packImages(string $path): array
    {
        $value = $this->imagesOf($path);
        if ($value['image'] === null && !$value['backgrounds']) {
            throw new InvalidArgumentException("$path has no image of the owner.");
        }
        return ['kind' => 'image', 'name' => $path, 'value' => $value];
    }

    /** @return array{image: ?string, backgrounds: array<string, array<string, string>>} */
    private function imagesOf(string $path): array
    {
        $fields = array_flip(['file', 'author', 'license', 'source']);
        $backgrounds = array_map(
            static fn (array $row): array => array_intersect_key($row, $fields),
            $this->own->backgrounds($this->own->key($path))
        );
        ksort($backgrounds);
        return ['image' => $this->own->images()[$path] ?? null, 'backgrounds' => $backgrounds];
    }

    /** @return array<string, mixed> */
    private function packPage(string $path): array
    {
        $page = $this->ownPage($path) ?? throw new InvalidArgumentException("$path is not a page of the owner.");
        return ['kind' => 'page', 'name' => $path, 'value' => array_intersect_key($page, ['published' => 0, 'versions' => 0])];
    }

    /** @return array<string, mixed>|null */
    private function ownPage(string $path): ?array
    {
        return array_column($this->own->pages(), null, 'path')[$path] ?? null;
    }

    /** @return array<string, mixed> */
    private function packTranslations(string $path): array
    {
        $texts = [];
        foreach ($this->textsOf($path) as $moment => $id) {
            $texts[$moment] = $this->versionsOf($path, $id);
        }
        $value = ['page' => $this->ownPage($path)['versions'] ?? [], 'texts' => array_filter($texts)];
        if (!array_filter($value)) {
            throw new InvalidArgumentException("$path has no texts of the owner.");
        }
        return ['kind' => 'translations', 'name' => $path, 'value' => $value];
    }

    /** @return array<int, int> IDs of the texts on a page by the moment when they were added, which is the same in every copy */
    private function textsOf(string $path): array
    {
        $ids = array_column($this->own->texts($this->own->key($path)), 'id');
        return array_intersect($this->db->pairs('SELECT created_at, id FROM texts'), $ids);
    }

    /** @return array<string, array{title: string, html: string}> */
    private function versionsOf(string $path, int $id): array
    {
        return array_column($this->own->texts($this->own->key($path)), 'versions', 'id')[$id];
    }

    /** @param string $kind playlist or cover @return array<string, mixed> */
    private function packPlaylist(string $path, string $kind): array
    {
        $playlist = $this->db->rows('SELECT uid, description, own_image FROM playlists WHERE path = ?', [$path])[0]
            ?? throw new InvalidArgumentException("$path is not a playlist.");
        if (!preg_match('/^[0-9A-F]{16}$/', $playlist['uid'])) {
            throw new InvalidArgumentException("$path is not a playlist of Music.");
        }
        if ($kind === 'cover' && $playlist['own_image'] === null) {
            throw new InvalidArgumentException("$path has no image of the owner.");
        }
        $value = $playlist[$kind === 'cover' ? 'own_image' : 'description'];
        return ['kind' => $kind, 'name' => $path, 'uid' => $playlist['uid'], 'value' => $value];
    }

    /** @return list<array<string, mixed>> */
    private function packStations(string $path): array
    {
        $things = [];
        foreach ($this->db->rows('SELECT uid, name, path FROM stations ORDER BY position') as $station) {
            if ($path !== '*' && $path !== $station['path']) {
                continue;
            }
            $value = $this->stationOf($station['uid']);
            if ($value['own'] || $value['logo'] !== null) {
                $things[] = ['kind' => 'station', 'name' => $station['name'], 'uid' => $station['uid'], 'value' => $value];
            }
        }
        return $things ?: throw new InvalidArgumentException("$path is not a radio station with changes of the owner.");
    }

    /** @return array{own: array<string, string|int>, logo: ?string}|null null when there is no such station */
    private function stationOf(string $uid): ?array
    {
        $station = $this->panel->station($uid);
        if ($station === null) {
            return null;
        }
        $own = json_decode($station['own'] ?? '[]', true, 8, JSON_THROW_ON_ERROR);
        ksort($own);
        return ['own' => $own, 'logo' => $station['own_image']];
    }

    /** @param array<string, mixed> $thing @return list<string> */
    private static function filesOf(array $thing): array
    {
        $files = [];
        if ($thing['kind'] === 'font') {
            $files = array_column($thing['value'], 'file');
        } elseif ($thing['kind'] === 'cover') {
            $files = [$thing['value']];
        } elseif ($thing['kind'] === 'station') {
            $files = $thing['value']['logo'] === null ? [] : [$thing['value']['logo']];
        } elseif ($thing['kind'] === 'image') {
            foreach ($thing['value']['image'] === null ? [] : self::COVER_ENDS as $end) {
                $files[] = "{$thing['value']['image']}$end.jpg";
            }
            foreach ($thing['value']['backgrounds'] as $background) {
                $files = [...$files, $background['file'], Images::SMALL . $background['file']];
            }
        }
        foreach ($files as $file) {
            if (!preg_match('/^[a-z0-9-]+\.(jpg|woff2)$/D', $file)) {
                throw new InvalidArgumentException("$file is not the name of a file.");
            }
        }
        return array_values(array_unique($files));
    }

    // To here

    /**
     * What a folder of pack() would change here, without doing it.
     *
     * @return array{changes: list<array{state: string, name: string, old: mixed, new: mixed}>, code: string}
     *     state: new, or replaces when the owner had already set it up here. code: of these changes and no others
     */
    public function plan(string $folder): array
    {
        $changes = [];
        foreach ($this->things($folder) as $thing) {
            [$old, $isSet] = $this->here($thing);
            if ($old !== $thing['value']) {
                $changes[] = [
                    'state' => $isSet ? 'replaces' : 'new',
                    'name' => ($thing['kind'] === 'setting' ? '' : "{$thing['kind']}:") . $thing['name'],
                    'old' => $old, 'new' => $thing['value'],
                ];
            }
        }
        return ['changes' => $changes, 'code' => substr(sha1(json_encode($changes, JSON_THROW_ON_ERROR)), 0, 10)];
    }

    /**
     * Makes the changes of plan(), all or none.
     *
     * @param string $code of the plan that was looked at
     * @return int number of changes
     * @throws InvalidArgumentException when there would be other changes now
     */
    public function apply(string $folder, string $code, int $now): int
    {
        return $this->db->transaction(function () use ($folder, $code, $now): int {
            $plan = $this->plan($folder);
            if ($plan['code'] !== $code) {
                throw new InvalidArgumentException('The changes are not the ones of that plan any more. Look at them again.');
            }
            $things = array_filter($this->things($folder), fn (array $t): bool => $this->here($t)[0] !== $t['value']);
            is_dir($this->files) || mkdir($this->files, 0700, true);
            foreach (array_merge([], ...array_map(self::filesOf(...), array_values($things))) as $file) {
                if (!is_file("$folder/$file") || !copy("$folder/$file", "$this->files/$file")) {
                    throw new InvalidArgumentException("The file $file is missing.");
                }
            }
            foreach ($things as $thing) {
                match ($thing['kind']) {
                    'setting' => $this->settings->edit($thing['name'], $thing['value']),
                    'font' => $this->settings->edit(
                        Theme::INSTALLED,
                        [$thing['name'] => $thing['value']] + $this->settings->get(Theme::INSTALLED, [])
                    ),
                    'image' => $this->setImages($thing['name'], $thing['value'], $now),
                    'page' => $this->setPage($thing['name'], $thing['value'], $now),
                    'translations' => $this->setTranslations($thing['name'], $thing['value'], $now),
                    'cover' => $this->setCover($thing['uid'], $thing['value']),
                    'station' => $this->setStation($thing['uid'], $thing['value']),
                    'playlist' => (new OrderStore($this->db))->changeList($thing['uid'], ['description' => $thing['value']], $now),
                };
            }
            if (in_array('station', array_column($things, 'kind'), true)) {
                (new Importer($this->db))->rebuildStations();
            }
            (new SearchIndex($this->db))->refresh('library');
            return count($things);
        });
    }

    /** @return list<array<string, mixed>> */
    private function things(string $folder): array
    {
        $things = json_decode((string) @file_get_contents("$folder/" . self::LIST), true);
        if (!is_array($things)) {
            throw new InvalidArgumentException("$folder has nothing to bring.");
        }
        foreach ($things as $thing) {
            if ($thing['kind'] === 'setting' && !self::isMovable($thing['name'])) {
                throw new InvalidArgumentException("{$thing['name']} is not a setting that can be taken.");
            }
        }
        return array_map(fn (array $thing): array => $thing['kind'] === 'translations'
            ? ['value' => $this->missing($thing['name'], $thing['value'])] + $thing : $thing, $things);
    }

    /**
     * The translations that are not here yet.
     *
     * @param array{page: array<string, mixed>, texts: array<int, array<string, mixed>>} $value
     * @return array{page: array<string, mixed>, texts: array<int, array<string, mixed>>}
     */
    private function missing(string $path, array $value): array
    {
        $page = $this->ownPage($path);
        $ids = $this->textsOf($path);
        if (($value['page'] && $page === null) || array_diff_key($value['texts'], $ids)) {
            throw new InvalidArgumentException("The page $path, or one of its texts, is not here.");
        }
        $texts = [];
        foreach ($value['texts'] as $moment => $versions) {
            $texts[$moment] = array_diff_key($versions, $this->versionsOf($path, $ids[$moment]));
        }
        return ['page' => array_diff_key($value['page'], $page['versions'] ?? []), 'texts' => array_filter($texts)];
    }

    /** @param array<string, mixed> $thing @return array{0: mixed, 1: bool} what there is here, and whether the owner set it up */
    private function here(array $thing): array
    {
        $name = $thing['name'];
        switch ($thing['kind']) {
            case 'setting':
                $isSet = (bool) $this->db->value('SELECT edited FROM settings WHERE name = ?', [$name]);
                return [$this->settings->get($name), $isSet];
            case 'font':
                $font = $this->settings->get(Theme::INSTALLED, [])[$name] ?? null;
                return [$font, $font !== null];
            case 'image':
                if ($this->db->value("SELECT 1 FROM urls WHERE path = ? AND state = 'current'", [$name]) === false) {
                    throw new InvalidArgumentException("$name is not here.");
                }
                $images = $this->imagesOf($name);
                return [$images, $images['image'] !== null || $images['backgrounds']];
            case 'page':
                $page = $this->ownPage($name);
                $isTaken = $page === null && (in_array(rtrim($name, '/'), OwnPages::RESERVED, true)
                    || $name !== Text::slug($name) . '/' || $this->own->isLibraryFolder($name));
                if ($isTaken) {
                    throw new InvalidArgumentException("The address $name is taken.");
                }
                return [$page === null ? null : array_intersect_key($page, ['published' => 0, 'versions' => 0]), $page !== null];
            case 'translations':
                return [['page' => [], 'texts' => []], false];
            case 'cover':
            case 'playlist':
                $playlist = $this->panel->playlist($thing['uid'])
                    ?? throw new InvalidArgumentException("The playlist $name is not here.");
                $value = $playlist[$thing['kind'] === 'cover' ? 'own_image' : 'description'];
                return [$value, $value !== null];
            case 'station':
                $station = $this->stationOf($thing['uid']);
                if ($station === null && !str_starts_with($thing['uid'], 'web-')) {
                    throw new InvalidArgumentException("The station $name is not here.");
                }
                return [$station, $station !== null && ($station['own'] || $station['logo'] !== null)];
            default:
                throw new InvalidArgumentException("{$thing['kind']} is not known.");
        }
    }

    /** As in the pages, with the files already in their place. @param array<string, mixed> $value */
    private function setImages(string $path, array $value, int $now): void
    {
        $pictures = new Picture($this->images);
        $key = $this->own->key($path);
        if ($value['image'] !== $this->imagesOf($path)['image']) {
            foreach ($this->own->setImage($key, $value['image'], $now) as $old) {
                $pictures->deleteCover($old);
            }
            $agent = new AgentStore($this->db);
            $files = new ImageFiles($this->images, $agent, $this->own);
            $value['image'] === null ? $agent->askImage($path) : $files->forget($path);
            $files->makeMosaics();
        }
        foreach (['header', 'page'] as $place) {
            $old = $this->own->setBackground($key, $place, $value['backgrounds'][$place] ?? null, $now);
            $pictures->deleteBackground($old);
        }
    }

    private function setCover(string $uid, string $file): void
    {
        $old = $this->panel->playlist($uid)['own_image'];
        $this->panel->updatePlaylist($uid, ['own_image' => $file]);
        $this->forgetImage($old);
    }

    /**
     * Music is not asked for anything: that is the button of the panel for all the stations.
     *
     * @param array{own: array<string, string|int>, logo: ?string} $value
     */
    private function setStation(string $uid, array $value): void
    {
        $library = new LibraryStore($this->db);
        $old = $this->panel->station($uid);
        $imported = json_decode($old['imported'] ?? 'null', true, 8, JSON_THROW_ON_ERROR);
        $library->saveStation($uid, $imported, $value['own'], $old['position'] ?? count($library->stations()));
        $this->panel->updateStation($uid, ['own_image' => $value['logo']]);
        $this->forgetImage($old['own_image'] ?? null);
    }

    private function forgetImage(?string $file): void
    {
        if ($file !== null && !$this->panel->usesImage($file)) {
            (new Picture($this->images))->delete($file);
        }
    }

    /** @param array{page: array<string, mixed>, texts: array<int, array<string, mixed>>} $value */
    private function setTranslations(string $path, array $value, int $now): void
    {
        foreach ($value['page'] as $language => $version) {
            $this->own->writePage($this->ownPage($path)['id'], $language, $version, $now);
        }
        $ids = $this->textsOf($path);
        foreach ($value['texts'] as $moment => $versions) {
            foreach ($versions as $language => $version) {
                $this->own->writeText($ids[$moment], $language, $version, $now);
            }
        }
    }

    /** @param array{published: bool, versions: array<string, array{title: string, html: string}>} $value */
    private function setPage(string $path, array $value, int $now): void
    {
        $id = $this->ownPage($path)['id'] ?? $this->own->addPage($path, $now);
        foreach ($value['versions'] as $language => $version) {
            $this->own->writePage($id, $language, $version, $now);
        }
        $this->own->setPage($id, ['published' => (int) $value['published']]);
    }
}
