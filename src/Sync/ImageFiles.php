<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use GdImage;
use MusicLibrary\Render\Images;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\OwnStore;

/** Covers and photos that the agent sends, in the folder of the images, whose tree is that of the addresses. */
final class ImageFiles
{
    private const NAMES = ['cover.jpg', 'cover-600.jpg', 'photo-300.webp', 'photo-600.webp'];
    private const SIZES = [300, 600];

    private readonly string $folder;

    public function __construct(string $folder, private readonly AgentStore $store, private readonly OwnStore $own)
    {
        $this->folder = rtrim($folder, '/');
    }

    /** @return array<string, array<int, string>> where each thing with images is now, to call follow() later */
    public function places(): array
    {
        $places = [];
        foreach (['albums', 'artists', 'playlists'] as $table) {
            $places[$table] = $this->store->places($table);
        }
        return $places;
    }

    /**
     * Moves the images of what has another address now.
     *
     * @param array<string, array<int, string>> $before
     */
    public function follow(array $before): void
    {
        $moves = [];
        foreach ($this->folder === '' ? [] : $this->places() as $table => $places) {
            foreach (array_diff_assoc($places, $before[$table]) as $id => $path) {
                $old = $before[$table][$id] ?? null;
                foreach ($old === null ? [] : self::NAMES as $name) {
                    if (is_file("$this->folder/$old$name")) {
                        $moves["$this->folder/$path$name"] = "$this->folder/$old$name";
                    }
                }
            }
        }
        // Two things can change places, so nothing is written until everything has been taken away.
        foreach ($moves as $to => $from) {
            rename($from, "$from.moving");
        }
        foreach ($moves as $to => $from) {
            self::makeFolder(dirname($to));
            rename("$from.moving", $to);
        }
    }

    /** @param int $size 300 or 600 @param string $image empty: it has none in this size */
    public function saveCover(string $path, int $size, string $image): bool
    {
        return $this->save($path . ($size === 300 ? 'cover.jpg' : 'cover-600.jpg'), $size, $image, IMAGETYPE_JPEG);
    }

    public function savePhoto(string $path, int $size, string $image): bool
    {
        return $this->save("{$path}photo-$size.webp", $size, $image, IMAGETYPE_WEBP);
    }

    /** Deletes the images of an album or an artist, because the owner has chosen another one. */
    public function forget(string $path): void
    {
        foreach ($this->folder === '' ? [] : self::NAMES as $name) {
            if (is_file("$this->folder/$path$name")) {
                unlink("$this->folder/$path$name");
            }
        }
    }

    /** Deletes the covers of the albums whose files have none any more, and of the playlists without one in Music. */
    public function forgetLostCovers(): void
    {
        foreach ($this->store->lostCovers() as $id => $path) {
            $this->saveCover($path, 600, '');
            $this->saveCover($path, 300, '');
            $this->store->setCover($id, null);
        }
        foreach ($this->store->lostPlaylistCovers() as $uid => $path) {
            $this->forget($path);
            $this->store->setPlaylistCover((string) $uid, null);
        }
    }

    /** Makes the images of the playlists and of the joint credits again, when what they show has changed. Whether there is a new one. */
    public function makeMosaics(): bool
    {
        $isNew = false;
        $chosen = $this->own->images();
        foreach ($this->folder === '' ? [] : $this->store->playlistMosaics(4) as $playlist) {
            if ($playlist['parts']) {
                $isNew = $this->mosaic('playlists', $playlist, 'cover.jpg', ['cover.jpg' => 300], $chosen) || $isNew;
            }
        }
        if ($this->folder === '' || !function_exists('imagewebp')) {
            return $isNew;
        }
        foreach ($this->store->artistMosaics(4) as $artist) {
            if (count($artist['parts']) > 1) {
                $sizes = ['photo-300.webp' => 300, 'photo-600.webp' => 600];
                $isNew = $this->mosaic('artists', $artist, 'photo-600.webp', $sizes, $chosen) || $isNew;
            }
        }
        return $isNew;
    }

    /**
     * @param array{id: int, path: string, mosaic: ?string, parts: list<string>} $item parts: path and version
     * @param string $source file of each part
     * @param array<string, int> $files size by name
     * @param array<string, string> $chosen files of the images that the owner has chosen, by path
     * @return bool whether it has been made
     */
    private function mosaic(string $table, array $item, string $source, array $files, array $chosen): bool
    {
        $sources = [];
        foreach ($item['parts'] as $i => $part) {
            $path = explode('|', $part)[0];
            $sources[] = isset($chosen[$path]) ? Images::OWN . "$chosen[$path].jpg" : $path . $source;
            $item['parts'][$i] .= isset($chosen[$path]) ? "|$chosen[$path]" : '';
        }
        $key = sha1(implode("\n", $item['parts']));
        if ($key === $item['mosaic'] && is_file("$this->folder/{$item['path']}" . array_key_first($files))) {
            return false;
        }
        $images = [];
        foreach ($sources as $name) {
            $file = "$this->folder/$name";
            $image = is_file($file) ? @imagecreatefromstring((string) file_get_contents($file)) : false;
            if ($image !== false) {
                $images[] = $image;
            }
        }
        if (!$images || (count($images) === 1 && $table === 'artists')) {
            return false;
        }
        if (count($images) === 2 && $table === 'playlists') {
            $images = [...$images, ...$images];  // covers are not cut in halves: each one is there twice
        }
        self::makeFolder("$this->folder/{$item['path']}");
        foreach ($files as $name => $size) {
            $picture = self::draw($images, $size);
            $file = "$this->folder/{$item['path']}$name";
            str_ends_with($name, '.webp') ? imagewebp($picture, $file, 82) : imagejpeg($picture, $file, 80);
        }
        $this->store->setMosaic($table, $item['id'], $key);
        return true;
    }

    /** @param non-empty-list<GdImage> $images one, two side by side, or three or four in a square */
    private static function draw(array $images, int $size): GdImage
    {
        $picture = imagecreatetruecolor($size, $size);
        $half = intdiv($size, 2);
        $count = count($images);
        if ($count === 3) {
            $images[] = $images[0];
        }
        foreach ($images as $i => $image) {
            [$width, $height] = [imagesx($image), imagesy($image)];
            [$x, $y, $w, $h] = match ($count) {
                1 => [0, 0, $size, $size],
                2 => [$i * $half, 0, $half, $size],
                default => [$i % 2 * $half, intdiv($i, 2) * $half, $half, $half],
            };
            $from = $count === 2 ? intdiv($width, 4) : 0;
            $taken = $count === 2 ? intdiv($width, 2) : $width;
            imagecopyresampled($picture, $image, $x, $y, $from, 0, $w, $h, $taken, $height);
        }
        return $picture;
    }

    private function save(string $name, int $size, string $image, int $type): bool
    {
        if ($this->folder === '' || !in_array($size, self::SIZES, true)) {
            return false;
        }
        $file = "$this->folder/$name";
        if ($image === '') {
            return !is_file($file) || unlink($file);
        }
        $found = @getimagesizefromstring($image);
        if (!$found || $found[2] !== $type || max($found[0], $found[1]) > $size) {
            return false;
        }
        self::makeFolder(dirname($file));
        // A visitor never gets half an image.
        return file_put_contents("$file.new", $image) !== false && rename("$file.new", $file);
    }

    private static function makeFolder(string $folder): void
    {
        if (!is_dir($folder)) {
            mkdir($folder, 0700, true);
        }
    }
}
