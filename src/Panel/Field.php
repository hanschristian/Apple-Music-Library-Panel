<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use DateTimeZone;

/** One setting that can be edited: its type, its limits and its default value. */
final class Field
{
    /** What browsers say that they are. Who blocked a part of it would leave out people. */
    private const BROWSERS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:150.0; Macintosh; Intel Mac OS X 10_15_7; iPhone; '
        . 'iPad; CPU iPhone OS 18_0 like Mac OS X; X11; CrOS x86_64; Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) '
        . 'Gecko/20100101 Firefox/150.0 FxiOS/150.0 Chrome/150.0.0.0 CriOS/150.0 Version/18.0 Mobile/15E148 Safari/537.36 '
        . 'Edg/150.0 EdgA/150.0 EdgiOS/150.0 OPR/120.0 SamsungBrowser/28.0 Vivaldi/7.0';

    /**
     * @param string $type text, html, zone, whole, decimal, switch, choice, choices, bots, words, rules, code, colour, length, stops or spots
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
        if (in_array($this->type, ['choices', 'bots', 'stops', 'spots'], true)) {
            $input = is_array($input) ? $input : [];
            return match ($this->type) {
                'choices' => array_values(array_intersect($this->options, $input))
                    ?: ($this->isRequired ? throw new InvalidValue('choose_one') : []),
                'bots' => self::bots($input),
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
            'words' => self::words($text, (int) $this->most),
            'rules' => self::rules(is_string($input) ? $input : '', (int) $this->most),
            'code' => self::code($text),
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

    /** One word or sentence in each line. Shorter ones would be inside many others. @return list<string> */
    private static function words(string $text, int $most): array
    {
        $lines = array_map(static fn (string $line): string => mb_substr(trim($line), 0, 100), explode("\n", $text));
        $words = array_filter($lines, static fn (string $line): bool => mb_strlen($line) > 2 || preg_match('/^\p{Lo}+$/u', $line));
        return array_slice(array_values(array_unique($words)), 0, $most);
    }

    /** Lines of robots.txt. */
    private static function rules(string $text, int $most): string
    {
        $lines = array_map(trim(...), explode("\n", mb_substr($text, 0, $most)));
        foreach ($lines as $line) {
            if (!preg_match('/^(#[^\x00-\x08\x0B-\x1F\x7F]*|(user-agent|allow|disallow|crawl-delay|sitemap)\s*:[^\x00-\x1F\x7F]*)?$/i', $line)) {
                throw new InvalidValue('robots_rule', ['line' => mb_substr(mb_scrub($line), 0, 60)]);
            }
        }
        return trim(implode("\n", $lines));
    }

    /** The code of a service that asks for one. Its whole <meta> can be pasted. */
    private static function code(string $text): string
    {
        $text = preg_match('/\bcontent\s*=\s*["\']?([^"\'\s>]+)/i', $text, $match) ? $match[1] : $text;
        return preg_match('/^[\w=.:+\/-]{0,200}$/', $text) ? $text : throw new InvalidValue('code_meta');
    }

    /**
     * Names of bots. Each text can have several, separated by commas.
     *
     * @param array<mixed> $texts
     * @return list<string>
     */
    private static function bots(array $texts): array
    {
        $names = [];
        foreach (explode(',', implode(',', array_filter($texts, is_string(...)))) as $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            if (!self::isBot($name)) {
                throw new InvalidValue('bot', ['name' => mb_substr(mb_scrub($name), 0, 40)]);
            }
            $names[strtolower($name)] ??= $name;
        }
        return array_slice(array_values($names), 0, 100);
    }

    /** Whether it can be blocked without leaving out people. */
    public static function isBot(string $name): bool
    {
        return preg_match('/^[\w.-]{3,40}$/', $name) && stripos(self::BROWSERS, $name) === false;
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
