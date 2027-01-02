<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\I18n\Languages;
use MusicLibrary\Panel\Sections\Editing;
use MusicLibrary\Render\Layout;
use MusicLibrary\Render\View;
use MusicLibrary\Storage\TextSource;

/**
 * The tools of the owner on the pages of the website: a bar on every page and, while a page is being
 * changed, buttons on each block. Only the owner receives them. Sections\Editing gets their forms.
 */
final class PageEditor
{
    /** ID of the form that the buttons of the blocks send. */
    public const FORM = 'edit-blocks';

    /** ID of the form with the tags of the songs. */
    public const SONGS = 'song-tags';

    /** Pages where the tags of their songs are corrected, by their type. */
    public const WITH_TAGS = ['song', 'album', 'artist'];

    public readonly Form $form;

    /**
     * @param array<string, mixed> $page from Pages::find(). Without a type, it has no blocks to change
     * @param array{text: string, error: bool}|null $message result of the last action
     * @param array<string, mixed>|null $songs from Sections\Songs::ofPage(), when their tags can be corrected
     */
    public function __construct(
        private readonly View $view,
        private readonly array $page,
        string $token,
        private readonly ?array $message,
        private readonly ?array $songs = null,
    ) {
        $this->form = new Form($view, $token);
    }

    /** Pages whose songs can be corrected, by their type. */
    private const WITH_SONGS = [
        'song', 'album', 'artist', 'playlist', 'genre', 'grouping', 'language', 'country', 'decade', 'year', 'combine',
    ];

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
            'canEdit' => $type !== null, 'isEditing' => $isEditing, 'songs' => $this->songs(),
            'background' => $type === null ? '' : $this->view->render('edit/background', [
                'editor' => $this, 'form' => $this->form, 'backgrounds' => $this->view->backgrounds,
            ]),
        ]);
    }

    /** Address of the songs of this page in the panel (Sections\Songs), or null. */
    private function songs(): ?string
    {
        $combination = $this->page['combination'] ?? null;
        if (!in_array($this->page['type'] ?? null, self::WITH_SONGS, true) || $combination?->scope() === null && $combination) {
            return null;
        }
        return 'admin/songs/?of=' . rawurlencode(self::path($this->page) . ($combination ? '?' . $combination->query() : ''));
    }

    /** Start of a form that Sections\Editing gets. */
    public function open(string $action, string $attributes = '', string $class = ''): string
    {
        return $this->form->open($action, "action=\"{$this->view->url('admin/edit/')}\" $attributes", $class)
            . $this->form->hidden('page', self::path($this->page))
            . ($this->view->editor === null ? $this->form->hidden('view', '1') : '');
    }

    /**
     * One block, with its buttons.
     *
     * @param array<string, mixed> $block from Layout::rows()
     * @param string $html nothing when there is nothing to show on this page
     * @param int $total blocks in its column
     * @param string $size of its row
     */
    public function block(array $block, string $html, int $total, string $size, int $column): string
    {
        $text = $block['text'] ?? null;
        $type = Layout::type($this->page['type']);
        return $this->view->render('edit/block', [
            'editor' => $this, 'form' => $this->form, 'block' => $block, 'html' => trim($html),
            'canCross' => Layout::ROWS[$size] > 1, 'canShare' => $total > 1 && Layout::isWide($size, $column),
            'columns' => $this->columns($type, $block['block']), 'orders' => $this->orders($type, $block['block']), 'most' => Editing::most($block['block']),
            'views' => Layout::views($block['block']),
            'options' => $block['block'] === 'nowplaying' ? ['nowplaying.idle_minutes'] : Fields::BLOCK_OPTIONS[$type][$block['block']] ?? [],
            'name' => $text === null
                ? $this->blockName($this->page['type'], $block['block'])
                : $this->form->text('blocks.text'),
            'others' => array_diff_key(array_intersect_key(Languages::ALL, $text['versions'] ?? []), [
                $this->view->text->language => '',
            ]),
        ]);
    }

    /** An image that can be replaced. It can be there twice: narrow and wide screens have it in different places. */
    public function image(string $html, bool $isChosen): string
    {
        return $this->view->render('edit/image', [
            'editor' => $this, 'form' => $this->form, 'html' => $html, 'isChosen' => $isChosen,
        ]);
    }

    /** The whole page. @param list<array<string, mixed>> $rows from Layout::rows(), with the html of each column */
    public function page(array $rows): string
    {
        $type = Layout::type($this->page['type']);
        return $this->view->render('edit/page', [
            'editor' => $this, 'form' => $this->form, 'rows' => $rows, 'type' => $type,
            'own' => $this->page['own'] ?? null, 'available' => $this->available($type),
            'songs' => $this->songs === null ? '' : $this->view->render('edit/songs', $this->songs + ['form' => $this->form]),
            'deleted' => array_map($this->excerpt(...), $this->view->own->texts($this->page['key'], true)),
        ]);
    }

    /** Heading of a page of the owner. @param array<string, mixed> $own */
    public function ownTitle(array $own): string
    {
        return '<section class="card highlight own">' . $this->open('page', 'data-autosave')
            . $this->form->input('title', 'own_page.name', $own['versions'][$this->view->text->language]['title'] ?? '', [
                'maxlength' => 200, 'placeholder' => $own['title'],
            ]) . $this->form->save() . '</section>';
    }

    /** Content of a page of the owner. @param array<string, mixed> $own */
    public function ownContent(array $own): string
    {
        $others = array_diff_key(array_intersect_key(Languages::ALL, $own['versions']), [$this->view->text->language => '']);
        return '<div class="card own">' . $this->open('page', 'data-autosave')
            . $this->form->area('html', 'own_page.content', $own['versions'][$this->view->text->language]['html'] ?? '', [
                'data-editor' => true, 'rows' => 20,
            ])
            . '<p class="hint">' . $this->form->t('own_page.language', ['name' => Languages::ALL[$this->view->text->language]])
            . ($others ? ' ' . $this->form->t('edit.text_others', ['names' => implode(', ', $others)]) : '') . '</p>'
            . $this->form->save() . '</div>';
    }

    /** A button of a block. */
    public function button(string $do, string $block, string $sign, string $name, ?string $text = null): string
    {
        $title = $this->form->t('block_buttons.' . ($text ?? $do), ['name' => $name]);
        return '<button type="submit" class="mini" form="' . self::FORM . "\" name=\"do\" value=\"$do:$block\" title=\"$title\""
            . " aria-label=\"$title\">$sign</button>";
    }

    /**
     * A button of a row.
     *
     * @param string $do with its values: see Sections\Editing
     * @param int $number of the row, for people
     */
    public function rowButton(string $do, string $text, string $sign, int $number, ?bool $isPressed = null, string $attributes = ''): string
    {
        $title = $this->form->t("rows.$text", ['n' => $number]);
        return '<button type="submit" class="mini" form="' . self::FORM . "\" name=\"do\" value=\"$do\" title=\"$title\" aria-label=\"$title\""
            . ($isPressed === null ? '' : ' aria-pressed="' . ($isPressed ? 'true' : 'false') . '"') . "$attributes>$sign</button>";
    }

    /** @return array<string, string> names of the columns, or lists, that a block can hide */
    private function columns(string $type, string $block): array
    {
        $of = isset(Layout::CHARTS[$block]) ? 'headings' : 'table';
        $names = [];
        foreach (Layout::columns($type, $block) as $column) {
            $names[$column] = $this->view->text->t(
                $of === 'table' ? ['genres' => 'fields.genres.label', 'source' => 'loved.source'][$column] ?? "table.$column" : "$of.$column"
            );
        }
        return $names;
    }

    /** @return array<string, string> names of the orders that a list can have */
    private function orders(string $type, string $block): array
    {
        $columns = Layout::sorts($type, $block);
        $names = [];
        if ($columns && $this->view->layout->usual($type, $block)['order'] === null) {
            $names[''] = $this->form->text('edit.usual_order');
        }
        return $names + $this->view->orderNames($columns);
    }

    /** Drawing of the columns of a kind of row. */
    public static function shape(string $size): string
    {
        $widths = ['full' => [18], 'half' => [8, 8], 'left' => [5, 11], 'right' => [11, 5], 'third' => [4.7, 4.6, 4.7]][$size];
        $html = '';
        $x = 1;
        foreach ($widths as $width) {
            $html .= "<rect x=\"$x\" y=\"1\" width=\"$width\" height=\"12\" rx=\"1.5\"/>";
            $x += $width + 2;
        }
        return "<svg width=\"20\" height=\"14\" viewBox=\"0 0 20 14\" fill=\"currentColor\" aria-hidden=\"true\">$html</svg>";
    }

    /** @return array<string, array<string, string>> names of the blocks that are not on the page, by what they are about */
    private function available(string $type): array
    {
        $all = [...Layout::catalogue($type), ...($type === 'radios' ? array_keys($this->view->radioGenres()) : [])];
        $groups = [];
        foreach (Layout::offered($type, array_diff($all, $this->view->layout->names($type))) as $theme => $blocks) {
            foreach ($blocks as $block) {
                $groups[$theme][$block] = $this->blockName($type, $block);
            }
        }
        return $groups;
    }

    private function blockName(string $type, string $block): string
    {
        return Layout::isGenreBlock($type, $block)
            ? $this->view->text->t('blocks.genre_radios', ['name' => $this->view->radioGenres()[$block] ?? $block])
            : $this->view->text->t(Layout::label($type, $block));
    }

    /** @param array<string, mixed> $text @return array{id: int, name: string} title of a text, or how it starts */
    private function excerpt(array $text): array
    {
        $version = $text['versions'][$this->view->text->language] ?? reset($text['versions']);
        $start = $version['title'] ?: TextSource::plain($version['html']);
        return ['id' => $text['id'], 'name' => mb_strimwidth(trim($start), 0, 60, '…')];
    }
}
