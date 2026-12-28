<?php
/**
 * Prepares the cities and the map of the radio stations. Only needed to bring newer ones:
 *
 *   php tools/places.php <folder>
 *
 * The folder has cities1000.txt, admin1CodesASCII.txt and countryInfo.txt of GeoNames (CC BY 4.0,
 * https://download.geonames.org/export/dump/), and ne_50m_land.geojson and ne_50m_admin_0_boundary_lines_land.geojson
 * of Natural Earth (public domain, https://www.naturalearthdata.com). It writes src/I18n/cities/<country>.gz,
 * src/I18n/continents.php and public/assets/map.svg.
 */
declare(strict_types=1);

use MusicLibrary\I18n\Cities;
use MusicLibrary\Render\StationMap;
use MusicLibrary\Sync\Text;

/** Cities with fewer people have only their name, and not the ones that they have in other languages. */
const OTHER_NAMES_FROM = 30000;

/** Neighbourhoods. The one that has the name of a city of its country is left out. */
const PART_OF_CITY = 'PPLX';

/** Places that are no longer there. */
const GONE = ['PPLH', 'PPLQ', 'PPLW', 'PPLCH'];

/** What the lines of the map can be off, and the side of the smallest island, in its units. */
const TOLERANCE = 1.0;
const SMALLEST = 3;

/** Without Antarctica. */
const SOUTH = -60;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('memory_limit', '2G');
$root = dirname(__DIR__);
require "$root/src/autoload.php";
$folder = $argv[1] ?? '';
if (!is_file("$folder/cities1000.txt")) {
    exit("Usage: php tools/places.php <folder>\n");
}

/** @return Generator<list<string>> */
function lines(string $file): Generator
{
    foreach (new SplFileObject($file) as $line) {
        $line = rtrim((string) $line, "\r\n");
        if ($line !== '' && $line[0] !== '#') {
            yield explode("\t", $line);
        }
    }
}

$continents = [];
foreach (lines("$folder/countryInfo.txt") as $line) {
    $continents[$line[0]] = $line[8];
}
ksort($continents);
$regions = [];
foreach (lines("$folder/admin1CodesASCII.txt") as [$code, $name]) {
    $regions[$code] = $name;
}
$places = $cities = [];
foreach (lines("$folder/cities1000.txt") as $p) {
    [$name, $others, $latitude, $longitude, $kind, $country, $region, $people] = [$p[1], $p[3], $p[4], $p[5], $p[7], $p[8], $p[10], (int) $p[14]];
    if (in_array($kind, GONE, true)) {
        continue;
    }
    $key = Text::words($name);
    if ($kind !== PART_OF_CITY) {
        $cities[$country][$key] = true;
    }
    // What the search compares: the name when it is not like the one that is seen, and the other names.
    $keys = $key === strtolower($name) ? [] : [$key => true];
    foreach ($people >= OTHER_NAMES_FROM ? explode(',', $others) : [] as $other) {
        if (preg_match('/^(?![A-Z]{2,4}$)[\p{Latin}\' .’-]+$/u', $other) && ($other = Text::words($other)) !== $key && $other !== '') {
            $keys[$other] = true;
        }
    }
    $places[$country][] = [
        'key' => $key, 'part' => $kind === PART_OF_CITY, 'people' => $people,
        'line' => implode("\t", [
            $name, implode('|', array_keys($keys)), $regions["$country.$region"] ?? '', round((float) $latitude, 2),
            round((float) $longitude, 2), round($people / 1000),
        ]),
    ];
}
$target = "$root/src/I18n/cities";
is_dir($target) || mkdir($target);
array_map(unlink(...), glob("$target/*.gz"));
$total = $size = 0;
foreach ($places as $country => $list) {
    $list = array_filter($list, static fn (array $p): bool => !$p['part'] || !isset($cities[$country][$p['key']]));
    usort($list, static fn (array $a, array $b): int => [$b['people'], $a['line']] <=> [$a['people'], $b['line']]);
    $size += file_put_contents("$target/$country.gz", gzencode(implode("\n", array_column($list, 'line')) . "\n", 9));
    $total += count($list);
}
$export = '';
foreach ($continents as $country => $continent) {
    $export .= "    '$country' => '$continent',\n";
}
file_put_contents("$root/src/I18n/continents.php", "<?php\n/** Continent of each country, by their codes. From GeoNames. */\nreturn [\n$export];\n");
printf("%d cities, %d KB\n", $total, $size / 1024);

