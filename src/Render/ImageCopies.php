<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use FilesystemIterator;
use GdImage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Light copies of the images, in WebP, for the pages. They are in the folder of the cache and are made the first
 * time that somebody asks for them, or all at once with tools/image_copies.php. The images themselves never change.
 *
 * The copy of cover.jpg is at cover.webp, and the small one, for the lists, at cover.140.webp.
 */
final class ImageCopies
{
    /** Pixels of the copies for the lists, whose images measure 46, for screens of up to three dots for each pixel. */
    public const SMALL = 140;

    private const QUALITY = 80;

    private readonly string $copies;

    /**
     * @param string $folder of the images
     * @param string $cache folder of the cache. Empty: there are no copies, and the pages have the images themselves
     */
    public function __construct(private readonly string $folder, string $cache)
    {
        $this->copies = $cache === '' || $folder === '' || !function_exists('imagewebp') ? '' : rtrim($cache, '/') . '/images';
    }

    /** Address of the copy of an image, or that of the image when it needs none. @param int $size 0: the one that it has */
    public function address(string $path, int $size = 0): string
    {
        $type = pathinfo($path, PATHINFO_EXTENSION);
        return $this->copies === '' || !in_array($type, $size === 0 ? ['jpg'] : ['jpg', 'webp'], true)
            ? $path
            : substr($path, 0, -strlen($type)) . ($size === 0 ? '' : "$size.") . 'webp';
    }

    /** @return array{file: string, type: string}|null the file of an address that address() gives */
    public function find(string $path): ?array
    {
        if ($this->copies === '' || !preg_match('~^(.+?)(?:\.(' . self::SMALL . '))?\.webp$~', $path, $match)) {
            return null;
        }
        foreach (['jpg' => 'image/jpeg', 'webp' => 'image/webp'] as $extension => $type) {
            $source = "$match[1].$extension";
            if (is_file("$this->folder/$source")) {
                $copy = $this->make($source, (int) ($match[2] ?? 0));
                // An image that cannot be read goes as it is.
                return $copy === null ? ['file' => "$this->folder/$source", 'type' => $type] : ['file' => $copy, 'type' => 'image/webp'];
            }
        }
        return null;
    }

    /**
     * Makes the copies that the pages use, and deletes those of the images that have changed or left.
     *
     * @return array{images: int, made: int, deleted: int}
     */
    public function makeAll(): array
    {
        $totals = ['images' => 0, 'made' => 0, 'deleted' => 0];
        if ($this->copies === '' || !is_dir($this->folder)) {
            return $totals;
        }
        $current = [];
        foreach (self::files($this->folder) as $file) {
            $path = substr($file, strlen($this->folder) + 1);
            if (!preg_match('/\.(jpg|webp)$/', $path, $match)) {
                continue;
            }
            $totals['images']++;
            foreach ([0, self::SMALL] as $size) {
                $current[$this->file($path, $size)] = true;
            }
            $sizes = match (true) {
                $match[1] === 'webp' => str_ends_with($path, '-300.webp') ? [self::SMALL] : [],
                str_ends_with($path, '-full.jpg') => [],
                (bool) preg_match('~(-600\.jpg|/(small-)?back-[^/]+)$~', $path) => [0],
                default => [0, self::SMALL],
            };
            foreach ($sizes as $size) {
                $isNew = !is_file($this->file($path, $size));
                $totals['made'] += $this->make($path, $size) !== null && $isNew ? 1 : 0;
            }
        }
        foreach (is_dir($this->copies) ? self::files($this->copies) : [] as $file) {
            // A name with something after .webp is of a copy that is being written now.
            if (str_ends_with($file, '.webp') && !isset($current[$file])) {
                unlink($file);
                $totals['deleted']++;
            }
        }
        return $totals;
    }

    /** @return list<string> */
    private static function files(string $folder): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = (string) $file;
        }
        return $files;
    }

    /** The name changes with the image, so a copy never stays when another image takes its place. */
    private function file(string $source, int $size): string
    {
        $file = "$this->folder/$source";
        $name = sha1(implode('|', [$source, filemtime($file), filesize($file), $size, self::QUALITY]));
        return "$this->copies/" . substr($name, 0, 2) . "/$name.webp";
    }

    /** @return string|null the file, or null when the image cannot be read or the copy cannot be written */
    private function make(string $source, int $size): ?string
    {
        $file = $this->file($source, $size);
        if (is_file($file)) {
            return $file;
        }
        $image = @imagecreatefromstring((string) file_get_contents("$this->folder/$source")) ?: null;
        if ($image === null || (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0700, true) && !is_dir(dirname($file)))) {
            return null;
        }
        // Another visitor never gets half an image.
        $new = $file . '.' . bin2hex(random_bytes(4));
        if (!@imagewebp(self::fit($image, $size), $new, self::QUALITY) || !filesize($new)) {
            @unlink($new);
            return null;
        }
        rename($new, $file);
        return $file;
    }

    private static function fit(GdImage $image, int $size): GdImage
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = $size === 0 ? 1 : min(1, $size / min($width, $height));
        $copy = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, imagesx($copy), imagesy($copy), $width, $height);
        return $copy;
    }
}
