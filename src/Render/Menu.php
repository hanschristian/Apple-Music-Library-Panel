<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Links of the header or of the footer: a line of links, and columns with a title. The columns of the header are
 * its drop-down menus, after its line. The line of the footer is the last one.
 *
 * Setting site.<place>_links: {"columns": [{"name": ..., "titles": {...}, "links": [...]}], "line": [...]}. name is a
 * group of the sections, whose title is in the languages of the interface; titles has the ones that the owner writes, by
 * language. Each link is {"to": ..., "texts": {...}}: a path of the website, own:<ID> of a page of the owner, or a whole
 * address. Without texts, a link has the name of its page. Without the setting, a menu has the sections of the website.
 */
final class Menu
{
    public const HEADER = 'header';
    public const FOOTER = 'footer';

    /** Pages that are not a section, and can be linked. */
    private const OTHERS = [Pages::PLAYS, Pages::COMPILATIONS, 'grouping/', 'credits/', 'search/'];

    /** @var array<string, string> names of the sections by path */
    private readonly array $sections;

    /** @param array<string, string|array<string, string>> $all sections of the website, from App::MENU */
    public function __construct(private readonly View $view, private readonly array $all, public readonly string $place)
    {
        $sections = [];
        foreach ($all as $name => $entry) {
            $sections += is_array($entry) ? array_flip($entry) : [$entry => $name];
        }
        $this->sections = $sections;
    }

    /** Name of its setting. */
    public function setting(): string
    {
        return "site.{$this->place}_links";
    }

    /** @return array{columns: list<array<string, mixed>>, line: list<array<string, mixed>>} as in the setting */
    public function data(): array
    {
        $links = static fn (array $paths): array => array_map(
            static fn (string $path): array => ['to' => $path, 'texts' => []],
            array_values($paths)
        );
        $library = array_filter($this->all, is_string(...));
        $isHeader = $this->place === self::HEADER;
        $groups = ($isHeader ? [] : ['library' => $library]) + array_filter($this->all, is_array(...));
        $saved = $this->view->settings[$this->setting()] ?? null;
        return $saved !== null ? self::withoutMoved($saved) : [
            'columns' => array_map(
                static fn (string $name, array $paths): array => ['name' => $name, 'titles' => [], 'links' => $links($paths)],
                array_keys($groups),
                array_values($groups)
            ),
            'line' => $links($isHeader ? $library : []),
        ];
    }

    /**
     * A link to a section that is now in another one goes there, unless the menu already has that link beside it.
     *
     * @param array{columns: list<array<string, mixed>>, line: list<array<string, mixed>>} $data
     * @return array{columns: list<array<string, mixed>>, line: list<array<string, mixed>>}
     */
    private static function withoutMoved(array $data): array
    {
        $clean = static function (array $links): array {
            $all = array_column($links, 'to');
            $kept = [];
            foreach ($links as $link) {
                $to = App::MOVED[$link['to']] ?? null;
                if ($to === null) {
                    $kept[] = $link;
                } elseif (!in_array($to, $all, true)) {
                    $kept[] = ['to' => $to, 'texts' => []];
                }
            }
            return $kept;
        };
        foreach ($data['columns'] as &$column) {
            $column['links'] = $clean($column['links']);
        }
        return ['line' => $clean($data['line'])] + $data;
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

    /** What a column has, for its title attribute. @param array<string, mixed> $column */
    public function about(array $column): string
    {
        return isset($this->all[$column['name'] ?? '']) ? $this->view->text->t("nav_titles.{$column['name']}") : $this->title($column);
    }

    /**
     * The links that a visitor can see.
     *
     * @param list<array<string, mixed>> $links
     * @return list<array{path: ?string, address: string, text: string, title: string}> path: null outside the website
     */
    public function links(array $links): array
    {
        $shown = [];
        foreach ($links as $link) {
            $text = $link['texts'][$this->view->text->language] ?? $this->defaultText($link);
            $to = $link['to'];
            $isOut = self::isAddress($to);
            $path = str_starts_with($to, 'own:') ? $this->view->ownPages()[(int) substr($to, 4)]['path'] ?? null : $to;
            if ($path !== null) {
                $shown[] = [
                    'path' => $isOut ? null : $path, 'address' => $isOut ? $to : $this->view->base . $path,
                    'text' => $text, 'title' => $isOut ? $text : $this->aboutPage($to) ?? $text,
                ];
            }
        }
        return $shown;
    }

    /** @param array{path: ?string, address: string, text: string, title: string} $link from links() */
    public static function html(array $link, string $attributes = ''): string
    {
        return '<a href="' . View::e($link['address']) . '"' . ($link['path'] === null ? ' rel="noopener"' : '')
            . ' title="' . View::e($link['title']) . "\"$attributes>" . View::e($link['text']) . '</a>';
    }

    /** Text of a link in which the owner has not written one. @param array<string, mixed> $link */
    public function defaultText(array $link): string
    {
        $to = $link['to'];
        $other = (string) (reset($link['texts']) ?: '');
        return match (true) {
            isset($this->sections[$to]) => $this->view->text->t("nav.{$this->sections[$to]}"),
            $other !== '' => $other,
            str_starts_with($to, 'own:') => $this->view->ownPages()[(int) substr($to, 4)]['title'] ?? $to,
            self::isAddress($to) => trim((string) preg_replace('~^(https?://(www\.)?|mailto:)~i', '', $to), '/'),
            $to === 'search/' => $this->view->text->t('search.title'),
            default => $this->view->pageName($to),
        };
    }

    /** @return array<string, array<string, string>> names of the pages that can be linked, by the value of "to", in groups */
    public function targets(): array
    {
        $name = fn (string $path): string => $this->defaultText(['to' => $path, 'texts' => []]);
        $names = static fn (array $paths): array => array_combine($paths, array_map($name, $paths));
        $own = [];
        foreach ($this->view->ownPages() as $id => $page) {
            $own["own:$id"] = $page['title'];
        }
        return array_filter([
            'sections' => $names(['', ...array_keys($this->sections)]),
            'own' => $own,
            'others' => $names([
                ...self::OTHERS, ...array_map(Statistics::path(...), Statistics::CHARTS),
                ...array_map(Discoveries::path(...), array_keys(Discoveries::LISTS)),
            ]),
        ]);
    }

    private static function isAddress(string $to): bool
    {
        return preg_match('~^(https?|mailto):~i', $to) === 1;
    }

    private function aboutPage(string $path): ?string
    {
        return match (true) {
            isset($this->sections[$path]) => $this->view->text->t("nav_titles.{$this->sections[$path]}"),
            $path === 'credits/' => $this->view->text->t('credits.link_title'),
            $path === '' => $this->view->text->t('titles.home'),
            default => null,
        };
    }
}
