<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

use DateTimeImmutable;
use DateTimeZone;
use MusicLibrary\I18n\Languages;
use MusicLibrary\Storage\VisitStore;

/**
 * Turns the new lines of the access log into anonymous visits.
 *
 * No IP address is kept. A visitor is a hash of the address, the browser and a random value that
 * changes every day and is deleted when the day is over, so nobody can be followed from one day to
 * the next, or found again from the hash.
 *
 * Many bots say that they are a browser. The pages of a visitor only count when the script of the
 * website, which bots hardly ever run, has also asked for the song that plays.
 */
final class Collector
{
    /** Seconds without opening a page that end a session. */
    private const SESSION = 1800;

    /** The suggestions of the search ask while the visitor types: only the last one of each burst counts. */
    private const BURST = 15;

    /** The server writes a line when the answer ends, so the ones of the last minute may not be there yet. */
    private const MARGIN = 60;

    /** How far back the first reading goes, in days. */
    private const FIRST = 60;

    /** Sections that are not for visitors. */
    private const PRIVATE = '~^((admin|api|audio|listen)(/|$)|health$)~';

    /** What the script asks for on every page. The first one is that of the static website that came before. */
    private const SIGNS = ['nowplaying.json', 'nowplaying'];

    private const LONGEST = 300;

    /**
     * @param string $base path of the website, with both slashes
     * @param string $host of the website: a visit that comes from it has no referrer
     * @param (callable(string): int) $results how many results a search has
     * @param list<string> $own IP addresses whose visits do not count
     */
    public function __construct(
        private readonly VisitStore $visits,
        private readonly AccessLog $log,
        private readonly ?Countries $countries,
        private readonly string $base,
        private readonly string $host,
        private readonly DateTimeZone $zone,
        private $results,
        private readonly array $own = [],
    ) {
    }

    /**
     * @param int $months how long the visits are kept
     * @return array{pageviews: int, searches: int, notfound: int, bots: int} what was added
     */
    public function run(int $now, int $months): array
    {
        return $this->visits->transaction(function () use ($now, $months): array {
            $after = (int) ($this->visits->get('read_until') ?? $now - self::FIRST * 86400);
            $until = max($after, $now - self::MARGIN);
            $added = $this->read($after, $until);
            $today = (new DateTimeImmutable("@$now"))->setTimezone($this->zone);
            $this->visits->forgetBefore((int) $today->modify("-$months months")->format('Ymd'));
            // The day of the last line read is not over yet: its visitors may come back in the next reading.
            $this->visits->closeBefore($this->day($until));
            $this->visits->set('read_until', $until);
            $this->visits->set('read_at', $now);
            return $added;
        });
    }

    /** @return array{pageviews: int, searches: int, notfound: int, bots: int} */
    private function read(int $after, int $until): array
    {
        $added = ['pageviews' => 0, 'searches' => 0, 'notfound' => 0, 'bots' => 0];
        $days = $last = $searches = [];
        foreach ($this->log->read($this->base, $after, $until) as $request) {
            [$path, $query] = explode('?', explode('#', $request['target'], 2)[0], 2) + [1 => ''];
            if (!str_starts_with($path, $this->base)) {
                continue;
            }
            $page = substr($path, strlen($this->base));
            ['status' => $status, 'time' => $time] = $request;
            if (($status !== 404 && preg_match(self::PRIVATE, $page)) || $this->isOwn($request['address'])) {
                continue;
            }
            $day = $this->day($time);
            $agent = new UserAgent($request['agent']);
            $bot = $agent->bot();
            if ($bot !== null) {
                $this->visits->addBot($day, $bot);
                $added['bots']++;
                $days[$day] = true;
                continue;
            }
            if (!in_array($request['method'], ['GET', 'HEAD'], true)) {
                continue;
            }
            parse_str($query, $values);
            $visitor = self::number($this->visits->salt($day) . "{$request['address']}\0{$request['agent']}");
            if (in_array($page, self::SIGNS, true)) {
                if (isset($values['own'])) {
                    $this->visits->setOwner($day, $visitor);
                } else {
                    $added['pageviews'] += $this->visits->setPerson($day, $visitor);
                }
                $days[$day] = true;
                continue;
            }
            if ($status === 404) {
                $this->visits->addNotFound($day, mb_substr($path, 0, self::LONGEST));
                $added['notfound']++;
                $days[$day] = true;
                continue;
            }
            if (!in_array($status, [200, 304], true)) {
                continue;
            }
            $kind = $this->visits->kind($visitor);
            if ($kind === VisitStore::OWNER) {
                continue;
            }
            $values = array_filter($values, is_string(...));
            $language = self::language($page, $values);
            if ($language !== null) {
                $this->visits->setLanguage($day, $visitor, $language);
            }
            // search.php is the search of the static website that came before this one.
            $isSearch = in_array($page, ['search/', 'search.php'], true);
            $isSuggestion = $isSearch && (($values['format'] ?? '') === 'json' || isset($values['state']));
            $words = mb_substr(trim(mb_scrub($values['q'] ?? '')), 0, 100);
            // Another page or another kind of the same results is not another search.
            if ($isSearch && $words !== '' && !isset($values['in']) && !isset($values['page'])) {
                $searches[] = [$visitor, $time, $day, $words, $language, ($values['format'] ?? '') === 'json'];
            }
            // Another order of a list that is already on the screen is not another page, nor is what plays in a corner.
            if ($isSuggestion || isset($values['sort']) || isset($values['albums-sort']) || isset($values['songs-sort']) || isset($values['play']) || !($isSearch || $page === '' || preg_match('~(/|\.html)$~', $page))) {
                continue;
            }
            $before = $last[$visitor] ?? $this->visits->lastPage($visitor);
            $session = $before !== null && $time - $before[0] < self::SESSION
                ? $before[1]
                : self::number("$visitor:$time");
            $last[$visitor] = [$time, $session];
            $this->visits->addPage($time, $day, $visitor, $session, [
                'path' => mb_substr($path, 0, self::LONGEST),
                'referrer' => $this->source($request['referrer'], $values['utm_source'] ?? ''),
                'country' => $this->countries?->find($request['address']),
                'device' => $agent->device(), 'browser' => $agent->browser(), 'system' => $agent->system(),
            ], $kind === VisitStore::PERSON);
            $added['pageviews'] += $kind === VisitStore::PERSON ? 1 : 0;
            $days[$day] = true;
        }
        $added['searches'] = $this->addSearches($searches);
        array_map($this->visits->addUp(...), array_keys($days));
        return $added;
    }

