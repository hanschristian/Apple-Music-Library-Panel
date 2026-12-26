<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Field;
use MusicLibrary\Panel\FooterEditor;
use MusicLibrary\Panel\HtmlCleaner;
use MusicLibrary\Panel\InvalidValue;
use MusicLibrary\Panel\LayoutEditor;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\App;
use MusicLibrary\Render\Footer;
use MusicLibrary\Render\Layout;
use MusicLibrary\Render\Pages;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\PanelStore;
use MusicLibrary\Sync\Text;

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
            'image' => $this->changeImage($page, $request->files['image'] ?? null),
            'image-remove' => $this->changeImage($page, null, true),
            'page', 'page-options', 'page-delete' => isset($page['own'])
                ? $this->changeOwnPage($page['own'], $action, $request)
                : Outcome::error('form'),
            'footer', 'footer-add', 'footer-column', 'footer-reset' => $this->changeFooter($action, $request),
            default => parent::act($action, $request),
        };
        if ($outcome->isError || $outcome->site !== null || $outcome->page !== null) {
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

    /**
     * Replaces the image of a page, or brings back the original one.
     *
     * @param array<string, mixed> $page
     * @param array<string, mixed>|null $file of $_FILES
     */
    private function changeImage(array $page, ?array $file, bool $isRemoved = false): Outcome
    {
        $done = Outcome::done($isRemoved ? 'image_back' : 'saved');
        $pictures = $this->desk->pictures;
        $item = $page['playlist'] ?? $page['station'] ?? null;
        if ($item !== null) {
            $image = $isRemoved ? null : $pictures->save($file, isset($page['station']) ? Radios::LOGO_SIZE : Playlists::IMAGE_SIZE);
            if ($image === null && !$isRemoved) {
                return Outcome::error('image');
            }
            $store = new PanelStore($this->desk->db);
            isset($page['station'])
                ? $store->updateStation($item['uid'], ['own_image' => $image])
                : $store->updatePlaylist($item['uid'], ['own_image' => $image]);
            if ($item['own_image'] !== null && !$store->usesImage($item['own_image'])) {
                $pictures->delete($item['own_image']);
            }
            return $done;
        }
        // The image of a song is the cover of its album.
        $path = $page['song']['album_path'] ?? $page['album']['path'] ?? $page['artist']['path'] ?? null;
        $image = $isRemoved || $path === null ? null : $pictures->saveCover($file);
        if ($path === null || ($image === null && !$isRemoved)) {
            return Outcome::error($path === null ? 'form' : 'image');
        }
        foreach ($this->desk->own->setImage($this->desk->own->key($path), $image, $this->desk->now) as $old) {
            $pictures->deleteCover($old);
        }
        $files = $this->desk->files();
        if ($isRemoved) {
            $this->desk->agent->askImage($path);
        } else {
            $files->forget($path);
        }
        $files->makeMosaics();
        return $done;
    }

    /** @param array<string, mixed> $own */
    private function changeOwnPage(array $own, string $action, Request $request): Outcome
    {
        $store = $this->desk->own;
        if ($action === 'page-delete') {
            $store->setPage($own['id'], ['deleted_at' => $this->desk->now]);
            return Outcome::done('deleted', ['name' => $own['title']], 'pages/');
        }
        if ($action === 'page-options') {
            $path = Text::slug($request->field('path', 100)) . '/';
            if ($path === '/' || !OwnPages::isFree($path, $this->desk->view, $own['id'])) {
                return Outcome::error('address_taken');
            }
            $store->setPage($own['id'], ['path' => $path, 'published' => (int) ($request->field('published') === '1')]);
            return Outcome::done()->at("$path?edit");
        }
        $store->writePage($own['id'], $this->desk->view->text->language, self::written($request), $this->desk->now);
        return Outcome::done();
    }

    private function changeFooter(string $action, Request $request): Outcome
    {
        $settings = $this->desk->settings;
        if ($action === 'footer-reset') {
            $settings->edit(Footer::SETTING, null);
            return Outcome::done('reset');
        }
        $footer = new Footer($this->desk->view, App::MENU);
        $editor = new FooterEditor($footer->data(), $this->desk->view->text->language);
        if ($action === 'footer-column') {
            $isDone = $editor->addColumn($request->field('title', 100));
        } elseif ($action === 'footer-add') {
            $chosen = $request->field('to');
            $to = isset($footer->targets()[$chosen]) ? $chosen : $this->address($request->field('address', 500));
            if ($to === null) {
                return Outcome::error('address', field: 'address');
            }
            $isDone = $editor->addLink($request->field('list'), $to, $request->field('text', 100));
        } else {
            $editor->write($request->form);
            $editor->apply($request->field('do'));
            $isDone = true;
        }
        if (!$isDone) {
            return Outcome::error('footer_full');
        }
        $settings->edit(Footer::SETTING, $editor->data);
        return Outcome::done();
    }

    /** An address that can be linked. The ones of this website are kept without its domain. */
    private function address(string $text): ?string
    {
        if (filter_var($text, FILTER_VALIDATE_EMAIL)) {
            return "mailto:$text";
        }
        $text = preg_match('~^[\w-]+(\.[\w-]+)+(/|$)~u', $text) ? "https://$text" : $text;
        if (preg_match('~^https?://[^\s/?#"<>]+[^\s"<>]*$~i', $text) || preg_match('~^mailto:[^\s"<>]+@[^\s"<>]+$~i', $text)) {
            return $text;
        }
        $base = $this->desk->view->base;
        $path = str_starts_with($text, $base) ? substr($text, strlen($base)) : null;
        return $path !== null && (new Pages($this->desk->view))->find($path) !== null ? $path : null;
    }

    /** @return array{title?: string, html?: string} the fields that the form has: the script sends only the one that changed */
    private static function written(Request $request): array
    {
        $values = [];
        foreach (['title' => new Field('text', null, 0, 200), 'html' => new Field('html', null, 0, 50000)] as $name => $field) {
            if (isset($request->form[$name])) {
                $values[$name] = $field->read($request->form[$name]);
            }
        }
        if (isset($values['html'])) {
            $values['html'] = HtmlCleaner::paragraphs($values['html']);
        }
        return $values;
    }

    /** @param array<string, mixed> $page */
    private function writeText(array $page, Request $request): Outcome
    {
        $id = (int) $request->field('id');
        if (!in_array($id, array_column($this->desk->own->texts($page['key']), 'id'), true)) {
            return Outcome::error('form');
        }
        $this->desk->own->writeText($id, $this->desk->view->text->language, self::written($request), $this->desk->now);
        return Outcome::done();
    }
}
