<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\Render\Images;

/**
 * Installs a font of Google Fonts: its files are copied to the folder of the images, in own/, and served
 * from there. Only the server asks Google, once, and never the browser of a visitor.
 */
final class GoogleFonts
{
    private const STYLES = 'https://fonts.googleapis.com/css2?family=';
    private const FILES = 'https://fonts.gstatic.com/';

    /** Weights that the website uses, from the best answer to the least: one variable file, four, two or one. */
    private const WEIGHTS = [':wght@400..700', ':wght@400;500;600;700', ':wght@400;700', ''];

    /** Google sends the files of each script apart, and those of Chinese, Japanese and Korean in more than a hundred
     *  parts, which would make the styles too long: those letters have the font of the device. */
    private const SCRIPTS = ['latin', 'latin-ext', 'cyrillic', 'cyrillic-ext', 'greek', 'greek-ext', 'vietnamese'];

    private const SECONDS = 10;
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** Google sends WOFF2 only to a browser that it knows. */
    private const AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36';

    /** Names to suggest. Any other one of Google Fonts can be written. */
    public const SUGGESTIONS = [
        'Archivo', 'Atkinson Hyperlegible', 'Barlow', 'Bebas Neue', 'Bitter', 'Bricolage Grotesque', 'Cabin', 'Cormorant Garamond',
        'Crimson Pro', 'DM Sans', 'DM Serif Display', 'EB Garamond', 'Figtree', 'Fira Sans', 'Fraunces', 'IBM Plex Sans',
        'IBM Plex Serif', 'Inter', 'Instrument Serif', 'Josefin Sans', 'Jost', 'Karla', 'Lato', 'Lexend', 'Libre Baskerville',
        'Libre Franklin', 'Lora', 'Manrope', 'Merriweather', 'Montserrat', 'Mulish', 'Newsreader', 'Noto Sans', 'Noto Serif',
        'Nunito', 'Nunito Sans', 'Open Sans', 'Oswald', 'Outfit', 'Playfair Display', 'Plus Jakarta Sans', 'Poppins',
        'Public Sans', 'Quicksand', 'Raleway', 'Roboto', 'Roboto Condensed', 'Roboto Slab', 'Rubik', 'Sora', 'Source Sans 3',
        'Source Serif 4', 'Space Grotesk', 'Space Mono', 'Spectral', 'Syne', 'Urbanist', 'Work Sans',
    ];

    private readonly string $folder;

    public function __construct(string $images)
    {
        $this->folder = rtrim($images, '/') . '/' . rtrim(Images::OWN, '/');
    }

    /**
     * @return array{0: string, 1: list<array{file: string, weight: string, range: string}>} name of the font, and its files
     * @throws InvalidValue
     */
    public function install(string $asked): array
    {
        $asked = trim((string) preg_replace('/\s+/', ' ', $asked));
        if (!preg_match('/^[A-Za-z0-9 ]{2,60}$/', $asked)) {
            throw new InvalidValue('font_name');
        }
        $faces = [];
        foreach (array_unique([$asked, ucwords($asked)]) as $name) {
            foreach (self::WEIGHTS as $weights) {
                $faces = self::faces(self::ask(self::STYLES . str_replace(' ', '+', $name) . $weights));
                if ($faces) {
                    break 2;
                }
            }
        }
        if (!$faces) {
            throw new InvalidValue('font_unknown', ['name' => $asked]);
        }
        // Everything arrives before anything is written.
        $contents = [];
        foreach ($faces as $face) {
            $contents[$face['address']] ??= self::ask($face['address']);
            if (!str_starts_with((string) $contents[$face['address']], 'wOF2')) {
                throw new InvalidValue('font_down');
            }
        }
        if (!is_dir($this->folder)) {
            mkdir($this->folder, 0700, true);
        }
        $files = [];
        foreach ($faces as $face) {
            $content = $contents[$face['address']];
            $file = 'font-' . strtolower(str_replace(' ', '-', $name)) . '-' . substr(sha1($content), 0, 12) . '.woff2';
            file_put_contents("$this->folder/$file", $content);
            $files[] = ['file' => $file, 'weight' => $face['weight'], 'range' => $face['range']];
        }
        return [$name, $files];
    }

    /** @param array<string> $files @return int kilobytes */
    public function size(array $files): int
    {
        return (int) ceil(array_sum(array_map(
            fn (string $file): int => is_file("$this->folder/$file") ? (int) filesize("$this->folder/$file") : 0,
            array_unique($files)
        )) / 1024);
    }

    /** @param array<string> $files */
    public function delete(array $files): void
    {
        foreach ($files as $file) {
            if (preg_match('/^font-[a-z0-9-]+\.woff2$/', $file) && is_file("$this->folder/$file")) {
                unlink("$this->folder/$file");
            }
        }
    }

    /**
     * Reads the styles of Google. They are written again in the website, so only what is expected goes on.
     *
     * @return list<array{address: string, weight: string, range: string}>
     */
    public static function faces(?string $css): array
    {
        preg_match_all('~(?:/\*\s*([\w\[\]-]+)\s*\*/\s*)?@font-face\s*{([^}]*)}~', (string) $css, $blocks, PREG_SET_ORDER);
        $hasScripts = array_filter(array_column($blocks, 1)) !== [];
        $faces = [];
        foreach ($blocks as [, $script, $rules]) {
            // The parts without the name of a script are left out when others have it.
            if (!in_array($script, $hasScripts ? self::SCRIPTS : [''], true)) {
                continue;
            }
            $isKnown = preg_match('~src:\s*url\((' . preg_quote(self::FILES, '~') . '[\w./-]+)\)~', $rules, $address)
                && preg_match('~font-weight:\s*(\d{3}(?: \d{3})?);~', $rules, $weight);
            if ($isKnown) {
                $range = preg_match('~unicode-range:\s*([U+0-9A-F?, -]+);~i', $rules, $match) ? str_replace(' ', '', $match[1]) : '';
                $faces[] = ['address' => $address[1], 'weight' => $weight[1], 'range' => $range];
            }
        }
        return $faces;
    }

    /** @throws InvalidValue when Google does not answer */
    private static function ask(string $address): ?string
    {
        $handle = curl_init($address);
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => self::AGENT,
            CURLOPT_CONNECTTIMEOUT => self::SECONDS, CURLOPT_TIMEOUT => self::SECONDS, CURLOPT_ENCODING => '',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static fn ($handle, int $size, int $received): int => (int) ($received > self::MAX_BYTES),
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        if (!is_string($body) || $status >= 500 || $status === 429) {
            throw new InvalidValue('font_down');
        }
        return $status === 200 ? $body : null;
    }
}
