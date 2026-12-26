<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\Render\Request;
use MusicLibrary\Storage\AccountStore;

/**
 * Who enters the panel: the first account, password, second step, passkeys and sessions.
 *
 * The browser has a random token in a cookie, and the database only its hash. The secret of
 * config.ini (security.session_secret) is needed to make that hash, so a stolen database opens nothing.
 */
final class Access
{
    public const COOKIE = 'owner';

    /** Before 0.11.0, only the panel received the cookie. A session of then goes on in the new one. */
    private const EARLIER_COOKIE = 'panel';

    /** Days without a visit after which a session ends. */
    public const DAYS = 30;

    public const SHORTEST_PASSWORD = 10;

    /** The hash of the passwords does not read more bytes. */
    public const LONGEST_PASSWORD = 72;

    private const RECOVERY_CODES = 8;

    /** Failed attempts of an address, and of all of them, in a quarter of an hour. */
    private const ATTEMPTS = 8;
    private const ALL_ATTEMPTS = 60;
    private const WINDOW = 900;

    private const CHALLENGE_SECONDS = 300;

    /** @var array<string, mixed>|null */
    private ?array $session = null;

    /** @var array<string, mixed>|null */
    private ?array $user = null;

    /** New value of the cookie, when it changes. */
    private ?string $cookie = null;

    public function __construct(
        private readonly AccountStore $accounts,
        private readonly string $secret,
        private readonly Passkey $passkeys,
        private readonly Request $request,
        private readonly int $now,
    ) {
        $token = $request->cookies[self::COOKIE] ?? null;
        $isEarlier = !is_string($token) || $token === '';
        $token = $isEarlier ? $request->cookies[self::EARLIER_COOKIE] ?? null : $token;
        if (is_string($token) && $token !== '') {
            $this->session = $accounts->session($this->hash("session:$token"), $now - self::DAYS * 86400);
            $this->user = $this->session === null ? null : $accounts->user($this->session['user_id']);
            if ($this->session !== null && $now - $this->session['seen_at'] > 3600) {
                $accounts->touchSession($this->session['id'], $now);
                $this->cookie = $token;
            } elseif ($this->session !== null && $isEarlier) {
                $this->cookie = $token;
            }
        }
    }

    /** Whether the browser says that it has a session, which can be false. */
    public static function isClaimed(Request $request): bool
    {
        return isset($request->cookies[self::COOKIE]);
    }

    // State

    public function needsSetup(): bool
    {
        return $this->accounts->isEmpty();
    }

    public function isInside(): bool
    {
        return $this->user !== null && (bool) $this->session['complete'];
    }

    /** The password was right, and the code of the second step is missing. */
    public function needsCode(): bool
    {
        return $this->user !== null && !$this->session['complete'];
    }

    /** @return array<string, mixed> */
    public function user(): array
    {
        return $this->user ?? [];
    }

    /** @return array<string, array{value: string, path: string, seconds: int}> */
    public function cookies(): array
    {
        return $this->cookie === null ? [] : [self::COOKIE => [
            'value' => $this->cookie, 'path' => '', 'seconds' => self::DAYS * 86400,
        ]];
    }

    /** Text that every form of this session has, so that no other website can send one. */
    public function token(): string
    {
        return $this->hash('form:' . ($this->session['id'] ?? ''));
    }

    public function isToken(string $token): bool
    {
        return $this->session !== null && hash_equals($this->token(), $token);
    }

    public function isBlocked(): bool
    {
        return $this->accounts->attempts($this->visitor(), $this->now - self::WINDOW) >= self::ATTEMPTS
            || $this->accounts->attempts('all', $this->now - self::WINDOW) >= self::ALL_ATTEMPTS;
    }

    // Enter and leave

    public function setUp(string $email, string $password): void
    {
        $this->begin($this->accounts->addUser($email, self::hashPassword($password), $this->now), true);
    }

