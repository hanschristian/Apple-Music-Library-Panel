<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use GdImage;
use MusicLibrary\Render\Images;

/** Images uploaded in the panel, resized and kept in the folder of the images. */
final class Picture
{
    private const MAX_BYTES = 15 * 1024 * 1024;
    private const MAX_PIXELS = 40_000_000;

    private readonly string $folder;

    public function __construct(string $images)
    {
        $this->folder = rtrim($images, '/') . '/' . rtrim(Images::OWN, '/');
    }

    /**
     * @param array<string, mixed>|null $file of $_FILES
     * @return string|null name of the new file, or null when it is not an image
     */
    public function save(?array $file, int $most): ?string
    {
        $image = self::read($file);
        if ($image === null) {
            return null;
        }
        $scale = min(1, $most / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        $copy = imagecreatetruecolor($width, $height);
        imagefill($copy, 0, 0, (int) imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        ob_start();
        imagejpeg($copy, null, 85);
        return $this->write((string) ob_get_clean(), 'jpg');
    }

    /**
     * Icon of the website, square and in three sizes.
     *
     * @param array<string, mixed>|null $file of $_FILES
     * @return string|null name shared by the files icon-<name>-<size>.png
     */
    public function saveIcon(?array $file): ?string
    {
        $image = self::read($file);
        if ($image === null) {
            return null;
        }
        $side = min(imagesx($image), imagesy($image));
        $x = intdiv(imagesx($image) - $side, 2);
        $y = intdiv(imagesy($image) - $side, 2);
        $name = substr(sha1((string) file_get_contents($file['tmp_name'])), 0, 12);
        foreach ([32, 180, 512] as $size) {
            $copy = imagecreatetruecolor($size, $size);
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
            imagecopyresampled($copy, $image, 0, 0, $x, $y, $size, $size, $side, $side);
            ob_start();
            imagepng($copy, null, 9);
            $this->write((string) ob_get_clean(), 'png', "icon-$name-$size");
        }
        return $name;
    }

    public function delete(?string $name): void
    {
        if ($name !== null && basename($name) === $name && is_file("$this->folder/$name")) {
            unlink("$this->folder/$name");
        }
    }

    public function deleteIcon(?string $name): void
    {
        foreach ($name === null ? [] : [32, 180, 512] as $size) {
            $this->delete("icon-$name-$size.png");
        }
    }

    /** @param array<string, mixed>|null $file */
    private static function read(?array $file): ?GdImage
    {
        $path = $file['tmp_name'] ?? null;
        if (!is_string($path) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || filesize($path) > self::MAX_BYTES) {
            return null;
        }
        $size = @getimagesize($path);
        if (!$size || !$size[0] || !$size[1] || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }
        return @imagecreatefromstring((string) file_get_contents($path)) ?: null;
    }

    private function write(string $content, string $type, ?string $name = null): string
    {
        if (!is_dir($this->folder)) {
            mkdir($this->folder, 0700, true);
        }
        $name = ($name ?? substr(sha1($content), 0, 16)) . ".$type";
        file_put_contents("$this->folder/$name", $content);
        return $name;
    }
}
