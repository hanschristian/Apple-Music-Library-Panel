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

    /** Name and value of each list, from the day :start. */
    private const LISTS = [
        'pages' => 'SELECT d.value AS name, COUNT(*) AS total FROM pageview v JOIN dict d ON d.id = v.path
             WHERE v.day >= :start GROUP BY v.path',
        'entry' => 'SELECT d.value AS name, COUNT(*) AS total FROM (
                 SELECT path, MIN(ts) FROM pageview WHERE day >= :start GROUP BY session) v
             JOIN dict d ON d.id = v.path GROUP BY v.path',
        'exit' => 'SELECT d.value AS name, COUNT(*) AS total FROM (
                 SELECT path, MAX(ts) FROM pageview WHERE day >= :start GROUP BY session) v
             JOIN dict d ON d.id = v.path GROUP BY v.path',
        // Of the first page of each session. top() joins them in direct, organic and referral.
        'channels' => "SELECT COALESCE(d.value, '') AS name, COUNT(*) AS total FROM (
                 SELECT referrer, MIN(ts) FROM pageview WHERE day >= :start GROUP BY session) v
             LEFT JOIN dict d ON d.id = v.referrer GROUP BY v.referrer",
        'referrers' => 'SELECT d.value AS name, COUNT(*) AS total FROM (
                 SELECT referrer, MIN(ts) FROM pageview WHERE day >= :start GROUP BY session) v
             JOIN dict d ON d.id = v.referrer GROUP BY v.referrer',
        'countries' => "SELECT COALESCE(country, '') AS name, COUNT(DISTINCT visitor || ':' || day) AS total
             FROM pageview WHERE day >= :start GROUP BY country",
        // Only a browser that runs the script says its language. The other ones see the default one.
        'languages' => 'SELECT name, SUM(total) AS total FROM (
                 SELECT lang AS name, COUNT(*) AS total FROM visitor_lang WHERE day >= :start GROUP BY lang
                 UNION ALL SELECT :language, COALESCE((SELECT SUM(visitors) FROM daily WHERE day >= :start), 0)
                     - (SELECT COUNT(*) FROM visitor_lang WHERE day >= :start))
             GROUP BY name HAVING SUM(total) > 0',
        'devices' => 'SELECT d.value AS name, COUNT(*) AS total FROM pageview v
             JOIN dict d ON d.id = v.device WHERE v.day >= :start GROUP BY v.device',
        'browsers' => 'SELECT d.value AS name, COUNT(*) AS total FROM pageview v
             JOIN dict d ON d.id = v.browser WHERE v.day >= :start GROUP BY v.browser',
        'systems' => 'SELECT d.value AS name, COUNT(*) AS total FROM pageview v
             JOIN dict d ON d.id = v.os WHERE v.day >= :start GROUP BY v.os',
        'searches' => 'SELECT LOWER(query) AS name, COUNT(*) AS total FROM search WHERE day >= :start
             GROUP BY LOWER(query)',
        'searches_empty' => 'SELECT LOWER(query) AS name, COUNT(*) AS total FROM search
             WHERE day >= :start AND results = 0 GROUP BY LOWER(query)',
        'notfound' => 'SELECT d.value AS name, SUM(n.hits) AS total FROM notfound n JOIN dict d ON d.id = n.path
             WHERE n.day >= :start GROUP BY n.path',
        'bots' => 'SELECT d.value AS name, SUM(b.hits) AS total FROM bot b JOIN dict d ON d.id = b.name
             WHERE b.day >= :start GROUP BY b.name',
    ];

    private const SEARCH_ENGINES = '~^(android-app://com\.google\.android\.googlequicksearchbox$|((m|html|lens|images|[a-z]{2})\.)?'
        . '(google(\.[a-z]{2,3}){1,2}|bing\.com|duckduckgo\.com|ecosia\.org|qwant\.com|startpage\.com|kagi\.com|ask\.com|'
        . 'yandex(\.[a-z]{2,3}){1,2}|baidu\.com|sogou\.com|mojeek\.com|swisscows\.com|'
        . 'search\.(yahoo\.com|yahoo\.co\.jp|brave\.com|naver\.com|seznam\.cz|aol\.com))(/|$))~';

    private readonly int $start;

    /** @param string $language the default one of the website */
    public function __construct(
        private readonly Db $db,
        private readonly string $period,
        private readonly DateTimeImmutable $today,
        private readonly string $language,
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
        $values = ['start' => $this->start] + ($list === 'languages' ? ['language' => $this->language] : []);
        if ($list === 'channels') {
            $totals = [];
            foreach ($this->db->rows($sql, $values) as $row) {
                $channel = self::channel($row['name']);
                $totals[$channel] = ($totals[$channel] ?? 0) + $row['total'];
            }
            arsort($totals);
            return [
                'rows' => array_map(static fn (string $name, int $total): array => ['name' => $name, 'total' => $total],
                    array_keys($totals), $totals),
                'total' => array_sum($totals),
            ];
        }
        return [
            'rows' => $this->db->rows("$sql ORDER BY total DESC, name LIMIT :limit", $values + ['limit' => $limit]),
            'total' => (int) $this->db->value("SELECT SUM(total) FROM ($sql)", $values),
        ];
    }

    /** @param string $source as VisitStore keeps it. Empty: not known */
    private static function channel(string $source): string
    {
        return match (true) {
            $source === '' => 'direct',
            preg_match(self::SEARCH_ENGINES, $source) === 1 => 'organic',
            default => 'referral',
        };
    }

    /** @return int|null last day with data */
    public function lastDay(): ?int
    {
        return ((int) $this->db->value('SELECT MAX(day) FROM daily')) ?: null;
    }

    /** @return int|null when the access log was last read */
    public function lastReading(): ?int
    {
        return ((int) $this->db->value("SELECT value FROM state WHERE name = 'read_at'")) ?: null;
    }
}
