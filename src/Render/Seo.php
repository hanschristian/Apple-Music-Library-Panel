<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/** What the owner chooses for the search engines, and the redirects. */
final class Seo
{
    /** Setting with the redirects: {"<path>": "<path, own:ID or address>"}. */
    public const REDIRECTS = 'site.redirects';

    /**
     * Kinds of pages that can be left out of the search engines: the first part of their addresses, and their index.
     * The years of history/ have no index of their own: they are in the statistics.
     */
    public const KINDS = [
        'song' => 'songs/', 'album' => 'albums/', 'artist' => 'artists/', 'genre' => 'genres/', 'grouping' => 'grouping/',
        'date' => 'date/', 'language' => 'language/', 'country' => 'country/', 'playlist' => 'playlist/', 'radio' => 'radio/',
        'history' => 'history/',
    ];

    /** Name of the <meta> with the code of each service, which is in the setting site.verify.<service>. */
    public const SERVICES = [
        'google' => 'google-site-verification', 'bing' => 'msvalidate.01', 'yandex' => 'yandex-verification',
    ];

    /** @param array<string, mixed> $settings */
    public function __construct(private readonly array $settings, private readonly string $base)
    {
    }

    /** Whether the search engines can show a page. */
    public function isIndexed(string $path): bool
    {
        [$kind, $rest] = explode('/', $path, 2) + ['', ''];
        return $this->isOpen() && ($rest === '' || !in_array($kind, $this->settings['site.unindexed'] ?? [], true));
    }

    public function hasSitemap(): bool
    {
        return $this->isOpen() && ($this->settings['site.sitemap'] ?? true);
    }

    /** @return array<string, string> content of each <meta> by name */
    public function metas(string $path, bool $isIndexed): array
    {
        $metas = [];
        if (!$isIndexed) {
            $metas['robots'] = 'noindex, follow';
        } elseif ($this->settings['site.large_images'] ?? false) {
            $metas['robots'] = 'max-image-preview:large';
        }
        // The services look for their code in the home page.
        foreach ($path === '' ? self::SERVICES : [] as $service => $name) {
            if (isset($this->settings["site.verify.$service"])) {
                $metas[$name] = $this->settings["site.verify.$service"];
            }
        }
        return $metas;
    }

    /** Where the owner sends an address that is not of a page, as it is in the setting. */
    public function redirect(string $path): ?string
    {
        $all = $this->settings[self::REDIRECTS] ?? [];
        $list = preg_replace('~page/\d+/$~', '', $path);
        return $all[$path] ?? $all["$path/"] ?? $all[$list] ?? null;
    }

    private function isOpen(): bool
    {
        return $this->settings['site.search_engines'] ?? true;
    }
}
