<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\DiscogsStore;
use MusicLibrary\Storage\PanelStore;

/** Figures of the library and what needs attention. */
final class Dashboard extends Section
{
    private const PAGE = 100;

    /** Things that visitors notice. The others are only improvements. */
    public const WARNINGS = ['songs_genre', 'songs_year', 'albums_cover', 'streams_http'];

    public function show(Request $request): array
    {
        $store = new PanelStore($this->desk->db);
        $list = $request->text('list');
        if (in_array($list, self::lists(), true)) {
            $items = $this->withoutImage($store, $list);
            $total = $items === null ? $store->countAttention($list) : count($items);
            $pages = max(1, (int) ceil($total / self::PAGE));
            $number = min(self::pageNumber($request), $pages);
            $start = ($number - 1) * self::PAGE;
            return [
                'template' => 'attention', 'title' => $this->t("attention.$list"), 'list' => $list, 'total' => $total,
                'items' => $items === null
                    ? $store->attention($list, self::PAGE, $start)
                    : array_slice($items, $start, self::PAGE),
                'pager' => ['number' => $number, 'total' => $pages, 'base' => "?list=$list"],
                'parent' => ['', $this->t('nav.dashboard')],
                'countries' => $list === 'artists_country' ? $this->desk->countries() : [],
                'sent' => ['artist' => $request->field('artist', 300), 'country' => $request->field('country', 100)],
            ];
        }
        $attention = [];
        foreach (self::lists() as $name) {
            $items = $this->withoutImage($store, $name);
            $attention[$name] = $items === null ? $store->countAttention($name) : count($items);
        }
        $figures = $store->figures();
        return [
            'template' => 'dashboard', 'title' => $this->t('nav.dashboard'), 'figures' => $figures,
            'attention' => array_filter($attention), 'plays' => $store->matchedPlays(),
            'photos' => $figures['album_artists'] - $attention['artists_photo'],
            'discogs' => (new DiscogsStore($this->desk->db))->counts(),
            'updated' => (int) ($this->desk->view->settings['library.updated_at'] ?? 0),
            'access' => $this->desk->access,
            'isConnected' => $this->desk->agent->get('seen') !== null,
            'isWaiting' => ($this->desk->agent->jobs()['sync']['state'] ?? '') === 'waiting',
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        if ($action === 'country') {
            return (new Names($this->desk))->act($action, $request);
        }
        if ($action !== 'refresh') {
            return Outcome::error('form');
        }
        $this->desk->agent->ask('sync', $this->desk->now);
        return Outcome::done('asked');
    }

    /** @return list<string> */
    private static function lists(): array
    {
        return [...PanelStore::attentionLists(), 'albums_cover', 'artists_photo'];
    }

    /** @return list<array<string, mixed>>|null null when the list is not about images */
    private function withoutImage(PanelStore $store, string $list): ?array
    {
        $images = $this->desk->view->images;
        return match ($list) {
            'albums_cover' => array_values(array_filter(
                $store->withImage('albums'),
                static fn (array $item): bool => $images->cover($item['path']) === null
            )),
            'artists_photo' => array_values(array_filter(
                $store->withImage('artists'),
                static fn (array $item): bool => $images->photo($item['path']) === null
            )),
            default => null,
        };
    }
}
