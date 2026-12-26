<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use DateTimeZone;

/** One setting that can be edited: its type, its limits and its default value. */
final class Field
{
    /**
     * @param string $type text, html, zone, whole, decimal, switch, choice, choices, colour, length, stops or spots
     * @param list<string> $options of choice and choices
     */
    public function __construct(
        public readonly string $type,
        public readonly mixed $default = null,
        public readonly float $least = 0,
        public readonly float $most = 0,
        public readonly array $options = [],
        public readonly bool $isRequired = false,
    ) {
    }

    /**
     * The value to save, from what the form has.
     *
     * @throws InvalidValue
     */
    public function read(mixed $input): mixed
    {
        if (in_array($this->type, ['choices', 'stops', 'spots'], true)) {
            $input = is_array($input) ? $input : [];
            return match ($this->type) {
                'choices' => array_values(array_intersect($this->options, $input))
                    ?: ($this->isRequired ? throw new InvalidValue('choose_one') : []),
                'stops' => $this->stops($input),
                'spots' => $this->spots($input),
            };
        }
        $text = is_string($input) ? trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $input)) : '';
        if ($text === '' && $this->isRequired) {
            throw new InvalidValue('required');
        }
        return match ($this->type) {
            'html' => HtmlCleaner::clean(mb_substr($text, 0, (int) $this->most)),
            'text' => mb_substr((string) preg_replace('/\s+/u', ' ', $text), 0, (int) $this->most),
            'zone' => in_array($text, DateTimeZone::listIdentifiers(), true) ? $text : throw new InvalidValue('zone'),
            'whole' => (int) self::number($text, $this->least, $this->most, true),
            'decimal' => self::number($text, $this->least, $this->most),
            'switch' => $text === '1',
            'choice' => in_array($text, $this->options, true) ? $this->likeDefault($text) : throw new InvalidValue('choice'),
            'colour' => self::colour($text),
            'length' => preg_match('/^\d{1,4}(\.\d{1,3})?(px|rem|em|%)$/', $text) ? $text : throw new InvalidValue('length'),
        };
    }

    /** A choice between numbers is saved as a number. */
    private function likeDefault(string $text): string|int
    {
        return is_int($this->default) ? (int) $text : $text;
    }

    /**
     * Stops of a gradient. The ones without a position are left out.
     *
     * @param array<mixed> $rows
     * @return list<list<string|int>>
     */
    private function stops(array $rows): array
    {
        $stops = [];
        foreach ($rows as $row) {
            if (is_array($row) && trim((string) ($row['at'] ?? '')) !== '') {
                $stops[] = [
                    self::colour((string) ($row['colour'] ?? '')),
                    (int) self::number((string) $row['at'], 0, 100, true),
                    (int) self::number((string) ($row['opacity'] ?? '100'), 0, 100, true),
                ];
            }
        }
        if (count($stops) < $this->least || count($stops) > $this->most) {
            throw new InvalidValue('stops', ['min' => (int) $this->least, 'max' => (int) $this->most]);
        }
        usort($stops, static fn (array $a, array $b): int => $a[1] <=> $b[1]);
        return $stops;
    }

    /**
     * Spots of light. The ones without a size are left out.
     *
     * @param array<mixed> $rows
     * @return list<array<string, string|int>>
     */
    private function spots(array $rows): array
    {
        $spots = [];
        foreach ($rows as $row) {
            if (is_array($row) && trim((string) ($row['size'] ?? '')) !== '') {
                $spots[] = [
                    'color' => self::colour((string) ($row['colour'] ?? '')),
                    'x' => (int) self::number((string) ($row['x'] ?? ''), 0, 100, true),
                    'y' => (int) self::number((string) ($row['y'] ?? ''), 0, 100, true),
                    'size' => (int) self::number((string) $row['size'], 50, 2000, true),
                    'opacity' => (int) self::number((string) ($row['opacity'] ?? ''), 0, 100, true),
                ];
            }
        }
        return array_slice($spots, 0, (int) $this->most);
    }

    private static function colour(string $text): string
    {
        return preg_match('/^#[0-9a-f]{6}$/i', $text) ? strtolower($text) : throw new InvalidValue('colour');
    }

    private static function number(string $text, float $least, float $most, bool $isWhole = false): float
    {
        $text = str_replace(',', '.', trim($text));
        if (!is_numeric($text) || $text < $least || $text > $most || ($isWhole && (float) $text !== floor((float) $text))) {
            throw new InvalidValue('number', ['min' => $least, 'max' => $most]);
        }
        return (float) $text;
    }
}
