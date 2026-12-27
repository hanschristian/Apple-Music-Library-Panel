<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\RecommendationStore;

/** Songs that the visitors recommend, and which ones are on the website (docs/visitors.md). */
final class Recommendations extends Section
{
    private const PAGE = 50;

    /** States that each button gives. */
    private const STATES = ['accept' => 'published', 'spam' => 'spam', 'reject' => 'deleted'];

    public function show(Request $request): array
    {
        $store = new RecommendationStore($this->desk->db);
        $store->purge($this->desk->now);
        $counts = $store->counts();
        $tab = isset($counts[$request->text('tab')]) ? $request->text('tab') : 'waiting';
        $pages = max(1, (int) ceil($counts[$tab] / self::PAGE));
        $number = min(self::pageNumber($request), $pages);
        return [
            'template' => 'recommendations', 'title' => $this->t('nav.recommendations'), 'tab' => $tab, 'counts' => $counts,
            'recommended' => $store->listed($tab, $this->desk->view->catalog, self::PAGE, ($number - 1) * self::PAGE),
            'pager' => ['number' => $number, 'total' => $pages, 'base' => "recommendations/?tab=$tab"],
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new RecommendationStore($this->desk->db);
        if ($action === 'empty') {
            $store->emptyBin();
            return Outcome::done('emptied');
        }
        $song = isset(self::STATES[$action]) ? $store->find((int) $request->field('id')) : null;
        if ($song === null) {
            return parent::act($action, $request);
        }
        $store->setState($song['id'], self::STATES[$action], $this->desk->now);
        return Outcome::done("recommendation_$action", ['name' => $song['title']]);
    }
}
