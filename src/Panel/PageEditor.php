<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\I18n\Languages;
use MusicLibrary\Render\Layout;
use MusicLibrary\Render\View;

/**
 * The tools of the owner on the pages of the website: a bar on every page and, while a page is being
 * changed, buttons on each block. Only the owner receives them. Sections\Editing gets their forms.
 */
final class PageEditor
{
    /** ID of the form that the buttons of the blocks send. */
    public const FORM = 'edit-blocks';

    public readonly Form $form;

    /**
     * @param array<string, mixed> $page from Pages::find(). Without a type, it has no blocks to change
     * @param array{text: string, error: bool}|null $message result of the last action
     */
    public function __construct(
        private readonly View $view,
        private readonly array $page,
        string $token,
        private readonly ?array $message,
    ) {
        $this->form = new Form($view, $token);
    }

    /** Address of the page of the website, where its first part is when it is a list. */
    public static function path(array $page): string
    {
        return $page['pager']['base'] ?? $page['path'];
    }

    public function bar(): string
    {
        $type = $this->page['type'] ?? null;
        $isEditing = $this->view->editor !== null;
        return $this->view->render('edit/bar', [
            'editor' => $this, 'form' => $this->form, 'path' => self::path($this->page), 'message' => $this->message,
            'canEdit' => $type !== null, 'isEditing' => $isEditing,
            'available' => $isEditing ? $this->available($type) : [],
            'deleted' => $isEditing ? array_map($this->excerpt(...), $this->view->own->texts($this->page['key'], true)) : [],
        ]);
    }

    /** Start of a form that Sections\Editing gets. */
    public function open(string $action, string $attributes = '', string $class = ''): string
    {
        return $this->form->open($action, "action=\"{$this->view->url('admin/edit/')}\" $attributes", $class)
            . $this->form->hidden('page', self::path($this->page));
    }

    /**
     * One block, with its buttons.
     *
     * @param array<string, mixed> $block from Layout::rows()
     * @param string $html nothing when there is nothing to show on this page
     */
    public function block(string $side, array $block, string $html): string
    {
        $text = $block['text'] ?? null;
        return $this->view->render('edit/block', [
            'editor' => $this, 'form' => $this->form, 'block' => $block, 'side' => $side, 'html' => trim($html),
            'isHome' => $this->page['type'] === 'home',
            'name' => $text === null
                ? $this->view->text->t(Layout::label($this->page['type'], $block['block']))
                : $this->form->text('blocks.text'),
            'others' => array_diff_key(array_intersect_key(Languages::ALL, $text['versions'] ?? []), [
                $this->view->text->language => '',
            ]),
        ]);
    }

    /** The whole page. @param array{left: string, right: string} $columns HTML */
    public function page(array $columns): string
    {
        $type = Layout::type($this->page['type']);
        return $this->view->render('edit/page', [
            'editor' => $this, 'form' => $this->form, 'columns' => $columns, 'type' => $type,
            'options' => Fields::PAGE_OPTIONS[$type] ?? [],
            'isPlaying' => $this->view->layout->has($type, 'nowplaying'),
        ]);
    }

    /** A button of a block. */
    public function button(string $do, string $block, string $sign, string $name): string
    {
        $title = $this->form->t("block_buttons.$do", ['name' => $name]);
        return '<button class="mini" form="' . self::FORM . "\" name=\"do\" value=\"$do:$block\" title=\"$title\""
            . " aria-label=\"$title\">$sign</button>";
    }

    /** @return array<string, string> names of the blocks that are not on the page */
    private function available(string $type): array
    {
        $names = [];
        $used = array_column(array_merge(...array_values($this->view->layout->columns($type))), 'block');
        foreach (array_diff(Layout::catalogue($type), $used) as $block) {
            $names[$block] = $this->view->text->t(Layout::label($type, $block));
        }
        return $names;
    }

    /** @param array<string, mixed> $text @return array{id: int, name: string} title of a text, or how it starts */
    private function excerpt(array $text): array
    {
        $version = $text['versions'][$this->view->text->language] ?? reset($text['versions']);
        $start = $version['title'] ?: html_entity_decode(strip_tags(str_replace('<', ' <', $version['html'])), ENT_QUOTES | ENT_HTML5);
        return ['id' => $text['id'], 'name' => mb_strimwidth(trim($start), 0, 60, '…')];
    }
}
