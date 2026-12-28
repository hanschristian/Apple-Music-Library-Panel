<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\I18n\Cities;
use MusicLibrary\Sync\Text;

/**
 * The radio stations on the map, by their city. The drawing of the world is public/assets/map.svg, which
 * tools/places.php makes with the same projection (Mercator).
 */
final class StationMap
{
    public const WIDTH = 7200;
    public const HEIGHT = 4800;

    /** Latitude of the upper side. */
    private const TOP = 83.0;

    /** Width of a view, compared with its height. */
    private const SHAPE = 2;

    /** Smallest width of a view: some 15 degrees. */
    private const CLOSEST = 300;

    /** Around the cities that are nearest to a side, compared with the width of the view. */
    private const MARGIN = .08;

    /** @var list<array{city: string, country: string, continent: string, x: float, y: float, stations: list<array<string, mixed>>}> */
    public readonly array $cities;

    /** @param list<array<string, mixed>> $stations */
    public function __construct(array $stations, Cities $all)
    {
        $cities = [];
        foreach ($stations as $station) {
            $place = $all->of($station);
            if ($place === null) {
                continue;
            }
            [$x, $y] = self::point($place['latitude'], $place['longitude']);
            $key = "$place[code] $x $y";
            $cities[$key] ??= [
                'city' => $station['city'], 'country' => $station['country'], 'continent' => $all->continent($place['code']),
                'x' => $x, 'y' => $y, 'stations' => [],
            ];
            $cities[$key]['stations'][] = $station;
        }
        usort($cities, static fn (array $a, array $b): int => strcmp(Text::sortKey($a['city']), Text::sortKey($b['city'])));
        $this->cities = $cities;
    }

    /** @return array{float, float} place of the map */
    public static function point(float $latitude, float $longitude): array
    {
        $height = static fn (float $degrees): float => log(tan(M_PI / 4 + deg2rad($degrees) / 2)) * self::WIDTH / (2 * M_PI);
        return [
            round(($longitude + 180) * self::WIDTH / 360, 1),
            round($height(self::TOP) - $height(max(-85.0, min(85.0, $latitude))), 1),
        ];
    }

    /** @return list<string> codes of the continents that have stations, when there are several */
    public function continents(): array
    {
        $continents = array_values(array_unique(array_column($this->cities, 'continent')));
        sort($continents);
        return count($continents) > 1 ? $continents : [];
    }

    /**
     * The part of the map that has every city, or the ones of a continent.
     *
     * @return array{x: int, y: int, width: int, height: int}
     */
    public function view(?string $continent): array
    {
        $cities = array_filter($this->cities, static fn (array $c): bool => $continent === null || $c['continent'] === $continent);
        [$xs, $ys] = [array_column($cities, 'x'), array_column($cities, 'y')];
        $width = max(max($xs) - min($xs), (max($ys) - min($ys)) * self::SHAPE) / (1 - 2 * self::MARGIN * self::SHAPE);
        $width = (int) round(min(self::WIDTH, max(self::CLOSEST, $width)));
        $height = intdiv($width, self::SHAPE);
        // The view does not go out of the map.
        $start = static fn (float $middle, int $size, int $whole): int => (int) round(max(0, min($whole - $size, $middle - $size / 2)));
        return [
            'x' => $start((max($xs) + min($xs)) / 2, $width, self::WIDTH),
            'y' => $start((max($ys) + min($ys)) / 2, $height, self::HEIGHT),
            'width' => $width, 'height' => $height,
        ];
    }
}
