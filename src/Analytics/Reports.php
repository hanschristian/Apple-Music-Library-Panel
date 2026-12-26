<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

use DateTimeImmutable;
use MusicLibrary\Storage\Db;

/** Figures and lists of the visits in a period. The database is described in sql/analytics/. */
final class Reports
{
    /** First day of each period, from today. */
    public const PERIODS = ['7d' => '-6 days', '30d' => '-29 days', '12m' => 'first day of -11 months', 'all' => null];

    /** Name and value of each list. ? is the first day of the period. */
    private const LISTS = [
        'pages' => 'SELECT d.value AS name, COUNT(*) AS total FROM pageview v JOIN dict d ON d.id = v.path
             WHERE v.day >= ? GROUP BY v.path',
        'entry' => 'SELECT d.value AS name, COUNT(*) AS total FROM (
                 SELECT path, MIN(ts) FROM pageview WHERE day >= ? GROUP BY session) v
             JOIN dict d ON d.id = v.path GROUP BY v.path',
        'exit' => 'SELECT d.value AS name, COUNT(*) AS total FROM (
                 SELECT path, MAX(ts) FROM pageview WHERE day >= ? GROUP BY session) v
             JOIN dict d ON d.id = v.path GROUP BY v.path',
        'referrers' => 'SELECT d.value AS name, COUNT(DISTINCT v.session) AS total FROM pageview v
             JOIN dict d ON d.id = v.referrer WHERE v.day >= ? GROUP BY v.referrer',
        'countries' => "SELECT COALESCE(country, '') AS name, COUNT(DISTINCT session) AS total FROM pageview
             WHERE day >= ? GROUP BY country",
        'languages' => 'SELECT lang AS name, COUNT(*) AS total FROM visitor_lang WHERE day >= ? GROUP BY lang',
        'devices' => 'SELECT d.value AS name, COUNT(DISTINCT v.session) AS total FROM pageview v
             JOIN dict d ON d.id = v.device WHERE v.day >= ? GROUP BY v.device',
        'browsers' => 'SELECT d.value AS name, COUNT(DISTINCT v.session) AS total FROM pageview v
             JOIN dict d ON d.id = v.browser WHERE v.day >= ? GROUP BY v.browser',
        'systems' => 'SELECT d.value AS name, COUNT(DISTINCT v.session) AS total FROM pageview v
             JOIN dict d ON d.id = v.os WHERE v.day >= ? GROUP BY v.os',
        'searches' => 'SELECT LOWER(query) AS name, COUNT(*) AS total FROM search WHERE day >= ? GROUP BY LOWER(query)',
        'searches_empty' => 'SELECT LOWER(query) AS name, COUNT(*) AS total FROM search
             WHERE day >= ? AND results = 0 GROUP BY LOWER(query)',
        'notfound' => 'SELECT d.value AS name, SUM(n.hits) AS total FROM notfound n JOIN dict d ON d.id = n.path
             WHERE n.day >= ? GROUP BY n.path',
        'bots' => 'SELECT d.value AS name, SUM(b.hits) AS total FROM bot b JOIN dict d ON d.id = b.name
             WHERE b.day >= ? GROUP BY b.name',
    ];

    private readonly int $start;

    public function __construct(
        private readonly Db $db,
        private readonly string $period,
        private readonly DateTimeImmutable $today,
    ) {
        $since = self::PERIODS[$period];
        $this->start = $since === null ? 0 : (int) $today->modify($since)->format('Ymd');
    }

    /** @return list<string> */
    public static function lists(): array
    {
        return array_keys(self::LISTS);
    }

    /** @return array{pageviews: int, visitors: int, sessions: int, notfound: int, bots: int} */
    public function totals(): array
    {
        return array_map(intval(...), $this->db->rows(
            'SELECT SUM(pageviews) AS pageviews, SUM(visitors) AS visitors, SUM(sessions) AS sessions,
                 SUM(notfound) AS notfound, SUM(bot_hits) AS bots FROM daily WHERE day >= ?',
            [$this->start]
        )[0]);
    }

    /** Long periods are shown by month. */
    public function isByMonth(): bool
    {
        return in_array($this->period, ['12m', 'all'], true);
    }

    /** @return array<string, array{pageviews: int, visitors: int, sessions: int}> by day or month, such as 2026-12-31 */
    public function series(): array
    {
        $length = $this->isByMonth() ? 6 : 8;
        $rows = array_column($this->db->rows(
            "SELECT SUBSTR(day, 1, $length) AS name, SUM(pageviews) AS pageviews, SUM(visitors) AS visitors,
                 SUM(sessions) AS sessions FROM daily WHERE day >= ? GROUP BY name ORDER BY name",
            [$this->start]
        ), null, 'name');
        if (!$rows) {
            return [];
        }
        $series = [];
        $format = $this->isByMonth() ? 'Ym' : 'Ymd';
        $day = $this->start
            ? $this->today->modify((string) self::PERIODS[$this->period])
            : new DateTimeImmutable(array_key_first($rows) . '01');
        while ($day->format($format) <= $this->today->format($format)) {
            $row = $rows[$day->format($format)] ?? [];
            $series[$day->format($this->isByMonth() ? 'Y-m' : 'Y-m-d')] = [
                'pageviews' => (int) ($row['pageviews'] ?? 0), 'visitors' => (int) ($row['visitors'] ?? 0),
                'sessions' => (int) ($row['sessions'] ?? 0),
            ];
            $day = $day->modify($this->isByMonth() ? 'first day of next month' : '+1 day');
        }
        return $series;
    }

    /** @return array{rows: list<array{name: string, total: int}>, total: int} */
    public function top(string $list, int $limit): array
    {
        $sql = self::LISTS[$list];
        return [
            'rows' => $this->db->rows("$sql ORDER BY total DESC, name LIMIT ?", [$this->start, $limit]),
            'total' => (int) $this->db->value("SELECT SUM(total) FROM ($sql)", [$this->start]),
        ];
    }

    /** @return int|null last day with data */
    public function lastDay(): ?int
    {
        return ((int) $this->db->value('SELECT MAX(day) FROM daily')) ?: null;
    }
}
