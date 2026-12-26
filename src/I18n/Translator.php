<?php
declare(strict_types=1);

namespace MusicLibrary\I18n;

use Collator;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use NumberFormatter;

/** Texts of the interface, and numbers, dates and names, in one language. It returns plain text. */
final class Translator
{
    public readonly string $locale;

    /** @var array<string, string|list<string>> */
    private readonly array $texts;

    private readonly DateTimeZone $zone;

    private ?IntlDatePatternGenerator $patterns = null;

    /** @var array<string, IntlDateFormatter> */
    private array $dates = [];

    /** @var array<int, NumberFormatter> */
    private array $numbers = [];

    public function __construct(public readonly string $language, string $timezone = 'UTC')
    {
        $this->texts = require dirname(__DIR__, 2) . "/languages/$language.php";
        $this->locale = Languages::locale($language);
        $this->zone = new DateTimeZone($timezone);
    }

    /** @param array<string, string|int> $values of the {placeholders} */
    public function t(string $key, array $values = []): string
    {
        return $this->fill((string) ($this->texts[$key] ?? $key), $values);
    }

    /** A number of things, in singular or plural. */
    public function n(string $key, int $count): string
    {
        $forms = (array) ($this->texts[$key] ?? $key);
        return $this->fill($forms[$this->form($count)] ?? end($forms), ['n' => $this->number($count)]);
    }

    public function has(string $key): bool
    {
        return isset($this->texts[$key]);
    }

    /** @return array<string, string> texts whose key starts with the prefix, without it */
    public function section(string $prefix): array
    {
        $section = [];
        foreach ($this->texts as $key => $text) {
            if (str_starts_with($key, $prefix)) {
                $section[substr($key, strlen($prefix))] = $text;
            }
        }
        return $section;
    }

    public function number(int|float $number, int $decimals = 0): string
    {
        if (!isset($this->numbers[$decimals])) {
            $format = new NumberFormatter($this->locale, NumberFormatter::DECIMAL);
            $format->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);
            $this->numbers[$decimals] = $format;
        }
        return (string) $this->numbers[$decimals]->format($number);
    }

    /** A part of a total: 12.5%. */
    public function percent(int|float $part, int|float $total): string
    {
        $format = new NumberFormatter($this->locale, NumberFormatter::PERCENT);
        $format->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 1);
        return (string) $format->format($total > 0 ? $part / $total : 0);
    }

    /**
     * Puts the rows in the alphabetical order of the language.
     *
     * @param array<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public function sorted(array $rows, string $column): array
    {
        $collator = new Collator($this->locale);
        usort($rows, static fn (array $a, array $b): int => (int) $collator->compare($a[$column], $b[$column]));
        return $rows;
    }

    public function date(int $time): string
    {
        return $this->pattern('yMMMd', $time);
    }

    public function dateTime(int $time): string
    {
        return $this->date($time) . ', ' . (new DateTimeImmutable("@$time"))->setTimezone($this->zone)->format('H:i');
    }

    public function dayMonth(int $time): string
    {
        return $this->pattern('MMMMd', $time);
    }

    /** @param string $month such as 2026-12 */
    public function month(string $month, bool $withYear = true): string
    {
        $time = (new DateTimeImmutable("$month-15", $this->zone))->getTimestamp();
        return $this->pattern($withYear ? 'yMMM' : 'MMM', $time);
    }

    /** Length of a song: 3:07 or 1:02:45. */
    public function length(?float $seconds): string
    {
        $seconds = (int) round($seconds ?? 0);
        if ($seconds === 0) {
            return '';
        }
        return $seconds < 3600
            ? sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60)
            : sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }

    /** Length of many songs, in days, hours and minutes. */
    public function totalLength(?float $seconds): string
    {
        $minutes = max(1, (int) round(($seconds ?? 0) / 60));
        [$days, $hours, $minutes] = [intdiv($minutes, 1440), intdiv($minutes % 1440, 60), $minutes % 60];
        return implode(' ', array_filter([
            $days ? $this->n('units.day', $days) : '',
            $hours ? $this->t('time.hours', ['n' => $this->number($hours)]) : '',
            $minutes && !$days ? $this->t('time.minutes', ['n' => $this->number($minutes)]) : '',
        ]));
    }

    /** Name of a genre, grouping, language or country. */
    public function term(string $kind, string $name): string
    {
        if ($kind === 'language' && $this->has("language_names.$name")) {
            return $this->t("language_names.$name");
        }
        return in_array($kind, ['country', 'language'], true) ? Names::in($this->language, $kind, $name) : $name;
    }

    /** @param string $decade such as 1960s */
    public function decade(string $decade): string
    {
        return $this->t('decade', ['n' => substr($decade, 0, -1)]);
    }

    /** @param array<string, mixed> $song */
    public function file(array $song): string
    {
        return implode(' · ', array_filter([
            $song['codec'],
            $song['bitrate'] ? $this->number($song['bitrate']) . ' kbps' : '',
            $song['sample_rate'] ? $this->number($song['sample_rate'] / 1000, 1) . ' kHz' : '',
            $song['size'] ? $this->number($song['size'] / 1048576, 1) . ' MB' : '',
        ]));
    }

    private function form(int $count): int
    {
        return match ($this->language) {
            'ja' => 0,
            'fr' => $count > 1 ? 1 : 0,
            default => $count === 1 ? 0 : 1,
        };
    }

    private function pattern(string $skeleton, int $time): string
    {
        $this->patterns ??= new IntlDatePatternGenerator($this->locale);
        $this->dates[$skeleton] ??= new IntlDateFormatter(
            $this->locale,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $this->zone,
            null,
            (string) $this->patterns->getBestPattern($skeleton)
        );
        return (string) $this->dates[$skeleton]->format($time);
    }

    /** @param array<string, string|int> $values */
    private function fill(string $text, array $values): string
    {
        $marks = [];
        foreach ($values as $name => $value) {
            $marks["{{$name}}"] = (string) $value;
        }
        return strtr($text, $marks);
    }
}
