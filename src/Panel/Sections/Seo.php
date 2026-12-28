<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\MenuEditor;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\App;
use MusicLibrary\Render\Menu;
use MusicLibrary\Render\Pages;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Seo as Rules;

/** The map of the website, what the search engines can show, and the redirects. */
final class Seo extends Section
{
    private const MOST = 500;

    /** Addresses that never are of a page, and are answered before the redirects. */
    private const RESERVED = '~^(admin|api|assets|audio|health|listen|own|preferences|search)(/|$)~';

    public function show(Request $request): array
    {
        $view = $this->desk->view;
        $menu = new Menu($view, App::MENU, Menu::HEADER);
        $rules = new Rules($view->settings, $view->base);
        $redirects = [];
        foreach ($view->settings[Rules::REDIRECTS] ?? [] as $from => $to) {
            $redirects[$from] = $menu->links([['to' => $to, 'texts' => []]])[0] ?? null;
        }
        return [
            'template' => 'seo', 'title' => $this->t('nav.seo'), 'map' => $this->map($menu, $rules),
            'kinds' => array_map($view->pageName(...), Rules::KINDS), 'redirects' => $redirects,
            'targets' => $menu->targets(), 'hasSitemap' => $rules->hasSitemap(),
            'robots' => $rules->robots($this->desk->origin . $view->base . 'sitemap.xml'),
            'rootRobots' => $view->base === '/' ? null : $this->desk->origin . '/robots.txt',
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $all = $this->desk->view->settings[Rules::REDIRECTS] ?? [];
        if ($action === 'redirect-remove') {
            unset($all[$request->field('from', 500)]);
        } elseif ($action === 'redirect') {
            $from = $this->path($request->field('from', 500));
            if ($from === null) {
                return Outcome::error('redirect_from', field: 'from');
            }
            if ((new Pages($this->desk->view))->find($from) !== null) {
                return Outcome::error('redirect_page', field: 'from');
            }
            $chosen = $request->field('to');
            $targets = array_replace(...array_values((new Menu($this->desk->view, App::MENU, Menu::HEADER))->targets()));
            $to = $chosen !== MenuEditor::OTHER && isset($targets[$chosen]) ? $chosen : $this->desk->address($request->field('address', 500));
            if ($to === null) {
                return Outcome::error('address', field: 'address');
            }
            if (count($all) >= self::MOST) {
                return Outcome::error('redirects_full');
            }
            $all[$from] = $to;
            ksort($all);
        } else {
            return parent::act($action, $request);
        }
        $this->desk->settings->edit(Rules::REDIRECTS, $all ?: null);
        return Outcome::done($action === 'redirect' ? 'saved' : 'removed');
    }

    /** Path inside the website of an address, which can have the domain. */
    private function path(string $address): ?string
    {
        $path = (string) preg_replace('~^https?://[^/]*|[?#].*$~i', '', trim($address));
        $base = $this->desk->view->base;
        $path = ltrim(rawurldecode(str_starts_with($path, $base) ? substr($path, strlen($base)) : $path), '/');
        return $path === '' || preg_match(self::RESERVED, $path) || preg_match('~[\x00-\x1F\x7F]|//~', $path) || !mb_check_encoding($path)
            ? null
            : $path;
    }

    /**
     * Every page of the website, in groups. The ones of a kind are only counted, in their index.
     *
     * @return array<string, list<array{path: string, name: string, inside: int, isIndexed: bool, areIndexed: bool}>>
     */
    private function map(Menu $menu, Rules $rules): array
    {
        $view = $this->desk->view;
        $inside = [];
        foreach ((new Pages($view))->all() as $path) {
            [$kind, $rest] = explode('/', $path, 2) + ['', ''];
            if (isset(Rules::KINDS[$kind]) && $rest !== '') {
                $index = Rules::KINDS[$kind];
                $inside[$index] = ($inside[$index] ?? 0) + 1;
            }
        }
        $kinds = array_flip(Rules::KINDS);
        $entry = static fn (string $path, string $name, bool $isPublished = true): array => [
            'path' => $path, 'name' => $name, 'inside' => $inside[$path] ?? 0, 'isIndexed' => $isPublished && $rules->isIndexed($path),
            'areIndexed' => $rules->isIndexed(($kinds[$path] ?? '') . '/x'),
        ];
        $named = static fn (array $names): array => array_map($entry, array_keys($names), $names);
        $targets = $menu->targets();
        $sections = $targets['sections'];
        $groups = [$this->t('menus.home') => $named(['' => $sections['']])];
        foreach (['library' => array_filter(App::MENU, is_string(...))] + array_filter(App::MENU, is_array(...)) as $name => $paths) {
            $groups[$view->text->t("nav.$name")] = $named(array_intersect_key($sections, array_flip($paths)));
        }
        foreach ($view->ownPages() as $page) {
            $groups[$this->t('menus.own')][] = $entry($page['path'], $page['title'], $page['published']);
        }
        $groups[$this->t('menus.others')] = $named($targets['others']);
        return $groups;
    }
}
