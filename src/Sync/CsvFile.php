<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use UnexpectedValueException;

/** Songs of a CSV file. The first line has the names of the fields of docs/import-format.md. */
final class CsvFile implements Source
{
    private const WHOLE = [
        'year', 'original_year', 'track', 'track_total', 'disc', 'disc_total', 'bpm', 'bitrate', 'sample_rate', 'size',
        'play_count', 'skip_count', 'rating',
    ];
    private const DATES = ['added_at', 'last_played_at'];
    private const SWITCHES = ['has_cover', 'loved', 'album_loved', 'compilation'];
    private const NO = ['', '0', 'no', 'false'];

    public function __construct(private readonly string $file)
    {
    }

    public function has(string $kind): bool
    {
        return $kind === 'songs';
    }

    public function records(string $kind): iterable
    {
        if (!$this->has($kind)) {
            return;
        }
        $handle = fopen($this->file, 'rb');
        try {
            // Some programs write a mark before the first letter.
            $first = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($handle));
            $separator = self::separator($first);
            $names = array_map(
                static fn (?string $name): string => strtolower(trim((string) $name)),
                str_getcsv($first, $separator, '"', '')
            );
            for ($number = 2; ($values = fgetcsv($handle, null, $separator, '"', '')) !== false; $number++) {
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($names)) {
                    throw new UnexpectedValueException("Song $number of the CSV file does not have the columns of the first line.");
                }
                yield self::record(array_combine($names, $values), $number);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<string, ?string> $values
     * @return array<string, mixed>
     */
    private static function record(array $values, int $number): array
    {
        $record = [];
        foreach ($values as $name => $value) {
            $value = trim((string) $value);
            if ($name === '' || $value === '') {
                continue;
            }
            $record[$name] = match (true) {
                in_array($name, self::SWITCHES, true) => !in_array(strtolower($value), self::NO, true),
                in_array($name, self::DATES, true) => self::date($value, $number),
                in_array($name, self::WHOLE, true) => (int) self::number($value, $number),
                $name === 'length' => (float) self::number($value, $number),
                default => $value,
            };
        }
        if (isset($record['artist'])) {
            $record['album_artist'] ??= $record['artist'];
        }
        return $record + ['id' => self::id($record)];
    }

    /** The same song has the same ID in every import, as long as these fields do not change. */
    private static function id(array $record): string
    {
        $hash = sha1(json_encode(array_map(
            static fn (string $name): string => Text::fold((string) ($record[$name] ?? '')),
            ['album_artist', 'album', 'disc', 'track', 'artist', 'title']
        ), JSON_THROW_ON_ERROR));
        // Version 5 of the UUID: made from a hash.
        return implode('-', [
            substr($hash, 0, 8), substr($hash, 8, 4), '5' . substr($hash, 13, 3), 'a' . substr($hash, 17, 3), substr($hash, 20, 12),
        ]);
    }

    private static function number(string $value, int $number): string
    {
        return is_numeric($value) ? $value
            : throw new UnexpectedValueException("Song $number of the CSV file: \"$value\" is not a number.");
    }

    /** Unix seconds, or a date such as 2026-12-31 or 2026-12-31 18:30, in UTC. */
    private static function date(string $value, int $number): int
    {
        $time = ctype_digit($value) && strlen($value) > 8 ? (int) $value : strtotime("$value UTC");
        return $time === false
            ? throw new UnexpectedValueException("Song $number of the CSV file: \"$value\" is not a date.")
            : $time;
    }

    private static function separator(string $line): string
    {
        $counts = array_map(static fn (string $s): int => substr_count($line, $s), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);
        return (string) array_key_first($counts);
    }
}
