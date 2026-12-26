<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

/**
 * Checks of the passkeys (WebAuthn). The browser proves that it has the private key by signing a
 * challenge, and the signature is checked with the public key that was saved.
 */
final class Passkey
{
    /** Signatures that are understood: ES256 and RS256. */
    public const ALGORITHMS = [-7, -257];

    private const USER_PRESENT = 1;
    private const USER_VERIFIED = 4;

    /**
     * @param string $origin of the website, such as https://example.com
     */
    public function __construct(private readonly string $origin)
    {
    }

    /** Domain that the passkeys belong to. */
    public function domain(): string
    {
        return (string) parse_url($this->origin, PHP_URL_HOST);
    }

    /**
     * A new passkey. Whoever adds it has already entered, so its brand does not matter and it is not asked for.
     *
     * @param array<string, string> $answer of the browser: id, key, algorithm, client and data
     * @return array{id: string, public_key: string, counter: int}|null null when it is not valid
     */
    public function register(array $answer, string $challenge): ?array
    {
        $data = self::decode($answer['data'] ?? '');
        $key = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(self::decode($answer['key'] ?? '')), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
        $isValid = $this->isAnswer('webauthn.create', self::decode($answer['client'] ?? ''), $challenge)
            && $this->isOurs($data)
            && in_array((int) ($answer['algorithm'] ?? 0), self::ALGORITHMS, true)
            && preg_match('/^[\w-]{16,1400}$/', $answer['id'] ?? '')
            && @openssl_pkey_get_public($key) !== false;
        return $isValid ? ['id' => $answer['id'], 'public_key' => $key, 'counter' => self::counter($data)] : null;
    }

    /**
     * @param array<string, string> $answer of the browser: client, data and signature
     * @param array<string, mixed> $passkey the one that was saved
     * @return int|null new counter of the passkey, or null when the answer is not valid
     */
    public function verify(array $answer, string $challenge, array $passkey): ?int
    {
        $client = self::decode($answer['client'] ?? '');
        $data = self::decode($answer['data'] ?? '');
        if (!$this->isAnswer('webauthn.get', $client, $challenge) || !$this->isOurs($data)) {
            return null;
        }
        $signed = $data . hash('sha256', $client, true);
        $signature = self::decode($answer['signature'] ?? '');
        if (openssl_verify($signed, $signature, $passkey['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        // The counter of a copied key falls behind. The passkeys that are kept in the cloud do not count.
        $counter = self::counter($data);
        return $counter > 0 && $counter <= $passkey['counter'] ? null : $counter;
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }

    private function isAnswer(string $type, string $client, string $challenge): bool
    {
        $client = json_decode($client, true);
        return is_array($client) && ($client['type'] ?? '') === $type && ($client['origin'] ?? '') === $this->origin
            && $challenge !== '' && hash_equals($challenge, (string) ($client['challenge'] ?? ''));
    }

    /** Whether the data is for this domain, and the person has unlocked the device. */
    private function isOurs(string $data): bool
    {
        $flags = self::USER_PRESENT | self::USER_VERIFIED;
        return strlen($data) >= 37 && hash_equals(hash('sha256', $this->domain(), true), substr($data, 0, 32))
            && (ord($data[32]) & $flags) === $flags;
    }

    private static function counter(string $data): int
    {
        return unpack('N', substr($data, 33, 4))[1];
    }
}
