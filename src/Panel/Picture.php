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

    /** Longest side of a whole cover, in pixels. */
    private const WHOLE = 1400;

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
        [$width, $height] = [imagesx($image), imagesy($image)];
        return $this->write(
            self::copy($image, 0, 0, $width, $height, (int) round($width * $scale), (int) round($height * $scale)),
            'jpg'
        );
    }

    /**
     * Cover of an album or photo of an artist: square, in 600 and 300 pixels, and whole, for the music files.
     *
     * @param array<string, mixed>|null $file of $_FILES
     * @return string|null name shared by the files <name>.jpg, <name>-300.jpg and <name>-full.jpg
     */
    public function saveCover(?array $file): ?string
    {
        $image = self::read($file);
        if ($image === null) {
            return null;
        }
        [$width, $height] = [imagesx($image), imagesy($image)];
        $side = min($width, $height);
        $scale = min(1, self::WHOLE / max($width, $height));
        $whole = self::copy($image, 0, 0, $width, $height, (int) round($width * $scale), (int) round($height * $scale));
        $name = substr(sha1($whole), 0, 16);
        $this->write($whole, 'jpg', "$name-full");
        foreach (['' => 600, '-300' => 300] as $end => $size) {
            $square = self::copy($image, intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side, $size, $size);
            $this->write($square, 'jpg', $name . $end);
        }
        return $name;
    }

    /**
     * Image for behind a page, in two sizes: for wide screens and for phones.
     *
     * @param array<string, mixed>|null $file of $_FILES
     * @return string|null name of the large one. The name of the other one starts with Images::SMALL
     */
    public function saveBackground(?array $file): ?string
    {
        $image = self::read($file);
        if ($image === null) {
            return null;
        }
        [$width, $height] = [imagesx($image), imagesy($image)];
        $name = null;
        foreach (['' => 2000, Images::SMALL => 900] as $start => $most) {
            $scale = min(1, $most / $width);
            $copy = self::copy($image, 0, 0, $width, $height, (int) round($width * $scale), (int) round($height * $scale));
            $name ??= 'back-' . substr(sha1($copy), 0, 16);
            $this->write($copy, 'jpg', $start . $name);
        }
        return "$name.jpg";
    }

    public function deleteBackground(?string $name): void
    {
        $this->delete($name);
        $this->delete($name === null ? null : Images::SMALL . $name);
    }

    public function deleteCover(string $name): void
    {
        foreach (['', '-300', '-full'] as $end) {
            $this->delete("$name$end.jpg");
        }
    }

    /** Part of an image in another size, as a JPEG on white. */
    private static function copy(GdImage $image, int $x, int $y, int $width, int $height, int $newWidth, int $newHeight): string
    {
        $copy = imagecreatetruecolor(max(1, $newWidth), max(1, $newHeight));
        imagefill($copy, 0, 0, (int) imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, $x, $y, max(1, $newWidth), max(1, $newHeight), $width, $height);
        ob_start();
        imagejpeg($copy, null, 85);
        return (string) ob_get_clean();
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
        $image = @imagecreatefromstring((string) file_get_contents($path)) ?: null;
        // Phones keep how the photo was taken apart from the photo.
        $turn = $image !== null && $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')
            ? [3 => 180, 6 => 270, 8 => 90][(@exif_read_data($path) ?: [])['Orientation'] ?? 1] ?? 0
            : 0;
        return $turn ? (imagerotate($image, $turn, 0) ?: $image) : $image;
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
