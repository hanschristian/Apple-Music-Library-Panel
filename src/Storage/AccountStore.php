<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

/** The person who enters the panel: password, passkeys, sessions and failed attempts. */
final class AccountStore
{
    public function __construct(private readonly Db $db)
    {
    }

    public function isEmpty(): bool
    {
        return !$this->db->value('SELECT COUNT(*) FROM users');
    }

    /** @return array<string, mixed>|null */
    public function user(int $id): ?array
    {
        return $this->db->rows('SELECT * FROM users WHERE id = ?', [$id])[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function userByEmail(string $email): ?array
    {
        return $this->db->rows('SELECT * FROM users WHERE email = ?', [mb_strtolower($email)])[0] ?? null;
    }

    public function addUser(string $email, string $password, int $now): int
    {
        $this->db->run(
            'INSERT INTO users (email, password, created_at) VALUES (?, ?, ?)',
            [mb_strtolower($email), $password, $now]
        );
        return (int) $this->db->value('SELECT id FROM users WHERE email = ?', [mb_strtolower($email)]);
    }

    /** @param array<string, scalar|null> $values */
    public function updateUser(int $id, array $values): void
    {
        $columns = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($values)));
        $this->db->run("UPDATE users SET $columns WHERE id = ?", [...array_values($values), $id]);
    }

    /** Deletes the account, with its passkeys and sessions. */
    public function clear(): void
    {
        $this->db->run('DELETE FROM users');
    }

    // Passkeys

    /** @return list<array<string, mixed>> */
    public function passkeys(int $user): array
    {
        return $this->db->rows('SELECT * FROM passkeys WHERE user_id = ? ORDER BY created_at', [$user]);
    }

    /** @return array<string, mixed>|null */
    public function passkey(string $id): ?array
    {
        return $this->db->rows('SELECT * FROM passkeys WHERE id = ?', [$id])[0] ?? null;
    }

    /** @param array<string, scalar|null> $passkey */
    public function savePasskey(array $passkey): void
    {
        $this->db->upsert('passkeys', $passkey, ['id']);
    }

    public function usePasskey(string $id, int $counter, int $now): void
    {
        $this->db->run('UPDATE passkeys SET counter = ?, used_at = ? WHERE id = ?', [$counter, $now, $id]);
    }

    public function deletePasskey(int $user, string $id): void
    {
        $this->db->run('DELETE FROM passkeys WHERE user_id = ? AND id = ?', [$user, $id]);
    }

    // Sessions

    /** @param array<string, scalar|null> $session */
    public function addSession(array $session): void
    {
        $this->db->upsert('sessions', $session, ['id']);
    }

    /** @return array<string, mixed>|null */
    public function session(string $id, int $seenAfter): ?array
    {
        return $this->db->rows('SELECT * FROM sessions WHERE id = ? AND seen_at > ?', [$id, $seenAfter])[0] ?? null;
    }

    public function touchSession(string $id, int $now): void
    {
        $this->db->run('UPDATE sessions SET seen_at = ? WHERE id = ?', [$now, $id]);
    }

    /** @param array<string, mixed> $data */
    public function setSessionData(string $id, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->db->run('UPDATE sessions SET data = ? WHERE id = ?', [$json, $id]);
    }

    public function deleteSession(string $id): void
    {
        $this->db->run('DELETE FROM sessions WHERE id = ?', [$id]);
    }

    public function deleteOtherSessions(int $user, string $id): void
    {
        $this->db->run('DELETE FROM sessions WHERE user_id = ? AND id <> ?', [$user, $id]);
    }

    /** @return list<array<string, mixed>> */
    public function sessions(int $user, int $seenAfter): array
    {
        return $this->db->rows(
            'SELECT * FROM sessions WHERE user_id = ? AND complete = 1 AND seen_at > ? ORDER BY seen_at DESC',
            [$user, $seenAfter]
        );
    }

    // Attempts

    public function attempts(string $name, int $after): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM attempts WHERE name = ? AND at > ?', [$name, $after]);
    }

    public function addAttempt(string $name, int $now): void
    {
        $this->db->run('INSERT INTO attempts (name, at) VALUES (?, ?)', [$name, $now]);
    }

    /** Deletes what is too old to matter. */
    public function clean(int $attemptsBefore, int $sessionsBefore): void
    {
        $this->db->run('DELETE FROM attempts WHERE at < ?', [$attemptsBefore]);
        $this->db->run('DELETE FROM sessions WHERE seen_at < ?', [$sessionsBefore]);
    }
}
