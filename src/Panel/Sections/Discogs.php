<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\DiscogsStore;

/** Which record of Discogs each album is. */
final class Discogs extends Section
{
    public const LISTS = ['review', 'none', 'chosen'];

    private const PAGE = 20;

    public function show(Request $request): array
    {
        $store = new DiscogsStore($this->desk->db);
        $counts = $store->counts();
        $list = $this->list($request);
        $pages = max(1, (int) ceil($counts[$list] / self::PAGE));
        // The last album of the last page can have gone to another list.
        $number = min(self::pageNumber($request), $pages);
        return [
            'template' => 'discogs', 'title' => $this->t('nav.discogs'), 'counts' => $counts, 'list' => $list,
            'albums' => $store->albums($list, self::PAGE, ($number - 1) * self::PAGE),
            'pager' => ['number' => $number, 'total' => $pages, 'base' => "discogs/?list=$list"],
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new DiscogsStore($this->desk->db);
        $album = $store->album((int) $request->field('album'));
        if ($album === null) {
            return Outcome::error('form');
        }
        $name = ['name' => $album['title']];
        if ($action === 'none') {
            $store->chooseNone($album['id']);
            return Outcome::done('no_match', $name);
        }
        if ($action === 'undo') {
            $store->undo($album['id']);
            return Outcome::done('undone', $name);
        }
        $address = $request->field('address');
        if ($address !== '') {
            if (!preg_match('~^(?:https?://)?(?:www\.)?discogs\.com/(?:[a-z-]+/)?(master|release)/(\d{1,12})\b~i', $address, $match)) {
                return Outcome::error('discogs_address', field: 'address');
            }
        } else {
            $match = ['', 'master', $request->field('master')];
        }
        if ((int) $match[2] < 1) {
            return Outcome::error('discogs_choose');
        }
        $store->choose($album['id'], strtolower($match[1]), (int) $match[2]);
        return Outcome::done('matched', $name);
    }

    private function list(Request $request): string
    {
        $list = $request->text('list');
        return in_array($list, self::LISTS, true) ? $list : self::LISTS[0];
    }
}