    /** @return bool whether the password is right. The second step can be missing: see needsCode() */
    public function enter(string $email, string $password): bool
    {
        $user = $this->accounts->userByEmail($email);
        if ($user === null) {
            // An unknown address takes the same time as a wrong password.
            self::hashPassword($password);
            return $this->fail();
        }
        if (!password_verify($password, $user['password'])) {
            return $this->fail();
        }
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            $this->accounts->updateUser($user['id'], ['password' => self::hashPassword($password)]);
        }
        $this->begin($user['id'], $user['totp'] === null);
        return true;
    }

    /** Second step: a code of the app, or one of the recovery codes. */
    public function enterCode(string $code): bool
    {
        if (!$this->checkCode($code)) {
            return $this->fail();
        }
        $id = $this->user['id'];
        $this->accounts->deleteSession($this->session['id']);
        $this->begin($id, true);
        return true;
    }

    /** @param array<string, string> $answer of the browser */
    public function enterWithPasskey(array $answer): bool
    {
        $passkey = $this->accounts->passkey($answer['id'] ?? '');
        $challenge = $answer['challenge'] ?? '';
        if ($passkey === null || !$this->isChallenge($challenge)) {
            return $this->fail();
        }
        $counter = $this->passkeys->verify($answer, $challenge, $passkey);
        if ($counter === null) {
            return $this->fail();
        }
        $this->accounts->addAttempt("challenge:$challenge", $this->now);
        $this->accounts->usePasskey($passkey['id'], $counter, $this->now);
        // The passkey is something that the person has, and it asked for the fingerprint, face or PIN.
        $this->begin($passkey['user_id'], true);
        return true;
    }

    public function leave(): void
    {
        if ($this->session !== null) {
            $this->accounts->deleteSession($this->session['id']);
        }
        $this->session = $this->user = null;
        $this->cookie = '';
    }

    public function leaveOthers(): void
    {
        $this->accounts->deleteOtherSessions($this->user['id'], $this->session['id']);
    }

    /** @return list<array<string, mixed>> open sessions, with the column current */
    public function sessions(): array
    {
        return array_map(
            fn (array $s): array => $s + ['current' => $s['id'] === $this->session['id']],
            $this->accounts->sessions($this->user['id'], $this->now - self::DAYS * 86400)
        );
    }

    // Account

    public function isPassword(string $password): bool
    {
        return password_verify($password, $this->user['password']) || $this->fail();
    }

    /** Other browsers have to enter again. */
    public function changePassword(string $password): void
    {
        $this->accounts->updateUser($this->user['id'], ['password' => self::hashPassword($password)]);
        $this->leaveOthers();
    }

    public function changeEmail(string $email): void
    {
        $this->accounts->updateUser($this->user['id'], ['email' => mb_strtolower($email)]);
    }

    /** Secret of the second step that is being set up. It is the same until it is confirmed. */
    public function newSecret(): string
    {
        $data = $this->data();
        if (!isset($data['totp'])) {
            $data['totp'] = $this->encrypt(Totp::secret());
            $this->setData($data);
        }
        return $this->decrypt($data['totp']);
    }

    /** @return list<string>|null recovery codes, which are shown only once, or null when the code is wrong */
    public function turnCodeOn(string $code): ?array
    {
        $secret = $this->newSecret();
        $step = Totp::check($secret, self::digits($code), $this->now);
        if ($step === null) {
            return null;
        }
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $codes[] = implode('-', str_split(bin2hex(random_bytes(5)), 5));
        }
        $this->accounts->updateUser($this->user['id'], [
            'totp' => $this->encrypt($secret), 'totp_step' => $step,
            'recovery' => json_encode(array_map(fn (string $c): string => $this->hash("recovery:$c"), $codes)),
        ]);
        $this->setData(array_diff_key($this->data(), ['totp' => 0]));
        return $codes;
    }

    public function turnCodeOff(): void
    {
        $this->accounts->updateUser($this->user['id'], ['totp' => null, 'totp_step' => 0, 'recovery' => '[]']);
    }

    public function recoveryCodesLeft(): int
    {
        return count(json_decode($this->user['recovery'], true));
    }

    /** @return list<array<string, mixed>> */
    public function passkeys(): array
    {
        return $this->accounts->passkeys($this->user['id']);
    }

    /** @param array<string, string> $answer of the browser */
    public function addPasskey(array $answer, string $name): bool
    {
        $challenge = $answer['challenge'] ?? '';
        $passkey = $this->isChallenge($challenge) ? $this->passkeys->register($answer, $challenge) : null;
        if ($passkey === null || $this->accounts->passkey($passkey['id']) !== null) {
            return false;
        }
        $this->accounts->addAttempt("challenge:$challenge", $this->now);
        $this->accounts->savePasskey($passkey + [
            'user_id' => $this->user['id'], 'name' => $name, 'created_at' => $this->now,
        ]);
        return true;
    }

    public function deletePasskey(string $id): void
    {
        $this->accounts->deletePasskey($this->user['id'], $id);
    }

    /** @return array<string, mixed> what the browser needs for a passkey, for panel.js */
    public function passkeyOptions(): array
    {
        $isInside = $this->isInside();
        return [
            'challenge' => $this->challenge(), 'domain' => $this->passkeys->domain(),
            'algorithms' => Passkey::ALGORITHMS,
        ] + ($isInside ? [
            'user' => Passkey::encode(hash('sha256', "user:{$this->user['id']}", true)),
            'email' => $this->user['email'],
            'known' => array_column($this->passkeys(), 'id'),
        ] : []);
    }

    // Data of the session

    /** @param array<string, mixed> $message to show on the next page */
    public function setMessage(array $message): void
    {
        $this->setData(['message' => $message] + $this->data());
    }

    /** @return array<string, mixed>|null the message, only once */
    public function takeMessage(): ?array
    {
        $data = $this->data();
        if (isset($data['message'])) {
            $this->setData(array_diff_key($data, ['message' => 0]));
        }
        return $data['message'] ?? null;
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return $this->session === null ? [] : json_decode($this->session['data'], true, 16, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $data */
    private function setData(array $data): void
    {
        if ($this->session !== null) {
            $this->session['data'] = json_encode($data ?: new \stdClass(), JSON_THROW_ON_ERROR);
            $this->accounts->setSessionData($this->session['id'], $data);
        }
    }

    private function begin(int $user, bool $isComplete): void
    {
        $this->accounts->clean($this->now - 86400, $this->now - self::DAYS * 86400);
        $token = Passkey::encode(random_bytes(32));
        $id = $this->hash("session:$token");
        $this->accounts->addSession([
            'id' => $id, 'user_id' => $user, 'complete' => (int) $isComplete, 'created_at' => $this->now,
            'seen_at' => $this->now, 'agent' => mb_strcut($this->request->header('user-agent'), 0, 300),
        ]);
        $this->session = $this->accounts->session($id, 0);
        $this->user = $this->accounts->user($user);
        $this->cookie = $token;
    }

    private function checkCode(string $code): bool
    {
        if ($this->user['totp'] === null) {
            return false;
        }
        $step = Totp::check($this->decrypt($this->user['totp']), self::digits($code), $this->now, $this->user['totp_step']);
        if ($step !== null) {
            $this->accounts->updateUser($this->user['id'], ['totp_step' => $step]);
            return true;
        }
        $left = json_decode($this->user['recovery'], true);
        $used = $this->hash('recovery:' . strtolower(trim($code)));
        if (!in_array($used, $left, true)) {
            return false;
        }
        $this->accounts->updateUser($this->user['id'], [
            'recovery' => json_encode(array_values(array_diff($left, [$used]))),
        ]);
        return true;
    }

    private function fail(): bool
    {
        $this->accounts->addAttempt($this->visitor(), $this->now);
        $this->accounts->addAttempt('all', $this->now);
        return false;
    }

    private function visitor(): string
    {
        return $this->hash('visitor:' . $this->request->address);
    }

    /** It has its own date and signature, so nothing is saved until it is used. */
    private function challenge(): string
    {
        $body = Passkey::encode(random_bytes(18)) . '_' . $this->now;
        return Passkey::encode($body . '.' . $this->hash("challenge:$body"));
    }

    private function isChallenge(string $challenge): bool
    {
        [$body, $signature] = explode('.', Passkey::decode($challenge)) + ['', ''];
        $time = (int) substr($body, (int) strrpos($body, '_') + 1);
        return hash_equals($this->hash("challenge:$body"), $signature)
            && $this->now - $time <= self::CHALLENGE_SECONDS
            && $this->accounts->attempts("challenge:$challenge", 0) === 0;
    }

    private function hash(string $text): string
    {
        return hash_hmac('sha256', $text, $this->secret);
    }

    private function encrypt(string $text): string
    {
        $nonce = random_bytes(12);
        $hidden = openssl_encrypt($text, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $nonce, $tag);
        return base64_encode($nonce . $tag . $hidden);
    }

    private function decrypt(string $text): string
    {
        $bytes = (string) base64_decode($text);
        return (string) openssl_decrypt(
            substr($bytes, 28),
            'aes-256-gcm',
            $this->key(),
            OPENSSL_RAW_DATA,
            substr($bytes, 0, 12),
            substr($bytes, 12, 16)
        );
    }

    private function key(): string
    {
        return hash_hkdf('sha256', $this->secret, 32, 'second step');
    }

    private static function digits(string $code): string
    {
        return (string) preg_replace('/\D/', '', $code);
    }

    private static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
