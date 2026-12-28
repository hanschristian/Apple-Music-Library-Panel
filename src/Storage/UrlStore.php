<?php
declare(strict_types=1);

namespace MusicLibrary\Storage;

final class UrlStore
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, array<string, mixed>> pages by key, as UrlMap needs them */
    public function load(): array
    {
        $pages = $old = [];
        foreach ($this->db->rows('SELECT * FROM urls') as $row) {
            if ($row['state'] === 'moved') {
                $old[$row['key']][] = $row['path'];
            } else {
                $pages[$row['key']] = $row + ['old' => []];
            }
        }
        foreach ($old as $key => $paths) {
            $pages[$key]['old'] = $paths;
        }
        return $pages;
    }

    /**
     * Leaves these addresses and no other one. Only the ones that change are written.
     *
     * @param array<string, array<string, mixed>> $pages
     */
    public function replace(array $pages): void
    {
        $empty = ['path' => null, 'key' => null, 'state' => 'moved', 'target' => null, 'wanted' => null, 'title' => null,
            'artist' => null, 'parent' => null];
        $rows = [];
        foreach ($pages as $key => $page) {
            $rows[$page['path']] = ['key' => (string) $key] + array_intersect_key($page, $empty) + $empty;
        }
        foreach ($pages as $key => $page) {
            foreach ($page['old'] ?? [] as $path) {
                // An address that another page uses now is not a redirect any more.
                $rows[$path] ??= ['path' => $path, 'key' => (string) $key] + $empty;
            }
        }
        foreach ($this->db->rows('SELECT * FROM urls') as $old) {
            // Two arrays with the same values are equal in any order.
            if (isset($rows[$old['path']]) && $rows[$old['path']] == $old) {
                unset($rows[$old['path']]);
            } else {
                $this->db->run('DELETE FROM urls WHERE path = ?', [$old['path']]);
            }
        }
        foreach ($rows as $row) {
            $this->db->upsert('urls', $row, ['path']);
        }
    }

    /**
     * What to do with an address: show a page (current or archived) or redirect to another path.
     *
     * @return array{state: string, key: string, path: string, title: ?string, artist: ?string, parent: ?string}|null
     */
    public function find(string $path): ?array
    {
        $row = $this->db->rows('SELECT * FROM urls WHERE path = ?', [$path])[0] ?? null;
        while ($row && in_array($row['state'], ['moved', 'merged'], true)) {
            $key = $row['state'] === 'moved' ? $row['key'] : $row['target'];
            $row = $this->db->rows("SELECT * FROM urls WHERE key = ? AND state <> 'moved'", [$key])[0] ?? null;
        }
        return $row;
    }
}
