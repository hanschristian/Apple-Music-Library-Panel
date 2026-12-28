<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\VoteStore;

/** Songs that the visitors vote for (docs/visitors.md). */
final class Votes extends Section
{
    private const SHOWN = 100;

    public function show(Request $request): array
    {
        $catalog = $this->desk->view->catalog;
        $store = new VoteStore($this->desk->db);
        return [
            'template' => 'votes', 'title' => $this->t('nav.votes'), 'songs' => $store->waiting($catalog, self::SHOWN),
            'played' => $store->played($catalog, 10),
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new VoteStore($this->desk->db);
        if ($action === 'forget') {
            return $store->remove($request->field('id')) ? Outcome::done('removed') : Outcome::error('form');
        }
        return parent::act($action, $request);
    }
}
