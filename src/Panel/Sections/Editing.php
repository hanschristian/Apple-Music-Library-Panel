<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Field;
use MusicLibrary\Panel\HtmlCleaner;
use MusicLibrary\Panel\InvalidValue;
use MusicLibrary\Panel\LayoutEditor;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Layout;
use MusicLibrary\Render\Pages;
use MusicLibrary\Render\Request;

/** What the owner changes on the pages of the website, with the forms of PageEditor. It has no page of its own. */
final class Editing extends Section
{
    private const MOST_ITEMS = 100;

    public function show(Request $request): array
    {
        $page = $this->page($request);
        return $page === null
            ? ['template' => 'missing', 'title' => $this->t('missing')]
            : ['template' => 'problem', 'title' => $this->t('errors.title'), 'site' => PageEditor::path($page) . '?edit'];
    }

    public function act(string $action, Request $request): Outcome
    {
        $page = $this->page($request);
        if ($page === null) {
            return Outcome::error('form');
        }
        $outcome = match ($action) {
            'blocks' => $this->changeBlocks($page, $request),
            'reset' => $this->reset(Layout::type($page['type'])),
            'text' => $this->writeText($page, $request),
            default => parent::act($action, $request),
        };
        if ($outcome->isError) {
            return $outcome;
        }
        [, $block] = explode(':', $request->field('do')) + ['', ''];
        $place = preg_match('/^[a-z_]+$|^text-\d+$/', $block) ? "#edit-$block" : '';
        return $outcome->at(PageEditor::path($page) . "?edit$place");
    }

    /** @return array<string, mixed>|null the page of the website that the form is for */
    private function page(Request $request): ?array
    {
        $page = (new Pages($this->desk->view))->find($request->field('page', 1000));
        return isset($page['type']) ? $page : null;
    }

    /** @param array<string, mixed> $page */
    private function changeBlocks(array $page, Request $request): Outcome
    {
        $type = Layout::type($page['type']);
        $isHome = $type === 'home';
        $before = $this->desk->view->layout->columns($type);
        $texts = $this->desk->own->texts($page['key']);
        $editor = new LayoutEditor(Layout::withTexts($before, $texts, $isHome));
        $known = Layout::catalogue($type);

        $limits = $request->form['limit'] ?? [];
        foreach (is_array($limits) ? array_intersect_key($limits, array_flip($known)) : [] as $block => $limit) {
            try {
                $editor->set($block, 'limit', (new Field('whole', null, 1, self::MOST_ITEMS))->read($limit));
            } catch (InvalidValue $error) {
                return Outcome::invalid($error, "limit[$block]");
            }
        }

        [$do, $block, $column, $index] = explode(':', $request->field('do')) + ['', '', '', ''];
        $column = $isHome || $column !== 'left' ? 'right' : 'left';
        // What is new goes under the heading of the page.
        $top = (int) (($editor->columns['right'][0]['block'] ?? '') === 'header');
        if ($do === 'add' && $block === 'text') {
            $id = $this->desk->own->addText($page['key'], 'right', '', $this->desk->now);
            $texts[] = $text = ['id' => $id, 'side' => 'right', 'after' => '', 'versions' => []];
            $editor->place("text-$id", 'right', $top, ['text' => $text]);
        } elseif ($do === 'restore') {
            $text = array_column($this->desk->own->texts($page['key'], true), null, 'id')[(int) $block] ?? null;
            if ($text !== null) {
                $this->desk->own->restoreText($text['id']);
                $texts[] = $text;
                $editor->place("text-{$text['id']}", 'right', $top, ['text' => $text]);
            }
        } elseif (in_array($block, $known, true) || isset($editor->find($block)[0])) {
            match ($do) {
                'up' => $editor->move($block, -1),
                'down' => $editor->move($block, 1),
                'cross' => $isHome ? null : $editor->cross($block),
                'remove' => $editor->remove($block),
                'add' => $editor->place($block, 'right', $top),
                'place' => $editor->place($block, $column, (int) $index),
                default => null,
            };
        }
        $this->desk->db->transaction(function () use ($type, $before, $texts, $editor): void {
            $this->save($type, $before, $texts, $editor->columns);
        });
        return Outcome::done();
    }

    /**
     * @param array{left: list<array<string, mixed>>, right: list<array<string, mixed>>} $before
     * @param list<array<string, mixed>> $texts that the page had, or has now
     * @param array{left: list<array<string, mixed>>, right: list<array<string, mixed>>} $columns with the texts
     */
    private function save(string $type, array $before, array $texts, array $columns): void
    {
        $blocks = ['left' => [], 'right' => []];
        $gone = array_column($texts, 'id', 'id');
        foreach ($columns as $side => $items) {
            $after = '';
            foreach ($items as $position => $item) {
                if (isset($item['text'])) {
                    $this->desk->own->placeText($item['text']['id'], $side, $after, $position);
                    unset($gone[$item['text']['id']]);
                } else {
                    $after = $item['block'];
                    $blocks[$side][] = array_intersect_key($item, ['block' => true, 'limit' => true]);
                }
            }
        }
        foreach ($gone as $id) {
            $this->desk->own->deleteText($id, $this->desk->now);
        }
        if ($blocks !== $before) {
            $this->desk->settings->edit("blocks.$type", $blocks);
        }
    }

    /** The blocks that this kind of page has by default. The texts stay. */
    private function reset(string $type): Outcome
    {
        $settings = $this->desk->settings;
        $names = $type === 'home' ? ['home_layout', 'nowplaying.home_position'] : ["layouts.$type.left", "layouts.$type.right"];
        foreach (["blocks.$type", ...$names] as $name) {
            $settings->edit($name, null);
        }
        $playing = $settings->get('nowplaying.pages');
        if (is_array($playing)) {
            $others = array_values(array_diff($playing, [$type]));
            $settings->edit('nowplaying.pages', $type === 'home' ? ['home', ...$others] : $others);
        }
        return Outcome::done('reset');
    }

    /** @param array<string, mixed> $page */
    private function writeText(array $page, Request $request): Outcome
    {
        $id = (int) $request->field('id');
        if (!in_array($id, array_column($this->desk->own->texts($page['key']), 'id'), true)) {
            return Outcome::error('form');
        }
        // The script sends only the field that changed.
        $values = [];
        foreach (['title' => new Field('text', null, 0, 200), 'html' => new Field('html', null, 0, 50000)] as $name => $field) {
            if (isset($request->form[$name])) {
                $values[$name] = $field->read($request->form[$name]);
            }
        }
        if (isset($values['html'])) {
            $values['html'] = HtmlCleaner::paragraphs($values['html']);
        }
        if ($values) {
            $this->desk->own->writeText($id, $this->desk->view->text->language, $values, $this->desk->now);
        }
        return Outcome::done();
    }
}