    /** @param list<array{int, int, int, string, ?string, bool}> $searches visitor, time, day, words, language, whether it is a suggestion */
    private function addSearches(array $searches): int
    {
        usort($searches, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $added = 0;
        foreach ($searches as $i => [$visitor, $time, $day, $words, $language, $isSuggestion]) {
            if ($this->visits->kind($visitor) !== VisitStore::PERSON) {
                continue;
            }
            $next = $searches[$i + 1] ?? null;
            if ($isSuggestion && $next !== null && $next[0] === $visitor && $next[1] - $time <= self::BURST) {
                continue;
            }
            $this->visits->addSearch($time, $day, $words, ($this->results)($words), $language);
            $added++;
        }
        return $added;
    }

    /**
     * The address of a page does not say its language, but that of its script does. The static website
     * had a file of texts for each language, and the language in the search.
     *
     * @param array<string, string> $values
     */
    private static function language(string $page, array $values): ?string
    {
        $language = match (true) {
            $page === 'site.js' => $values['lang'] ?? '',
            $page === 'search.php' => ($values['lang'] ?? 'en') === 'en' ? '' : $values['lang'],
            (bool) preg_match('~^i18n/([\w-]+)\.[^/]*json$~', $page, $match) => $match[1],
            default => '',
        };
        return isset(Languages::ALL[$language]) ? $language : null;
    }

    /** The last half of an IPv6 address changes with each device, and often. */
    private function isOwn(string $address): bool
    {
        $network = static function (string $address): string {
            $bytes = (string) @inet_pton($address);
            return strlen($bytes) === 16 ? substr($bytes, 0, 8) : $bytes;
        };
        return $this->own !== [] && in_array($network($address), array_map($network, $this->own), true);
    }

    /**
     * Where a visit comes from: the page with the link, without its query, or what the link says in utm_source,
     * which goes first. Null for a link of this website, or when it is not known.
     */
    private function source(string $referrer, string $label): ?string
    {
        $label = trim((string) preg_replace('~^https?://~i', '', mb_scrub($label)));
        if (preg_match('~^[\w.-]+(/[^\s?#]*)?$~u', $label)) {
            return mb_substr(rtrim(strtolower(strtok($label, '/')) . strstr($label, '/'), '/'), 0, self::LONGEST);
        }
        $parts = parse_url(mb_scrub($referrer));
        $host = preg_replace('~^www\.~', '', strtolower($parts['host'] ?? ''));
        $path = $parts['path'] ?? '/';
        if ($host === '' || ($host === preg_replace('~^www\.~', '', $this->host) && str_starts_with("$path/", $this->base))) {
            return null;
        }
        // Apps give their name instead of an address.
        $scheme = in_array($parts['scheme'] ?? '', ['http', 'https'], true) ? '' : ($parts['scheme'] ?? '') . '://';
        return mb_substr($scheme . $host . rtrim($path, '/'), 0, self::LONGEST);
    }

    private function day(int $time): int
    {
        return (int) (new DateTimeImmutable("@$time"))->setTimezone($this->zone)->format('Ymd');
    }

    /** The first 64 bits of a hash, as a number. */
    private static function number(string $text): int
    {
        return unpack('J', hash('sha256', $text, true))[1];
    }
}
