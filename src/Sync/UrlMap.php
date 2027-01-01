<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

/**
 * Gives every page its address and remembers all of them.
 *
 * An address never changes hands: it stays with the key that had it first, a renamed page leaves
 * a redirect behind and a page that leaves the library keeps an archive page.
 */
final class UrlMap
{
    /** @var array<string, array<string, mixed>> page by key: path, wanted, title, artist, parent, old, state, target */
    private array $pages;

    /** @var array<string, string> key by path */
    private array $owners = [];

    /** @var array<string, true> keys seen in this run */
    private array $used = [];

    /** @param array<string, array<string, mixed>> $pages */
    public function __construct(array $pages = [])
    {
        $this->pages = $pages;
        foreach ($pages as $key => $page) {
            $this->owners[$page['path']] = $key;
        }
        foreach ($pages as $key => $page) {
            foreach ($page['old'] ?? [] as $old) {
                $this->owners[$old] ??= $key;
            }
        }
    }

    public function has(string $key): bool
    {
        return isset($this->pages[$key]);
    }

    /**
     * @param list<string> $folders path segments before the slug
     * @param array<string, string|null> $details title, artist and parent of the archive page
     * @param list<string> $alternatives slugs to try before a number is added
     */
    public function assign(string $key, array $folders, string $slug, array $details, array $alternatives = []): string
    {
        $slug = $slug !== '' ? $slug : 'untitled';
        $address = static fn (string $last): string => implode('/', [...$folders, $last]) . '/';
        $wanted = $address($slug);
        $page = $this->pages[$key] ?? null;
        $path = $page && $page['wanted'] === $wanted ? $page['path'] : null;
        foreach ([$slug, ...$alternatives] as $candidate) {
            if ($path === null && $this->isFree($address($candidate), $key)) {
                $path = $address($candidate);
            }
        }
        for ($n = 2; $path === null; $n++) {
            if ($this->isFree($address("$slug-$n"), $key)) {
                $path = $address("$slug-$n");
            }
        }
        $old = $page['old'] ?? [];
        if ($page && $page['path'] !== $path) {
            $old[] = $page['path'];
        }
        $this->pages[$key] = $details + [
            'path' => $path,
            'wanted' => $wanted,
            'old' => array_values(array_diff(array_unique($old), [$path])),
            'state' => 'current',
            'target' => null,
        ];
        $this->owners[$path] = $key;
        $this->used[$key] = true;
        return $path;
    }

    /** The page of $key becomes a redirect to the page of $target. */
    public function merge(string $key, string $target): void
    {
        if (isset($this->pages[$key]) && !isset($this->used[$key])) {
            $this->pages[$key]['state'] = 'merged';
            $this->pages[$key]['target'] = $target;
            $this->used[$key] = true;
        }
    }

    /** The same, when only the addresses are known. */
    public function mergePath(string $path, string $target): void
    {
        if (isset($this->owners[$path], $this->owners[$target])) {
            $this->merge($this->owners[$path], $this->owners[$target]);
        }
    }

    /**
     * @param string $kind start of the keys that this run was about, such as "radio:". Empty: all of them
     * @return array<string, array<string, mixed>> every page; the ones of that kind not seen in this run are archived,
     *     unless they already led to a page that is still there
     */
    public function pages(string $kind = ''): array
    {
        foreach ($this->pages as $key => $page) {
            if (!isset($this->used[$key]) && str_starts_with((string) $key, $kind) && !$this->leadsSomewhere((string) $key)) {
                $this->pages[$key]['state'] = 'archived';
                $this->pages[$key]['target'] = null;
            }
        }
        return $this->pages;
    }

    private function leadsSomewhere(string $key): bool
    {
        for ($n = 0; $n < 20 && ($this->pages[$key]['state'] ?? null) === 'merged'; $n++) {
            $key = (string) $this->pages[$key]['target'];
        }
        return isset($this->used[$key]);
    }

    private function isFree(string $path, string $key): bool
    {
        return ($this->owners[$path] ?? $key) === $key;
    }
}
