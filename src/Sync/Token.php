<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use MusicLibrary\Storage\AgentStore;

/**
 * The password of the agent. It is worked out from session_secret and a random key of the database, so
 * neither of them is enough to know it. A new key makes the old token useless.
 */
final class Token
{
    public function __construct(private readonly AgentStore $store, private readonly string $secret)
    {
    }

    /** The token now. The first time, it is made. */
    public function value(): string
    {
        $key = $this->store->get('key') ?? $this->replace();
        $hash = hash_hmac('sha256', "agent:$key", $this->secret, true);
        return rtrim(strtr(base64_encode($hash), '+/', '-_'), '=');
    }

    public function replace(): string
    {
        $key = bin2hex(random_bytes(16));
        $this->store->set('key', $key);
        return $key;
    }

    public function isValid(string $token): bool
    {
        return strlen($this->secret) >= 32 && $token !== '' && $this->store->get('key') !== null
            && hash_equals($this->value(), $token);
    }
}
