<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

/** Asks a radio station for its first bytes, to know whether its address is of an audio stream. */
final class StreamCheck
{
    private const SECONDS = 8;
    private const MAX_BYTES = 20000;

    /** Address inside a list of the types .pls and .m3u, or the same one when it is not a list. */
    public static function resolve(string $address): string
    {
        return self::isList($address) ? self::firstOf(self::ask($address)['body']) ?? $address : $address;
    }

    public static function isList(string $address): bool
    {
        return (bool) preg_match('~\.(pls|m3u)(\?.*)?$~i', $address);
    }

    /** First address of the text of a list. */
    public static function firstOf(string $list): ?string
    {
        return preg_match('~^(?:File\d+\s*=\s*)?(https?://\S+)~mi', $list, $match) ? $match[1] : null;
    }

    public static function isAudio(string $type): bool
    {
        return (bool) preg_match('~^(audio|video)/|mpegurl|ogg|octet-stream~i', $type);
    }

    /** @return array{0: string, 1: array<string, string|int>} key of the message, and its values */
    public static function check(string $address): array
    {
        $answer = self::ask($address);
        return match (true) {
            $answer['status'] === 0 => ['stream_down', []],
            $answer['status'] >= 400 => ['stream_status', ['code' => $answer['status']]],
            !self::isAudio($answer['type']) => ['stream_type', ['type' => $answer['type'] ?: '?']],
            default => ['stream_ok', []],
        };
    }

    /** @return array{status: int, type: string, body: string, location: string} status 0 when there is no answer */
    public static function ask(string $address, int $most = self::MAX_BYTES, bool $follows = true): array
    {
        $body = '';
        $handle = curl_init($address);
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => $follows, CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => self::SECONDS, CURLOPT_TIMEOUT => self::SECONDS,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; MusicLibrary)', CURLOPT_HTTP09_ALLOWED => true,
            // A stream has no end: a little of it is enough.
            CURLOPT_WRITEFUNCTION => static function ($handle, string $part) use (&$body, $most): int {
                $body .= $part;
                return strlen($body) < $most ? strlen($part) : 0;
            },
        ]);
        curl_exec($handle);
        $answer = [
            'status' => $body === '' ? 0 : (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            'type' => (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE), 'body' => $body,
            'location' => (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL),
        ];
        return $answer;
    }
}
