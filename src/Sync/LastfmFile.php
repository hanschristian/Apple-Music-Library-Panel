<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use JsonException;
use UnexpectedValueException;

/**
 * Listening history and loved songs of Last.fm, from a JSON export. The library itself stays as it is.
 * The Mac agent reads the same files (agent/lastfm.py).
 */
final class LastfmFile implements Source
{
    /** @var array{plays: list<array<string, mixed>>, loved: list<array<string, mixed>>} */
    private array $records = ['plays' => [], 'loved' => []];

    public function __construct(string $file)
    {
        try {
            $this->read(json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR));
        } catch (JsonException $error) {
            throw new UnexpectedValueException("The export of Last.fm cannot be read: {$error->getMessage()}");
        }
        if (!array_filter($this->records)) {
            throw new UnexpectedValueException('The export of Last.fm has no songs.');
        }
    }

    public function has(string $kind): bool
    {
        return !empty($this->records[$kind]);
    }

    public function records(string $kind): iterable
    {
        return $this->records[$kind] ?? [];
    }

    /** Looks for everything with a name and an artist, wherever it is. */
    private function read(mixed $node): void
    {
        if (!is_array($node)) {
            return;
        }
        if (!isset($node['name'], $node['artist'])) {
            array_map($this->read(...), $node);
            return;
        }
        $artist = self::text($node['artist']);
        $title = self::text($node['name']);
        $at = is_array($node['date'] ?? null) ? (int) ($node['date']['uts'] ?? 0) : 0;
        if ($artist === '' || $title === '') {
            return;
        }
        $record = ['artist' => $artist, 'title' => $title] + ($at > 0 ? ['at' => $at] : []);
        if (!array_key_exists('album', $node)) {
            // Loved songs come without the field of the album.
            $this->records['loved'][] = $record;
        } elseif ($at > 0) {
            // The song that was playing has no date.
            $this->records['plays'][] = $record + ['album' => self::text($node['album']), 'source' => 'lastfm'];
        }
    }

    private static function text(mixed $value): string
    {
        $value = is_array($value) ? ($value['#text'] ?? $value['name'] ?? '') : $value;
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