/**
 * Leaves out the points that say nothing (Douglas and Peucker).
 *
 * @param list<array{float, float}> $points
 * @return list<array{float, float}>
 */
function simplify(array $points): array
{
    $keep = [0 => true, count($points) - 1 => true];
    $parts = [[0, count($points) - 1]];
    while ($part = array_pop($parts)) {
        [$from, $to] = $part;
        [[$x1, $y1], [$x2, $y2]] = [$points[$from], $points[$to]];
        $length = hypot($x2 - $x1, $y2 - $y1);
        $most = $at = 0;
        for ($i = $from + 1; $i < $to; $i++) {
            [$x, $y] = $points[$i];
            $distance = $length < 1e-9 ? hypot($x - $x1, $y - $y1)
                : abs(($x2 - $x1) * ($y1 - $y) - ($x1 - $x) * ($y2 - $y1)) / $length;
            if ($distance > $most) {
                [$most, $at] = [$distance, $i];
            }
        }
        if ($most > TOLERANCE) {
            $keep[$at] = true;
            array_push($parts, [$from, $at], [$at, $to]);
        }
    }
    ksort($keep);
    return array_map(static fn (int $i): array => $points[$i], array_keys($keep));
}

/** @param list<array{float, float}> $line of longitudes and latitudes */
function path(array $line, bool $isClosed): string
{
    if (max(array_column($line, 1)) < SOUTH) {
        return '';
    }
    $points = array_map(static fn (array $p): array => StationMap::point((float) $p[1], (float) $p[0]), $line);
    [$xs, $ys] = [array_column($points, 0), array_column($points, 1)];
    if ($isClosed && max(max($xs) - min($xs), max($ys) - min($ys)) < SMALLEST) {
        return '';
    }
    $path = '';
    $last = null;
    foreach (simplify($points) as [$x, $y]) {
        [$x, $y] = [(int) round($x), (int) round($y)];
        if ($last === null) {
            $path = "M$x {$y}l";
        } elseif ([$x, $y] !== $last) {
            [$dx, $dy] = [$x - $last[0], $y - $last[1]];
            $path .= (str_ends_with($path, 'l') || $dx < 0 ? '' : ' ') . $dx . ($dy < 0 ? '' : ' ') . $dy;
        }
        $last = [$x, $y];
    }
    return str_ends_with($path, 'l') ? '' : $path . ($isClosed ? 'z' : '');
}

$draw = static function (string $file, bool $isClosed) use ($folder): string {
    $d = '';
    foreach (json_decode((string) file_get_contents("$folder/$file"), true, 32, JSON_THROW_ON_ERROR)['features'] as $feature) {
        ['type' => $type, 'coordinates' => $lines] = $feature['geometry'];
        $lines = match ($type) {
            'LineString' => [$lines],
            'MultiPolygon' => array_merge(...$lines),
            default => $lines,
        };
        foreach ($lines as $line) {
            $d .= path($line, $isClosed);
        }
    }
    return $d;
};
$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . StationMap::WIDTH . ' ' . StationMap::HEIGHT . '"><g id="land">'
    . "<path stroke=\"none\" d=\"{$draw('ne_50m_land.geojson', true)}\"/>"
    . "<path fill=\"none\" vector-effect=\"non-scaling-stroke\" d=\"{$draw('ne_50m_admin_0_boundary_lines_land.geojson', false)}\"/></g></svg>\n";
file_put_contents("$root/public/assets/map.svg", $svg);
printf("Map: %d KB, %d KB compressed\n", strlen($svg) / 1024, strlen(gzencode($svg, 9)) / 1024);
