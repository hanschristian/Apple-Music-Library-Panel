<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

final class SettingsStore
{
    public function __construct(private readonly Db $db)
    {
    }

    /** Writes a value that no person has written. What was written in the panel stays. */
    public function set(string $name, mixed $value): void
    {
        if (!$this->db->value('SELECT edited FROM settings WHERE name = ?', [$name])) {
            $this->db->upsert('settings', ['name' => $name, 'value' => self::json($value)], ['name']);
        }
    }

    /** Writes a value of the panel. No import replaces it. Null: the default value. */
    public function edit(string $name, mixed $value): void
    {
        $this->db->upsert('settings', ['name' => $name, 'value' => self::json($value), 'edited' => 1], ['name']);
    }

    /** @return array<string, mixed> every setting by name. The ones with the default value are left out */
    public function all(): array
    {
        return array_filter(array_map(
            static fn (string $json): mixed => json_decode($json, true, 64, JSON_THROW_ON_ERROR),
            $this->db->pairs('SELECT name, value FROM settings')
        ), static fn (mixed $value): bool => $value !== null);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $json = $this->db->value('SELECT value FROM settings WHERE name = ?', [$name]);
        return $json === false ? $default : json_decode($json, true, 64, JSON_THROW_ON_ERROR) ?? $default;
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
