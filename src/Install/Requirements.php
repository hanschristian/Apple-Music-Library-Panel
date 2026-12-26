<?php
declare(strict_types=1);

namespace MusicLibrary\Install;

use PDO;
use PDOException;

/** What the server needs before the website can be installed. */
final class Requirements
{
    /** The extension Phar is only for the backups. */
    private const EXTENSIONS = ['curl', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'zlib'];

    private const SQLITE = '3.34.0';

    /**
     * @param string $home folder of the settings and the data
     * @param string $public folder that the web server shows, or empty when it is not known
     * @param bool $isSafe the page was asked for with HTTPS, or from this computer
     */
    public function __construct(
        private readonly string $home,
        private readonly string $public,
        private readonly bool $isSafe,
    ) {
    }

    /** @return array<string, array{ok: bool, needed: bool, value: string}> by name. The value is what was found */
    public function checks(): array
    {
        $missing = array_filter(self::EXTENSIONS, static fn (string $name): bool => !extension_loaded($name));
        $sqlite = self::sqlite();
        return [
            'php' => ['ok' => PHP_VERSION_ID >= 80100, 'needed' => true, 'value' => PHP_VERSION],
            'extensions' => ['ok' => !$missing, 'needed' => true, 'value' => implode(', ', $missing ?: self::EXTENSIONS)],
            'sqlite' => ['ok' => $sqlite !== null, 'needed' => true, 'value' => (string) $sqlite],
            'folder' => ['ok' => is_writable($this->home), 'needed' => true, 'value' => $this->home],
            'private' => ['ok' => !$this->isShown(), 'needed' => true, 'value' => $this->home],
            'https' => ['ok' => $this->isSafe, 'needed' => false, 'value' => ''],
        ];
    }

    public function areMet(): bool
    {
        foreach ($this->checks() as $check) {
            if ($check['needed'] && !$check['ok']) {
                return false;
            }
        }
        return true;
    }

    /** Version of SQLite, or null when it does not have what the search needs. */
    private static function sqlite(): ?string
    {
        if (!extension_loaded('pdo_sqlite')) {
            return null;
        }
        try {
            $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('CREATE VIRTUAL TABLE search USING fts5 (text)');
        } catch (PDOException) {
            return null;
        }
        $version = (string) $pdo->query('SELECT sqlite_version()')->fetchColumn();
        return version_compare($version, self::SQLITE, '>=') ? $version : null;
    }

    /** Whether the folder with the settings and the database is inside the public one. */
    private function isShown(): bool
    {
        $public = $this->public === '' ? false : realpath($this->public);
        $home = realpath($this->home) ?: $this->home;
        return $public !== false && str_starts_with("$home/", rtrim($public, '/') . '/');
    }
}
