<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use DateTimeImmutable;
use DateTimeZone;
use MusicLibrary\Analytics\Reports;
use MusicLibrary\Panel\Field;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\VisitStore;

/** Visits to the website. */
final class Analytics extends Section
{
    private const ROWS = 15;

    /** Bots that copy whole websites. They can be blocked before they come. */
    private const KNOWN = [
        'AhrefsBot', 'Amazonbot', 'Bytespider', 'CCBot', 'ClaudeBot', 'GPTBot', 'meta-externalagent', 'SemrushBot',
    ];

    public function show(Request $request): array
    {
        $period = $request->text('period');
        $period = array_key_exists($period, Reports::PERIODS) ? $period : '30d';
        $reports = $this->reports($period);
        $lists = [];
        foreach ($reports === null ? [] : Reports::lists() as $list) {
            $lists[$list] = $reports->top($list, self::ROWS);
        }
        return [
            'template' => 'analytics', 'title' => $this->t('nav.analytics'), 'period' => $period, 'lists' => $lists,
            'totals' => $reports?->totals(), 'series' => $reports?->series() ?? [],
            'byMonth' => $reports?->isByMonth() ?? false, 'lastDay' => $reports?->lastDay(),
            'lastReading' => $reports?->lastReading(), 'bots' => $this->bots($lists['bots']['rows'] ?? []),
        ];
    }

    /**
     * The bots that can be blocked: the ones blocked now, the ones of the period and the known ones.
     *
     * @param list<array{name: string, total: int}> $seen
     * @return list<string>
     */
    private function bots(array $seen): array
    {
        $names = [];
        foreach ([$this->desk->view->settings['site.blocked_bots'] ?? [], array_column($seen, 'name'), self::KNOWN] as $list) {
            foreach ($list as $name) {
                if ($name !== VisitStore::DISGUISED && Field::isBot((string) $name)) {
                    $names[strtolower((string) $name)] ??= (string) $name;
                }
            }
        }
        ksort($names);
        return array_values($names);
    }

    /** The figures of a period, separated by commas. */
    public function file(Request $request): ?array
    {
        $period = $request->text('period');
        $reports = array_key_exists($period, Reports::PERIODS) ? $this->reports($period) : null;
        if ($reports === null) {
            return null;
        }
        $rows = [['list', 'name', 'total']];
        foreach ($reports->totals() as $name => $total) {
            $rows[] = ['totals', $name, $total];
        }
        foreach ($reports->series() as $day => $values) {
            foreach ($values as $name => $total) {
                $rows[] = [$name, $day, $total];
            }
        }
        foreach (Reports::lists() as $list) {
            foreach ($reports->top($list, PHP_INT_MAX)['rows'] as $row) {
                $rows[] = [$list, $row['name'], $row['total']];
            }
        }
        $file = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            // A spreadsheet reads these signs as the start of a formula. Visitors write the searches.
            $row[1] = preg_match('/^[=+\-@\t]/', (string) $row[1]) ? "'$row[1]" : $row[1];
            fputcsv($file, $row, ',', '"', '');
        }
        rewind($file);
        return [
            'name' => "analytics-$period.csv", 'type' => 'text/csv; charset=utf-8',
            'content' => (string) stream_get_contents($file),
        ];
    }

    private function reports(string $period): ?Reports
    {
        if ($this->desk->analytics === '' || !is_file($this->desk->analytics)) {
            return null;
        }
        $db = new Db($this->desk->analytics);
        $db->migrate(dirname(__DIR__, 3) . '/sql/analytics');
        $zone = new DateTimeZone($this->desk->view->settings['site.timezone'] ?? 'UTC');
        return new Reports($db, $period, new DateTimeImmutable('today', $zone), $this->desk->language);
    }
}
