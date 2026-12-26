<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

final class SettingsStore
{
    public function __construct(private readonly Db $db)
    {
    }

    public function set(string $name, mixed $value): void
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->db->upsert('settings', ['name' => $name, 'value' => $json], ['name']);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $json = $this->db->value('SELECT value FROM settings WHERE name = ?', [$name]);
        return $json === false ? $default : json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }
}
