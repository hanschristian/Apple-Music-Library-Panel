<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Comments as Form;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\CommentStore;

/** The comments of the visitors: which ones are published, and the answers of the owner (docs/visitors.md). */
final class Comments extends Section
{
    private const PAGE = 50;

    /** States that each button gives. */
    private const STATES = ['publish' => 'published', 'spam' => 'spam', 'reject' => 'deleted'];

    public function show(Request $request): array
    {
        $store = new CommentStore($this->desk->db);
        $store->purge($this->desk->now);
        $counts = $store->counts();
        $tab = isset($counts[$request->text('tab')]) ? $request->text('tab') : 'waiting';
        $pages = max(1, (int) ceil($counts[$tab] / self::PAGE));
        $number = min(self::pageNumber($request), $pages);
        $view = $this->desk->view;
        return [
            'template' => 'comments', 'title' => $this->t('nav.comments'), 'tab' => $tab, 'counts' => $counts,
            'comments' => array_map(static fn (array $c): array => [
                'title' => $c['title'] ?? ($c['path'] === null ? null : (array_column($view->ownPages(), 'title', 'path')[$c['path']] ?? $view->pageName($c['path']))),
            ] + $c, $store->listed($tab, self::PAGE, ($number - 1) * self::PAGE)),
            'pager' => ['number' => $number, 'total' => $pages, 'base' => "comments/?tab=$tab"],
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new CommentStore($this->desk->db);
        if ($action === 'empty') {
            $store->emptyBin();
            return Outcome::done('emptied');
        }
        $comment = $store->find((int) $request->field('id'));
        if ($comment === null) {
            return parent::act($action, $request);
        }
        if (isset(self::STATES[$action])) {
            $store->setState($comment['id'], self::STATES[$action], $this->desk->now);
            return Outcome::done("comment_$action", ['name' => $comment['name']]);
        }
        return $action === 'answer' ? $this->answer($store, $comment, $request) : Outcome::error('form');
    }

    /** Publishes the answer and, if it was not yet, the comment. @param array<string, mixed> $comment */
    private function answer(CommentStore $store, array $comment, Request $request): Outcome
    {
        $settings = $this->desk->view->settings;
        $name = (string) ($settings['comments.name'] ?? '') ?: $this->desk->view->custom('title');
        $text = Form::clean($request->form)['text'];
        if ($text === '') {
            return Outcome::error('required', field: 'text');
        }
        $this->desk->db->transaction(function () use ($store, $comment, $name, $text): void {
            if ($comment['state'] !== 'published') {
                $store->setState($comment['id'], 'published', $this->desk->now);
            }
            $store->add([
                'page' => $comment['page'], 'parent_id' => $comment['parent_id'] ?? $comment['id'], 'name' => $name,
                'text' => mb_substr($text, 0, Form::TEXT), 'is_owner' => 1, 'state' => 'published', 'reason' => null, 'visitor' => null,
            ], $this->desk->now);
        });
        return Outcome::done('comment_answered', ['name' => $comment['name']]);
    }
}
