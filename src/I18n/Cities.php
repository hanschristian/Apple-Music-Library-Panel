<?php
declare(strict_types=1);

namespace MusicLibrary\I18n;

use MusicLibrary\Sync\Text;

/**
 * Cities of the world with more than 1,000 people, from GeoNames (docs/website.md). Each country has a file in cities/,
 * made by tools/places.php, with one city on each line, the largest first: name, what else it is called, region, latitude,
 * longitude and thousands of people.
 *
 * A city is written by its name in its country. When there are several with that name, its region goes after it, as in
 * "Springfield, Missouri".
 */
final class Cities
{
    private const FOLDER = __DIR__ . '/cities/';

    /** @var array<string, string> lines by code of the country */
    private array $lines = [];

    /** @var array<string, string>|null continent by code of the country */
    private static ?array $continents = null;

    /**
     * Where a station is, when its city is one and only one.
     *
     * @param array<string, mixed> $station
     * @return array{name: string, others: string, region: string, code: string, latitude: float, longitude: float, people: int}|null
     */
    public function of(array $station): ?array
    {
        $found = $this->find((string) $station['city'], (string) $station['country']);
        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * Cities that have a name, the largest first.
     *
     * @param string $city with its region or without it
     * @param string $country English name. Empty: any
     * @return list<array{name: string, others: string, region: string, code: string, latitude: float, longitude: float, people: int}>
     */
    public function find(string $city, string $country): array
    {
        [$name, $region] = array_map(Text::words(...), explode(',', $city, 2) + ['', '']);
        if ($name === '') {
            return [];
        }
        $found = $this->search(preg_quote($name, '/') . '(?=[\t|])', $country);
        if ($region !== '') {
            $found = array_filter($found, static fn (array $c): bool => Text::words($c['region']) === $region);
        }
        // Another city can have had this name, or have it in another language.
        $called = array_filter($found, static fn (array $c): bool => Text::words($c['name']) === $name);
        return array_values($called ?: $found);
    }

    /**
     * Cities whose name starts with some letters, as they are written.
     *
     * @param string $country English name. Empty: any, and it goes after the city
     * @param string $language of the name of the country
     * @return array<string, string> the other name that starts so, if it is that one, by city
     */
    public function suggest(string $start, string $country, string $language, int $limit): array
    {
        $start = Text::words($start);
        if ($start === '') {
            return [];
        }
        $names = $others = [];
        foreach ($this->search(preg_quote($start, '/'), $country) as $city) {
            str_starts_with(Text::words($city['name']), $start) ? $names[] = $city : $others[] = $city;
        }
        $suggested = [];
        foreach (array_slice([...$names, ...$others], 0, $limit) as $city) {
            $isName = str_starts_with(Text::words($city['name']), $start);
            $other = $isName ? [] : array_filter(explode('|', $city['others']), static fn (string $o): bool => str_starts_with($o, $start));
            $suggested[$this->write($city, $country === '' ? $language : null)] = (string) reset($other);
        }
        return $suggested;
    }

    /**
     * @param array<string, mixed> $city from find()
     * @param string|null $language of the name of its country. Null: without it
     */
    public function write(array $city, ?string $language = null): string
    {
        $country = (string) Names::country($city['code']);
        $isOne = count($this->find($city['name'], $country)) === 1;
        return implode(', ', array_filter([
            $city['name'], $isOne ? '' : $city['region'], $language === null ? '' : Names::in($language, 'country', $country),
        ]));
    }

    /**
     * Takes the country out of a city that has been written with it.
     *
     * @return array{string, string} city and English name of the country
     */
    public function split(string $city, string $country): array
    {
        $parts = array_map(trim(...), explode(',', $city));
        $last = count($parts) > 1 ? Names::countryCalled($parts[count($parts) - 1]) : null;
        if ($last !== null && ($country === '' || $country === $last)) {
            return [implode(', ', array_slice($parts, 0, -1)), $last];
        }
        if ($country === '' && count($found = $this->find($city, '')) === 1) {
            return [$city, (string) Names::country($found[0]['code'])];
        }
        return [$city, $country];
    }

    public function continent(string $code): string
    {
        self::$continents ??= require __DIR__ . '/continents.php';
        return self::$continents[$code] ?? '';
    }

    /** @param string $name regular expression of the start of a name @return list<array<string, mixed>> */
    private function search(string $name, string $country): array
    {
        $codes = $country === '' ? array_map(static fn (string $f): string => basename($f, '.gz'), glob(self::FOLDER . '*.gz') ?: [])
            : array_filter([Names::codes('country')[$country] ?? '']);
        $found = [];
        foreach ($codes as $code) {
            preg_match_all("/^(?:$name|[^\\t\\n]*\\t(?:[^\\t\\n]*\\|)?$name).*$/mi", $this->lines($code), $matches);
            foreach ($matches[0] as $line) {
                [$city, $others, $region, $latitude, $longitude, $people] = explode("\t", $line);
                $found[] = [
                    'name' => $city, 'others' => $others, 'region' => $region, 'code' => $code, 'latitude' => (float) $latitude,
                    'longitude' => (float) $longitude, 'people' => (int) $people,
                ];
            }
        }
        usort($found, static fn (array $a, array $b): int => $b['people'] <=> $a['people']);
        return $found;
    }

    private function lines(string $code): string
    {
        $file = self::FOLDER . "$code.gz";
        return $this->lines[$code] ??= is_file($file) ? (string) gzdecode((string) file_get_contents($file)) : '';
    }
}
