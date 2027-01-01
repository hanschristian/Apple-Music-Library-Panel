<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

/**
 * The visitors that there are at this moment, from the last lines of the access log. Nothing is kept.
 *
 * The script of the website asks for the song that plays when a page opens, and once a minute while it
 * is on the screen. So that request says that a person is there, and its referrer, which page is open.
 */
final class Now
{
    /** Minutes that a visitor is still there after the last request. */
    public const MINUTES = 5;

    /** Seconds that are read, to find how the visit started. */
    private const WINDOW = 7200;

    /** Seconds without a request that end a visit. */
    private const SESSION = 1800;

    /**
     * @param string $base path of the website, with both slashes
     * @param string $host of the website
     */
    public function __construct(
        private readonly AccessLog $log,
        private readonly ?Countries $countries,
        private readonly string $base,
        private readonly string $host,
    ) {
    }

    /** @return list<array{page: string, source: ?string, country: ?string}>|null the last one first. Null when the log cannot be read */
    public function visitors(int $now): ?array
    {
        $requests = $this->log->last($this->base, $now - self::WINDOW);
        if ($requests === null) {
            return null;
        }
        $visits = $owners = [];
        foreach ($requests as $request) {
            [$path, $query] = explode('?', $request['target'], 2) + [1 => ''];
            $page = substr($path, strlen($this->base));
            $isSign = $page === 'nowplaying';
            if ($request['method'] !== 'GET' || (!$isSign && !$this->isPage($page, $request['status']))) {
                continue;
            }
            $visitor = "{$request['address']}\0{$request['agent']}";
            parse_str($query, $values);
            if ($isSign && isset($values['own'])) {
                $owners[$visitor] = true;
                continue;
            }
            $visit = $visits[$visitor] ?? null;
            if ($visit === null || $request['time'] - $visit['time'] >= self::SESSION) {
                $label = $values['utm_source'] ?? '';
                $visit = ['person' => 0, 'page' => $isSign ? $this->base : $path, 'address' => $request['address'], 'agent' => $request['agent'], 'source' => $isSign
                    ? null : Source::find($request['referrer'], is_string($label) ? $label : '', $this->host, $this->base)];
            }
            $visit['time'] = $request['time'];
            if ($isSign) {
                $visit['person'] = $request['time'];
                // Some browsers do not say the page: then it is the last one that was asked for.
                $open = (string) parse_url($request['referrer'], PHP_URL_PATH);
                $visit['page'] = str_starts_with($open, $this->base) ? $open : $visit['page'];
            } else {
                $visit['page'] = $path;
            }
            $visits[$visitor] = $visit;
        }
        $visits = array_filter(array_diff_key($visits, $owners), static fn (array $visit): bool =>
            $visit['person'] > $now - self::MINUTES * 60 && (new UserAgent($visit['agent']))->bot() === null);
        usort($visits, static fn (array $a, array $b): int => $b['person'] <=> $a['person']);
        return array_map(fn (array $visit): array => [
            'page' => mb_substr(mb_scrub($visit['page']), 0, Source::LONGEST),
            'source' => $visit['source'], 'country' => $this->countries?->find($visit['address']),
        ], $visits);
    }

    private function isPage(string $page, int $status): bool
    {
        return in_array($status, [200, 304], true) && ($page === '' || str_ends_with($page, '/'))
            && !preg_match(Collector::PRIVATE, $page);
    }
}
