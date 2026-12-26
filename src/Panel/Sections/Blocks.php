<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Desk;
use MusicLibrary\Panel\InvalidValue;
use MusicLibrary\Panel\Field;
use MusicLibrary\Panel\LayoutEditor;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Layout;
use MusicLibrary\Render\Request;

/** Blocks of the home page, or of the other kinds of page. */
final class Blocks extends Section
{
    private const MOST_ITEMS = 100;

    public function __construct(Desk $desk, private readonly bool $isHome)
    {
        parent::__construct($desk);
    }

    public function show(Request $request): array
    {
        $page = $this->page($request);
        $columns = $this->desk->view->layout->editable($page);
        $used = array_column(array_merge(...array_values($columns)), 'block');
        return [
            'template' => $this->isHome ? 'home' : 'pages', 'title' => $this->t($this->isHome ? 'nav.home' : 'nav.pages'),
            'page' => $page, 'columns' => $columns, 'pages' => array_keys(Layout::DEFAULTS),
            'available' => array_values(array_diff(Layout::catalogue($page), $used)),
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $page = $this->page($request);
        if ($action === 'reset') {
            $this->save($page, null);
            return Outcome::done('reset');
        }
        if ($action !== 'blocks') {
            return parent::act($action, $request);
        }
        $editor = new LayoutEditor($this->desk->view->layout->editable($page));
        $known = Layout::catalogue($page);
        foreach ($this->values($request, 'limit', $known) as $block => $limit) {
            try {
                $editor->set($block, 'limit', (new Field('whole', null, 1, self::MOST_ITEMS))->read($limit));
            } catch (InvalidValue $error) {
                return Outcome::invalid($error, "limit[$block]");
            }
        }
        foreach ($this->values($request, 'on', $known) as $block => $isOn) {
            $editor->set($block, 'enabled', $isOn === '1');
        }
        [$do, $block, $column, $index] = explode(':', $request->field('do')) + ['', '', '', ''];
        if (in_array($block, $known, true)) {
            $limit = Layout::limit($page, $block);
            $new = $limit ? ['limit' => $limit] : [];
            $column = $this->isHome || $column !== 'left' ? 'right' : 'left';
            match ($do) {
                'up' => $editor->move($block, -1),
                'down' => $editor->move($block, 1),
                'cross' => $this->isHome ? null : $editor->cross($block),
                'remove' => $this->isHome ? null : $editor->remove($block),
                'place' => $editor->place($block, $column, (int) $index, $new),
                default => null,
            };
        }
        $this->save($page, $editor->columns);
        return Outcome::done();
    }

    private function page(Request $request): string
    {
        $page = $request->text('page');
        return $this->isHome ? 'home' : (isset(Layout::DEFAULTS[$page]) ? $page : 'album');
    }

    /** @param array{left: list<array<string, mixed>>, right: list<array<string, mixed>>}|null $columns */
    private function save(string $page, ?array $columns): void
    {
        if ($page === 'home') {
            $this->desk->settings->edit('home_layout', $columns['right'] ?? null);
            return;
        }
        $this->desk->settings->edit("layouts.$page.left", $columns['left'] ?? null);
        $this->desk->settings->edit("layouts.$page.right", $columns['right'] ?? null);
    }

    /**
     * @param list<string> $known
     * @return array<string, string>
     */
    private function values(Request $request, string $name, array $known): array
    {
        $values = $request->form[$name] ?? [];
        return is_array($values)
            ? array_filter(array_intersect_key($values, array_flip($known)), is_string(...))
            : [];
    }
}
