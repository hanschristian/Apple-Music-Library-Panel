<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Links of the footer: columns with a title, and a last line.
 *
 * Setting site.footer_links: {"columns": [{"name": ..., "titles": {...}, "links": [...]}], "line": [...]}. name is a
 * group of the menu, whose title is in the languages of the interface; titles has the ones that the owner writes, by
 * language. Each link is {"to": ..., "texts": {...}}: a path of the website, own:<ID> of a page of the owner, or a whole
 * address. Without texts, a link has the name of its page. Without the setting, the footer has the sections of the menu.
 */
final class Footer
{
    public const SETTING = 'site.footer_links';

    /** @var array<string, string> names of the sections by path */
    private readonly array $sections;

    /** @param array<string, string|array<string, string>> $menu */
    public function __construct(private readonly View $view, private readonly array $menu)
    {
        $sections = [];
        foreach ($menu as $name => $entry) {
            $sections += is_array($entry) ? array_flip($entry) : [$entry => $name];
        }
        $this->sections = $sections;
    }

    /** @return array{columns: list<array<string, mixed>>, line: list<array<string, mixed>>} as in the setting */
    public function data(): array
    {
        $links = static fn (array $paths): array => array_map(
            static fn (string $path): array => ['to' => $path, 'texts' => []],
            array_values($paths)
        );
        $groups = ['library' => array_filter($this->menu, is_string(...))] + array_filter($this->menu, is_array(...));
        return $this->view->settings[self::SETTING] ?? [
            'columns' => array_map(
                static fn (string $name, array $paths): array => ['name' => $name, 'titles' => [], 'links' => $links($paths)],
                array_keys($groups),
                array_values($groups)
            ),
            'line' => $links(['credits/']),
        ];
    }

    /** @param array<string, mixed> $column */
    public function title(array $column): string
    {
        return $column['titles'][$this->view->text->language] ?? $this->defaultTitle($column);
    }

    /** @param array<string, mixed> $column */
    public function defaultTitle(array $column): string
    {
        return $column['name'] === null
            ? (string) (reset($column['titles']) ?: '')
            : $this->view->text->t("nav.{$column['name']}");
    }

    /**
     * @param array<string, mixed> $link
     * @return string|null HTML, or null when a visitor cannot see its page
     */
    public function link(array $link): ?string
    {
        $text = $link['texts'][$this->view->text->language] ?? $this->defaultText($link);
        $to = $link['to'];
        if (preg_match('~^(https?|mailto):~i', $to)) {
            return '<a href="' . View::e($to) . '" rel="noopener" title="' . View::e($text) . '">' . View::e($text) . '</a>';
        }
        if (str_starts_with($to, 'own:')) {
            $page = $this->view->ownPages()[(int) substr($to, 4)] ?? null;
            return $page === null ? null : $this->view->link($page['path'], $text);
        }
        return $this->view->link($to, $text, $this->aboutSection($to));
    }

    /** Text of a link in which the owner has not written one. @param array<string, mixed> $link */
    public function defaultText(array $link): string
    {
        $to = $link['to'];
        $other = (string) (reset($link['texts']) ?: '');
        return match (true) {
            isset($this->sections[$to]) => $this->view->text->t("nav.{$this->sections[$to]}"),
            $to === 'credits/' => $this->view->text->t('credits.title'),
            $other !== '' => $other,
            str_starts_with($to, 'own:') => $this->view->ownPages()[(int) substr($to, 4)]['title'] ?? $to,
            default => trim((string) preg_replace('~^(https?://(www\.)?|mailto:)~i', '', $to), '/'),
        };
    }

    /** @return array<string, string> names of the sections and pages that can be linked, by the value of "to" */
    public function targets(): array
    {
        $targets = [];
        foreach ([...array_keys($this->sections), 'credits/'] as $path) {
            $targets[$path] = $this->defaultText(['to' => $path, 'texts' => []]);
        }
        foreach ($this->view->ownPages() as $id => $page) {
            $targets["own:$id"] = $page['title'];
        }
        return $targets;
    }

    private function aboutSection(string $path): ?string
    {
        return match (true) {
            isset($this->sections[$path]) => $this->view->text->t("nav_titles.{$this->sections[$path]}"),
            $path === 'credits/' => $this->view->text->t('credits.link_title'),
            default => null,
        };
    }
}
