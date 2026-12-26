<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Images of the library, in the folder of the setting storage.images. Its tree is that of the
 * addresses: album/<artist>/<album>/cover.jpg is served at /music/album/<artist>/<album>/cover.jpg.
 * The images uploaded in the panel are in own/, with a name that changes with their content.
 */
final class Images
{
    private const TYPES = ['jpg' => 'image/jpeg', 'webp' => 'image/webp', 'png' => 'image/png'];

    /** Folder of the images uploaded in the panel. */
    public const OWN = 'own/';

    public function __construct(private readonly string $folder)
    {
    }

    /** Address of the cover of an album or playlist, 300 pixels wide. */
    public function cover(string $path): ?string
    {
        return $this->first([$path . 'cover.jpg']);
    }

    /** The same cover in the largest size there is. */
    public function largeCover(string $path): ?string
    {
        return $this->first([$path . 'cover-600.jpg', $path . 'cover.jpg']);
    }

    /** @return array{small: string, large: string}|null photo of an artist */
    public function photo(string $path): ?array
    {
        $small = $this->first([$path . 'photo-300.webp']);
        return $small === null ? null : [
            'small' => $small,
            'large' => $this->first([$path . 'photo-600.webp']) ?? $small,
        ];
    }

    public function avatar(string $path): ?string
    {
        return $this->first([$path . 'avatar.jpg']);
    }

    /** Address of an image uploaded in the panel. */
    public function own(?string $name): ?string
    {
        return $name === null ? null : $this->first([self::OWN . $name]);
    }

    /** @return array{file: string, type: string}|null the file of an address, when it is an image */
    public function find(string $path): ?array
    {
        $type = self::TYPES[pathinfo($path, PATHINFO_EXTENSION)] ?? null;
        $valid = $type !== null && !str_contains("/$path", '/.') && !str_contains($path, "\0");
        return $valid && $this->first([$path]) !== null ? ['file' => "$this->folder/$path", 'type' => $type] : null;
    }

    /** @param list<string> $paths */
    private function first(array $paths): ?string
    {
        foreach ($this->folder === '' ? [] : $paths as $path) {
            if (is_file("$this->folder/$path")) {
                return $path;
            }
        }
        return null;
    }
}
