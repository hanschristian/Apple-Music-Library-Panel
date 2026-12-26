<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

/** Codes of six digits of the authenticator apps (RFC 6238: SHA-1, 30 seconds). */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const SECONDS = 30;

    /** A new secret, in base 32. */
    public static function secret(): string
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }
        return $secret;
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $number = unpack('N', substr($hash, ord($hash[19]) & 15, 4))[1] & 0x7FFFFFFF;
        return sprintf('%06d', $number % 1000000);
    }

    /**
     * The clock of the phone can be half a minute early or late.
     *
     * @param int $after last step used, which is not valid again
     * @return int|null step of the code, when it is right
     */
    public static function check(string $secret, string $code, int $now, int $after = 0): ?int
    {
        $current = intdiv($now, self::SECONDS);
        foreach ([$current, $current - 1, $current + 1] as $step) {
            if ($step > $after && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    /** Address that an authenticator app opens or reads as a QR code. */
    public static function address(string $secret, string $account, string $site): string
    {
        return 'otpauth://totp/' . rawurlencode("$site:$account") . '?'
            . http_build_query(['secret' => $secret, 'issuer' => $site], '', '&', PHP_QUERY_RFC3986);
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $letter) {
            $bits .= sprintf('%05b', strpos(self::ALPHABET, $letter));
        }
        $bytes = str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8);
        return implode('', array_map(static fn (string $b): string => chr((int) bindec($b)), $bytes));
    }
}
