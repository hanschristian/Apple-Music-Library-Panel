<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

use DateTimeImmutable;
use RuntimeException;

/**
 * Lines of the access log of the web server, in the "combined" format of Apache and nginx: from the
 * files of the past months, when the server keeps them, and then from the one that is being written.
 */
final class AccessLog
{
    private const LINE = '~^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) \S+ "([^"]*)" "([^"]*)"~';

    /**
     * @param string $current file that is being written
     * @param string $archive file of each month, compressed or not. {month} is its name, such as Dec-2026
     */
    public function __construct(private readonly string $current, private readonly string $archive = '')
    {
    }

    /**
     * The requests of a folder of the website, after a moment and up to another one.
     *
     * @return iterable<array{address: string, time: int, method: string, target: string, status: int, referrer: string, agent: string}>
     */
    public function read(string $folder, int $after, int $until): iterable
    {
        $archives = $this->archives($after, $until);
        if (!is_readable($this->current)) {
            throw new RuntimeException('The access log cannot be read. Check access_log in config.ini.');
        }
        $before = self::sizes([...$archives, $this->current]);
        foreach ([...$archives, $this->current] as $file) {
            $lines = gzopen($file, 'r');
            if ($lines === false) {
                throw new RuntimeException('A file of the access log cannot be opened.');
            }
            while (($line = gzgets($lines)) !== false) {
                if (str_contains($line, " $folder") && $request = self::request($line, $after, $until)) {
                    yield $request;
                }
            }
            gzclose($lines);
        }
        // The server can move lines from one file to another in the meantime, and some would be lost.
        $now = self::sizes([...$archives, $this->current]);
        $last = array_key_last($now);
        if (array_diff_key($now, [$last => 0]) !== array_diff_key($before, [$last => 0]) || $now[$last] < $before[$last]) {
            throw new RuntimeException('The server was moving the access log. Nothing was read; the next time it will be.');
        }
    }

    /** @return array<string, mixed>|null */
    private static function request(string $line, int $after, int $until): ?array
    {
        $line = mb_check_encoding($line, 'UTF-8') ? $line : mb_scrub($line, 'UTF-8');
        if (!preg_match(self::LINE, $line, $match)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('d/M/Y:H:i:s O', $match[2]);
        $time = $date ? $date->getTimestamp() : 0;
        return $time <= $after || $time > $until ? null : [
            'address' => $match[1], 'time' => $time, 'method' => $match[3], 'target' => $match[4],
            'status' => (int) $match[5], 'referrer' => $match[6], 'agent' => $match[7],
        ];
    }

    /** @return list<string> the files that exist of the months of a period */
    private function archives(int $after, int $until): array
    {
        if ($this->archive === '') {
            return [];
        }
        $files = [];
        // One more day on each side: the server can be in another time zone.
        $month = new DateTimeImmutable(gmdate('Y-m-01', $after - 86400));
        $last = gmdate('Y-m', $until + 86400);
        for (; $month->format('Y-m') <= $last; $month = $month->modify('+1 month')) {
            $files[] = str_replace('{month}', $month->format('M-Y'), $this->archive);
        }
        return array_values(array_filter(array_unique($files), is_readable(...)));
    }

    /**
     * @param list<string> $files
     * @return list<int|false>
     */
    private static function sizes(array $files): array
    {
        clearstatcache();
        return array_map(filesize(...), $files);
    }
}
