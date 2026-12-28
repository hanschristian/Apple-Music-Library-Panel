<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Images of the library, in the folder of the setting storage.images. Its tree is that of the
 * addresses: album/<artist>/<album>/cover.jpg is served at /music/album/<artist>/<album>/cover.jpg.
 * The images uploaded in the panel, and the fonts, are in own/, with a name that changes with their content.
 * The pages do not have these files but their light copies: see ImageCopies.
 */
final class Images
{
    private const TYPES = ['jpg' => 'image/jpeg', 'webp' => 'image/webp', 'png' => 'image/png', 'woff2' => 'font/woff2'];

    /** Folder of the images uploaded in the panel. */
    public const OWN = 'own/';

    /** Start of the name of a background for phones. */
    public const SMALL = 'small-';

    private readonly ImageCopies $copies;

    /**
     * @param string $cache folder of the cache, for the light copies. Empty: there are none
     * @param array<string, string> $chosen by the owner, instead of the ones of the agent: OwnStore::images()
     */
    public function __construct(private readonly string $folder, string $cache = '', private readonly array $chosen = [])
    {
        $this->copies = new ImageCopies($folder, $cache);
    }

    /** Address of the light copy of an image, for the pages. @param int $size 0, or ImageCopies::SMALL for the lists */
    public function light(string $path, int $size = 0): string
    {
        return $this->copies->address($path, $size);
    }

    /** Whether the owner has chosen the image of an album or an artist. */
    public function isChosen(string $path): bool
    {
        return isset($this->chosen[$path]);
    }

    /** Address of the image that the owner has chosen. @param string $size of the end of its name */
    private function chosen(string $path, string $size): ?string
    {
        return $this->own(isset($this->chosen[$path]) ? $this->chosen[$path] . "$size.jpg" : null);
    }

    /** Address of the cover of an album or playlist, 300 pixels wide. */
    public function cover(string $path): ?string
    {
        return $this->chosen($path, '-300') ?? $this->first([$path . 'cover.jpg']);
    }

    /** The same cover in the largest size there is. */
    public function largeCover(string $path): ?string
    {
        return $this->chosen($path, '') ?? $this->first([$path . 'cover-600.jpg', $path . 'cover.jpg']);
    }

    /** @return array{small: string, large: string}|null photo of an artist */
    public function photo(string $path): ?array
    {
        $chosen = $this->chosen($path, '');
        if ($chosen !== null) {
            return ['small' => $this->chosen($path, '-300') ?? $chosen, 'large' => $chosen];
        }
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

    /** @return array{file: string, type: string}|null the file of an address, when it is an image or a font */
    public function find(string $path): ?array
    {
        $type = self::TYPES[pathinfo($path, PATHINFO_EXTENSION)] ?? null;
        $valid = $type !== null && !str_contains("/$path", '/.') && !str_contains($path, "\0");
        return match (true) {
            !$valid => null,
            $this->first([$path]) !== null => ['file' => "$this->folder/$path", 'type' => $type],
            default => $this->copies->find($path),
        };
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
