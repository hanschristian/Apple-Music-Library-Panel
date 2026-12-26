<?php
declare(strict_types=1);

namespace MusicLibrary;

/**
 * Settings of the installation. Each one is read from the first place that has it:
 * the environment variable MUSIC_<SECTION>_<NAME>, config.ini beside the project folder
 * (or the file named in MUSIC_CONFIG), and config.ini in the project folder.
 */
final class Config
{
    /** @var array<string, array<string, array<string, string>>> */
    private array $files = [];

    /** Whether there is a config.ini, also one that cannot be read. */
    private bool $exists = false;

    public function __construct(?string $root = null)
    {
        $root ??= dirname(__DIR__);
        $outside = getenv('MUSIC_CONFIG') ?: dirname($root) . '/config.ini';
        foreach ([$outside, $root . '/config.ini'] as $file) {
            $this->exists = $this->exists || file_exists($file);
            if (is_readable($file)) {
                $this->files[$file] = parse_ini_file($file, true, INI_SCANNER_RAW) ?: [];
            }
        }
    }

    /** Whether the website is set up. If not, the installer answers. */
    public function isInstalled(): bool
    {
        return $this->exists || $this->get('storage', 'database') !== '';
    }

    /** @return list<string> files that were read */
    public function files(): array
    {
        return array_keys($this->files);
    }

    public function get(string $section, string $name, string $default = ''): string
    {
        $value = getenv(strtoupper("MUSIC_{$section}_{$name}"));
        if ($value !== false && $value !== '') {
            return $value;
        }
        foreach ($this->files as $file) {
            if (($file[$section][$name] ?? '') !== '') {
                return $file[$section][$name];
            }
        }
        return $default;
    }
}
