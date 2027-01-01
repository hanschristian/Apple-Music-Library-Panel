<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

use DateTimeImmutable;
use RuntimeException;

/**
 * Lines of the access log of the web server, in the "combined" format of Apache and nginx: from the
 * files of the past months, when the server keeps them, then from the one that is waiting to go to
 * them, and then from the one that is being written.
 */
final class AccessLog
{
    private const LINE = '~^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) \S+ "([^"]*)" "([^"]*)"~';

    /** Bytes that are read at a time from the end, and at most. */
    private const PART = 262144;
    private const MOST = 8388608;

    /**
     * @param string $current file that is being written
     * @param string $archive file of each month, compressed or not. {month} is its name, such as Dec-2026
     * @param string $rotated file where the server leaves the lines between one and the other
     */
    public function __construct(
        private readonly string $current,
        private readonly string $archive = '',
        private readonly string $rotated = '',
    ) {
    }

    /**
     * The requests of a folder of the website, after a moment and up to another one.
     *
     * @return iterable<array{address: string, time: int, method: string, target: string, status: int, referrer: string, agent: string}>
     */
    public function read(string $folder, int $after, int $until): iterable
    {
        if (!is_readable($this->current)) {
            throw new RuntimeException('The access log cannot be read. Check access_log in config.ini.');
        }
        $files = $this->archives($after, $until);
        if ($this->rotated !== '' && is_readable($this->rotated)) {
            $files[] = $this->rotated;
        }
        $files[] = $this->current;
        $before = self::sizes($files);
        // The server copies the lines to the next file before it deletes them, so for a while they can
        // be in both. When the first line of a file is also in one before it, they are the same from there
        // to the end of that one, and are skipped the second time.
        $first = array_map(self::firstLine(...), $files);
        $skip = [];
        foreach ($files as $i => $file) {
            $next = array_diff_key(array_filter(array_slice($first, $i + 1, preserve_keys: true)), $skip);
            $copies = [];
            foreach (self::lines($file) as $number => $line) {
                foreach (array_keys($next, $line, true) as $copy) {
                    $copies[$copy] ??= $number;
                }
                if ($number >= ($skip[$i] ?? 0) && str_contains($line, " $folder") && $request = self::request($line, $after, $until)) {
                    yield $request;
                }
            }
            foreach ($copies as $copy => $start) {
                $skip[$copy] = $number + 1 - $start;
            }
        }
        // The server can move lines from one file to another in the meantime, and some would be lost.
        $now = self::sizes($files);
        $current = array_pop($now);
        if ($current < array_pop($before) || $now !== $before) {
            throw new RuntimeException('The server was moving the access log. Nothing was read; the next time it will be.');
        }
    }

    /**
     * The requests of a folder of the website since a moment, from the end of the file that is being written.
     *
     * @return list<array{address: string, time: int, method: string, target: string, status: int, referrer: string, agent: string}>|null
     *     null when it cannot be read
     */
    public function last(string $folder, int $since): ?array
    {
        $file = is_readable($this->current) ? @fopen($this->current, 'r') : false;
        if ($file === false) {
            return null;
        }
        $start = $size = (int) fstat($file)['size'];
        do {
            $start = max(0, $start - self::PART);
            fseek($file, $start);
            // The first line of a part is not complete.
            $first = $start > 0 ? fgets($file) : '';
            $line = (string) fgets($file);
            $isEnough = $start === 0 || $size - $start >= self::MOST
                || (preg_match(self::LINE, $line) && self::request($line, $since, PHP_INT_MAX) === null);
        } while (!$isEnough);
        fseek($file, $start + strlen((string) $first));
        $requests = [];
        while (($line = fgets($file)) !== false) {
            if (str_contains($line, " $folder") && $request = self::request($line, $since, PHP_INT_MAX)) {
                $requests[] = $request;
            }
        }
        fclose($file);
        return array_values(array_filter($requests, static fn (array $r): bool => str_starts_with($r['target'], $folder)));
    }

    /** @return iterable<string> */
    private static function lines(string $file): iterable
    {
        $lines = @gzopen($file, 'r');
        if ($lines === false) {
            throw new RuntimeException('A file of the access log cannot be opened.');
        }
        while (($line = gzgets($lines)) !== false) {
            yield $line;
        }
        gzclose($lines);
    }

    private static function firstLine(string $file): ?string
    {
        foreach (self::lines($file) as $line) {
            return $line;
        }
        return null;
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
