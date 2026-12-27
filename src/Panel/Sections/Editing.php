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
            'background' => $this->changeBackground($page, $request),
            'page', 'page-options', 'page-delete' => isset($page['own'])
                ? $this->changeOwnPage($page['own'], $action, $request)
                : Outcome::error('form'),
            'footer', 'footer-add', 'footer-column', 'footer-reset' => $this->changeFooter($action, $request),
            default => parent::act($action, $request),
        };
        if ($outcome->isError || $outcome->site !== null || $outcome->page !== null) {
            return $outcome;
        }
        [, $block] = explode(':', $request->field('do', 2000)) + ['', ''];
        if ($request->field('view') === '1') {
            return $outcome->at(PageEditor::path($page));
        }
        $place = preg_match('/^[a-z_]+$|^text-\d+$/', $block) ? "#edit-$block" : (ctype_digit($block) ? "#edit-row-$block" : '');
        return $outcome->at(PageEditor::path($page) . "?edit$place");
    }

    /** @return array<string, mixed>|null the page of the website that the form is for */
    private function page(Request $request): ?array
    {
        $page = (new Pages($this->desk->view))->find($request->field('page', 1000));
        return isset($page['type']) ? $page : null;
    }

    /**
     * The button that has been pressed says what to do, to which block or row, and where: see templates/edit/.
     *
     * @param array<string, mixed> $page
     */
    private function changeBlocks(array $page, Request $request): Outcome
    {
        $type = Layout::type($page['type']);
        $before = $this->desk->view->layout->arrangement($type);
        $texts = $this->desk->own->texts($page['key']);
        $editor = new LayoutEditor(Layout::withTexts($before, $texts));
        $known = Layout::catalogue($type);

        $limits = $request->form['limit'] ?? [];
        foreach (is_array($limits) ? array_intersect_key($limits, array_flip($known)) : [] as $block => $limit) {
            try {
                $editor->set($block, 'limit', (new Field('whole', null, 1, self::MOST_ITEMS))->read($limit));
            } catch (InvalidValue $error) {
                return Outcome::invalid($error, "limit[$block]");
            }
        }

        [$do, $what, $to, $column, $index] = explode(':', $request->field('do', 2000)) + ['', '', '', '', ''];
        $new = [];
        if ($do === 'add' && $what === 'text') {
            $id = $this->desk->own->addText($page['key'], $this->desk->now);
            $texts[] = $new['text'] = ['id' => $id, 'place' => 'row', 'after' => '', 'versions' => []];
            $what = "text-$id";
        } elseif ($do === 'restore') {
            $new['text'] = array_column($this->desk->own->texts($page['key'], true), null, 'id')[(int) $what] ?? null;
            if ($new['text'] !== null) {
                $this->desk->own->restoreText($new['text']['id']);
                $texts[] = $new['text'];
                $what = "text-{$new['text']['id']}";
                $do = 'add';
            }
        }
        if (in_array($what, $known, true) || $new || $editor->find($what) !== null) {
            match (true) {
                $do === 'up' => $editor->move($what, -1),
                $do === 'down' => $editor->move($what, 1),
                $do === 'cross' => $editor->cross($what),
                $do === 'half' => $editor->toggleHalf($what),
                $do === 'remove' => $editor->remove($what),
                $do === 'add' => $editor->add($what, $new),
                $do === 'place' && $to === 'new' => $editor->placeAlone($what, (int) $column),
                $do === 'place' => $editor->place($what, (int) $to, (int) $column, (int) $index),
                default => null,
            };
        } elseif (ctype_digit($what)) {
            match ($do) {
                'row' => $editor->addRow((int) $what),
                'row-remove' => $editor->removeRow((int) $what),
                'row-place' => $editor->moveRow((int) $what, (int) $to),
                'row-size' => $editor->resize((int) $what, $to),
                'row-fit' => $editor->arrange((int) $what, array_map(
                    static fn (string $names): array => array_values(array_filter(explode(',', $names))),
                    explode('|', $to)
                )),
                default => null,
            };
        }
        $this->desk->db->transaction(function () use ($type, $before, $texts, $editor): void {
            $this->save($type, $before, $texts, $editor->rows());
        });
        return Outcome::done();
    }

    /**
     * The blocks are the same on every page of a kind, and the texts are only on theirs, so each text remembers
     * the block that it goes with: see Layout::withTexts().
     *
     * @param list<array{size: string, columns: list<list<array<string, mixed>>>}> $before
     * @param list<array<string, mixed>> $texts that the page had, or has now
     * @param list<array{size: string, columns: list<list<array<string, mixed>>>}> $rows with the texts
     */
    private function save(string $type, array $before, array $texts, array $rows): void
    {
        $saved = [];
        $gone = array_column($texts, 'id', 'id');
        $position = 0;
        $last = '';
        foreach ($rows as $row) {
            $columns = array_map(static fn (array $c): array => array_values(array_filter($c, static fn (array $b): bool => !isset($b['text']))), $row['columns']);
            $names = array_column(array_merge(...$columns), 'block');
            foreach ($row['columns'] as $n => $items) {
                $after = null;
                foreach ($items as $item) {
                    if (!isset($item['text'])) {
                        $after = $item['block'];
                        continue;
                    }
                    [$place, $block] = match (true) {
                        !$names => ['row', $last],
                        $after === null => ["column-$n", $names[0]],
                        default => ['after', $after],
                    };
                    $this->desk->own->placeText($item['text']['id'], $place, $block, $position++);
                    unset($gone[$item['text']['id']]);
                }
            }
            if ($names || !array_filter($row['columns'])) {
                $saved[] = ['size' => $row['size'], 'columns' => $columns];
            }
            $last = $names ? $names[count($names) - 1] : $last;
        }
        foreach ($gone as $id) {
            $this->desk->own->deleteText($id, $this->desk->now);
        }
        if ($saved !== $before) {
            $this->desk->settings->edit("blocks.$type", ['rows' => $saved]);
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

    /** The image behind a page or behind its header, and its credits. @param array<string, mixed> $page */
    private function changeBackground(array $page, Request $request): Outcome
    {
        $place = $request->field('place') === 'header' ? 'header' : 'page';
        $pictures = $this->desk->pictures;
        $image = null;
        if ($request->field('do') !== 'remove') {
            $source = $request->field('source', 500);
            $source = $source === '' ? '' : $this->address($source);
            if ($source === null || ($source !== '' && !str_starts_with($source, 'http'))) {
                return Outcome::error('address', field: 'source');
            }
            $file = $request->files['image'] ?? null;
            $isNew = ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $name = $isNew ? $pictures->saveBackground($file) : $this->desk->own->backgrounds($page['key'])[$place]['file'] ?? null;
            if ($name === null) {
                return Outcome::error('image');
            }
            $image = [
                'file' => $name, 'author' => $request->field('author', 200), 'license' => $request->field('license', 200),
                'source' => $source,
            ];
        }
        $pictures->deleteBackground($this->desk->own->setBackground($page['key'], $place, $image, $this->desk->now));
        return Outcome::done();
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
        $footer = new Footer($this->desk->view, App::menu($this->desk->view));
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
