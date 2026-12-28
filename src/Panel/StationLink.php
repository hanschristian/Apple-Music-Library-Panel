<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use Closure;

/** The address of the stream of a radio station, from the link of its page in one of the websites with lists of stations. */
final class StationLink
{
    private const SITES = ['tunein.com' => 'TuneIn', 'radio.garden' => 'Radio Garden', 'streema.com' => 'Streema', 'myradiobox.com' => 'MyRadioBox'];

    /** A page can be this long. */
    private const MAX_BYTES = 3_000_000;

    /** What a website adds to the address to say who sends the listener. It can expire, and it is not of the owner. */
    private const OF_THE_SITE = 'partnertok|dist|tgt|maxservers|gdpr|listening-from-radio-garden';

    /** Addresses of a station that are tried. */
    private const TRIED = 5;

    /** @param Closure(string, int=, bool=): array{status: int, type: string, body: string, location: string} $ask as StreamCheck::ask() */
    public function __construct(private readonly Closure $ask)
    {
    }

    /** Name of the website that a link is of, or null when it is not one of them. */
    public static function site(string $link): ?string
    {
        $host = strtolower((string) parse_url($link, PHP_URL_HOST));
        foreach (self::SITES as $domain => $name) {
            // The listen addresses of Radio Garden are a stream already.
            if (($host === $domain || str_ends_with($host, ".$domain")) && !str_starts_with((string) parse_url($link, PHP_URL_PATH), '/api/')) {
                return $name;
            }
        }
        return null;
    }

    /**
     * An address with https that answers with audio, or why there is none.
     *
     * @return array{0: ?string, 1: string, 2: array<string, string>} the address, or the key of the error and its values
     */
    public function stream(string $link): array
    {
        $site = (string) self::site($link);
        $path = (string) parse_url($link, PHP_URL_PATH);
        $found = match ($site) {
            'TuneIn' => $this->tuneIn($link),
            'Radio Garden' => $this->radioGarden($path),
            'Streema' => $this->streema($link),
            default => $this->myRadioBox($link, $path),
        };
        $found = array_filter($found, static fn (string $a): bool => (bool) preg_match('~^https?://[^\s/]+~i', $a));
        if (!$found) {
            return [null, 'link_none', ['site' => $site]];
        }
        // The ones with https go first, and the ones in parts (HLS) last: not every browser plays them.
        usort($found, static fn (string $a, string $b): int => self::rank($a) <=> self::rank($b));
        $insecure = null;
        foreach (array_slice(array_unique($found), 0, self::TRIED) as $address) {
            $address = rtrim((string) preg_replace('~(?<=[?&])(?:' . self::OF_THE_SITE . ')=[^&]*(?:&|$)~i', '', $this->insideList($address)), '?&');
            // Many stations have the same address with https.
            $secure = (string) preg_replace('~^http:~i', 'https:', $address);
            if ($this->isAudio($secure)) {
                return [$secure, '', []];
            }
            if ($secure !== $address && $insecure === null && $this->isAudio($address)) {
                $insecure = $address;
            }
        }
        return $insecure === null
            ? [null, 'link_down', ['site' => $site]]
            : [null, 'link_http', ['site' => $site, 'address' => $insecure]];
    }

    private static function rank(string $address): int
    {
        return (str_starts_with(strtolower($address), 'https:') ? 0 : 1) + (str_contains($address, '.m3u8') ? 2 : 0);
    }

    private function insideList(string $address): string
    {
        return StreamCheck::isList($address) ? StreamCheck::firstOf(($this->ask)($address)['body']) ?? $address : $address;
    }

    private function isAudio(string $address): bool
    {
        $answer = ($this->ask)($address);
        return $answer['status'] > 0 && $answer['status'] < 400 && StreamCheck::isAudio($answer['type']);
    }

    /** @return list<string> */
    private function tuneIn(string $link): array
    {
        // A short address, such as tunein.com/name/, has the number of its station only in the page.
        if (
            !preg_match('~(?:-s|/s|stationid=s?)(\d+)(?:[/?&#]|$)~i', $link, $match)
            && !preg_match('~/tunein/profile/s(\d+)"|"seoInfo":\{"guideId":"s(\d+)"~', ($this->ask)($link, self::MAX_BYTES)['body'], $match)
        ) {
            return [];
        }
        $number = end($match);
        $answer = json_decode(($this->ask)("https://opml.radiotime.com/Tune.ashx?id=s$number&render=json", self::MAX_BYTES)['body'], true);
        $addresses = array_filter(array_column((array) ($answer['body'] ?? []), 'url'), is_string(...));
        // A voice that says that the station cannot be heard.
        return array_values(array_filter($addresses, static fn (string $a): bool => !str_contains($a, 'cdn-cms.tunein.com')));
    }

    /** @return list<string> */
    private function radioGarden(string $path): array
    {
        if (!preg_match('~^/listen/(?:[^/]+/)?([\w-]{6,12})/?$~', $path, $match)) {
            return [];
        }
        $location = ($this->ask)("https://radio.garden/api/ara/content/listen/$match[1]/channel.mp3", 1, false)['location'];
        return [$location];
    }

    /** @return list<string> */
    private function streema(string $link): array
    {
        $page = ($this->ask)($link, self::MAX_BYTES)['body'];
        if (!preg_match('~<script[^>]* id="__NUXT_DATA__"[^>]*>(.*?)</script>~s', $page, $match)) {
            return [];
        }
        // A list where each value is the place of another one.
        $data = json_decode($match[1], true);
        foreach (is_array($data) ? $data : [] as $item) {
            if (is_array($item) && is_int($item['encoded_stream_url'] ?? null)) {
                $text = $data[$item['encoded_stream_url']] ?? null;
                $packed = is_string($text) ? base64_decode($text, true) : false;
                $address = $packed ? @gzuncompress($packed, 5000) : false;
                return $address === false ? [] : [$address];
            }
        }
        return [];
    }

    /** @return list<string> */
    private function myRadioBox(string $link, string $path): array
    {
        $name = preg_quote(basename($path), '~');
        $page = str_replace('\\"', '"', ($this->ask)($link, self::MAX_BYTES)['body']);
        if (!preg_match('~"url":"(https?:[^"]+)","countrycode":"[^"]*","urlPath":"' . $name . '"~', $page, $match)) {
            return [];
        }
        return [(string) json_decode('"' . str_replace('\\\\', '\\', $match[1]) . '"')];
    }
}
