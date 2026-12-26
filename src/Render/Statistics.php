<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/** The charts of the statistics. Each one is a block of stats/, with its first values, and a page with all of them. */
final class Statistics
{
    /** Names, also in the texts and in the setting blocks.stats. */
    public const CHARTS = ['genres', 'decades', 'languages', 'countries', 'added_year', 'added_month', 'listen_year'];

    public static function path(string $chart): string
    {
        return 'stats/' . strtr($chart, '_', '-') . '/';
    }

    /** The chart of an address, or null when it is another page. */
    public static function find(string $path): ?string
    {
        foreach (self::CHARTS as $chart) {
            if ($path === self::path($chart)) {
                return $chart;
            }
        }
        return null;
    }

    /**
     * The largest or the most recent values go first.
     *
     * @return list<array{0: string, 1: int}> rows of templates/partials/bars.php
     */
    public static function rows(string $chart, View $view): array
    {
        return match ($chart) {
            'genres', 'languages', 'countries' => array_map(
                static fn (array $term): array => [$view->term($term), $term['songs']],
                $view->catalog->terms(['genres' => 'genre', 'languages' => 'language', 'countries' => 'country'][$chart], 'songs DESC')
            ),
            'decades' => self::dates(array_map(array_sum(...), $view->catalog->decades()), $view->decade(...)),
            'added_year' => self::dates($view->insights->added('%Y'), View::e(...)),
            'added_month' => self::dates(
                $view->insights->added('%Y-%m'),
                static fn (string $month): string => View::e($view->text->month($month))
            ),
            'listen_year' => self::dates($view->insights->playsByYear(), View::e(...)),
        };
    }

    /**
     * @param array<string|int, int> $values by date
     * @param callable(string): string $name HTML of a date
     * @return list<array{0: string, 1: int}>
     */
    private static function dates(array $values, callable $name): array
    {
        krsort($values);
        return array_map(
            static fn (string|int $date, int $value): array => [$name((string) $date), $value],
            array_keys($values),
            $values
        );
    }
}
