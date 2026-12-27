<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Field;
use MusicLibrary\Panel\InvalidValue;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\VoteStore;
use MusicLibrary\Sync\Text;

/** Songs that the visitors vote for, and their playlist in Music (docs/visitors.md). */
final class Votes extends Section
{
    /** ID of the playlist. The same one always, so its songs are replaced. */
    public const PLAYLIST = 'web:most-voted';

    private const SHOWN = 100;

    public function show(Request $request): array
    {
        $catalog = $this->desk->view->catalog;
        $store = new VoteStore($this->desk->db);
        $playlist = $this->desk->db->rows('SELECT name, path FROM playlists WHERE uid = ?', [self::PLAYLIST])[0] ?? null;
        return [
            'template' => 'votes', 'title' => $this->t('nav.votes'), 'songs' => $store->waiting($catalog, self::SHOWN),
            'played' => $store->played($catalog, 10), 'playlist' => $playlist, 'most' => self::SHOWN,
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new VoteStore($this->desk->db);
        if ($action === 'forget') {
            return $store->remove($request->field('id')) ? Outcome::done('removed') : Outcome::error('form');
        }
        if ($action !== 'voted_playlist') {
            return parent::act($action, $request);
        }
        $name = $request->field('name', 200);
        if ($name === '') {
            return Outcome::error('required', field: 'name');
        }
        try {
            $most = (new Field('whole', null, 1, self::SHOWN))->read($request->field('most'));
        } catch (InvalidValue $error) {
            return Outcome::invalid($error, 'most');
        }
        $songs = array_column($store->waiting($this->desk->view->catalog, $most), 'uid');
        if (!$songs) {
            return Outcome::error('no_votes');
        }
        $this->desk->db->transaction(function () use ($name, $songs): void {
            $this->desk->library->savePlaylist(self::PLAYLIST, [
                'name' => $name, 'sort' => Text::sortKey($name), 'parent_uid' => null, 'in_music' => 1,
                'rules' => json_encode(['songs' => $songs], JSON_THROW_ON_ERROR),
            ]);
            $this->desk->rebuild();
        });
        return Outcome::done('playlist_asked', ['name' => $name]);
    }
}
