<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\MenuEditor;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\App;
use MusicLibrary\Render\Menu;
use MusicLibrary\Render\Request;

/** The links of the header and of the footer. */
final class Menus extends Section
{
    public function show(Request $request): array
    {
        $language = $this->desk->view->text->language;
        $own = "site.translations.$language.footer";
        $settings = $this->desk->view->settings;
        return [
            'template' => 'menus', 'title' => $this->t('nav.menus'),
            'menus' => [$this->menu(Menu::HEADER), $this->menu(Menu::FOOTER)],
            'footerText' => $language === $this->desk->language && !isset($settings[$own])
                ? 'site.footer' : $own,
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        if (!in_array($action, ['links', 'link-add', 'column-add'], true)) {
            return parent::act($action, $request);
        }
        $menu = $this->menu($request->field('menu') === Menu::HEADER ? Menu::HEADER : Menu::FOOTER);
        $targets = array_replace(...array_values($menu->targets()));
        $editor = new MenuEditor($menu->data(), $this->desk->view->text->language);
        if ($action === 'links') {
            $editor->write($request->form, $targets);
            $editor->apply($request->field('do'));
        } elseif ($action === 'column-add') {
            if (!$editor->addColumn($request->field('title', 100))) {
                return Outcome::error('menu_full');
            }
        } else {
            $chosen = $request->field('to');
            $to = $chosen !== MenuEditor::OTHER && isset($targets[$chosen]) ? $chosen : $this->desk->address($request->field('address', 500));
            if ($to === null) {
                return Outcome::error('address', field: 'address');
            }
            if (!$editor->addLink($request->field('list'), $to, $request->field('text', 100))) {
                return Outcome::error('menu_full');
            }
        }
        $this->desk->settings->edit($menu->setting(), $editor->data);
        return Outcome::done();
    }

    private function menu(string $place): Menu
    {
        return new Menu($this->desk->view, App::MENU, $place);
    }
}
