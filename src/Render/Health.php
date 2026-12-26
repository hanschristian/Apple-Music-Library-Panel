<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Config;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\VisitStore;
use MusicLibrary\Sync\Backup;
use Throwable;

/** Whether each part of the installation works. The answer is public, so it only says yes or no. */
final class Health
{
    /** Seconds after which the cron jobs of every hour and of every day are late. */
    private const HOURLY = 3 * 3600;
    private const DAILY = 50 * 3600;

    public function __construct(private readonly Config $config)
    {
    }

    /** @return array<string, bool> only the parts that are set up */
    public function checks(int $now): array
    {
        $storage = fn (string $name): string => $this->config->get('storage', $name);
        $checks = [
            'database' => fn (): bool => is_file($storage('database'))
                && (int) (new Db($storage('database')))->value('SELECT COUNT(*) FROM songs WHERE removed_at IS NULL') > 0,
            'images' => fn (): bool => is_dir($storage('images')) && is_writable($storage('images')),
            'cache' => fn (): bool => is_dir($storage('cache')) && is_writable($storage('cache')),
            'panel' => fn (): bool => strlen($this->config->get('security', 'session_secret')) >= 32,
        ];
        if ($storage('analytics') !== '' && $storage('access_log') !== '') {
            $checks['analytics'] = fn (): bool => is_file($storage('analytics'))
                && (int) (new VisitStore(new Db($storage('analytics'))))->get('read_at') > $now - self::HOURLY;
        }
        if ($this->config->get('backup', 'folder') !== '') {
            $checks['backup'] = fn (): bool => Backup::lastAt($this->config->get('backup', 'folder')) > $now - self::DAILY;
        }
        return array_map(static function (callable $check): bool {
            try {
                return $check();
            } catch (Throwable $error) {
                error_log((string) $error);
                return false;
            }
        }, $checks);
    }
}
