<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\I18n\Translator;
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Storage\CatalogStore;
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\CommentStore;
use MusicLibrary\Storage\DiscoveryStore;
use MusicLibrary\Storage\InsightStore;
use MusicLibrary\Storage\Order;
use MusicLibrary\Storage\OwnStore;
use MusicLibrary\Storage\RecommendationStore;
use MusicLibrary\Storage\RelatedStore;
use MusicLibrary\Storage\Scope;
use MusicLibrary\Storage\VoteStore;
use MusicLibrary\Storage\YearStore;
use MusicLibrary\Sync\LibraryBuilder;
use MusicLibrary\Sync\Terms;

/**
 * Renders the files in templates/, where $this is this object.
 *
 * Its methods return HTML, already escaped. $this->text returns plain text: it is for texts that go
 * inside other texts, such as a number in a sentence.
 */
final class View
{
    private const SEPARATOR = ' · ';

    /** Lists that every page has in the same way. */
    private const TOPS = ['top_albums', 'top_songs', 'last_albums', 'last_songs'];

    private int $ids = 0;

    /** @var array<string, array<string, mixed>> images behind the page and behind its header: OwnStore::backgrounds() */
    public array $backgrounds = [];

    /** The tools of the owner, while the page is being changed. */
    public ?PageEditor $editor = null;

    /** Whether the pages that are not published yet are shown. */
    public bool $isOwner = false;

    /** Whether the visitors can comment and vote. The settings can still turn off each thing: see takes(). */
    public bool $hasVisitors = false;

    /** How the songs of the Mac are, as in Listening::state(). Null for who cannot listen to them. */
    public ?string $listening = null;

    /** Proof of the session of the owner, for what is played on the page to count. Empty for the others. */
    public string $heardToken = '';

    /** Place of the song of a list that was asked for. */
    public ?int $play = null;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $ownPages = null;

    /** @var array<string, array<string, \Closure>> */
    private array $functions = [];

    /** @param array<string, mixed> $settings */
    public function __construct(
        public readonly string $base,
        public readonly Translator $text,
        public readonly array $settings,
        public readonly Layout $layout,
        public readonly CatalogStore $catalog,
        public readonly InsightStore $insights,
        public readonly RelatedStore $related,
        public readonly Images $images,
        public readonly OwnStore $own,
        public readonly YearStore $years,
        public readonly DiscoveryStore $discoveries,
        public readonly CommentStore $comments,
        public readonly VoteStore $votes,
        public readonly RecommendationStore $recommendations,
    ) {
    }

    /** @param array<string, mixed> $values variables of the template */
    public function render(string $template, array $values = []): string
    {
        extract($values, EXTR_SKIP);
        ob_start();
        try {
            require dirname(__DIR__, 2) . "/templates/$template.php";
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    /** @param array<string, mixed> $values */
    public function partial(string $name, array $values = []): string
    {
        return $this->render("partials/$name", $values);
    }

    /**
     * The blocks of a page in their rows. A column with nothing to show leaves its place to the others.
     *
     * @param array<string, mixed> $page
     */
    public function blocks(string $type, array $page): string
    {
        $isFirst = ($page['pager']['number'] ?? 1) === 1;
        $rows = $this->layout->rows($type, $isFirst, $isFirst ? $this->own->texts($page['key']) : []);
        foreach ($rows as $number => $row) {
            foreach ($row['columns'] as $n => $blocks) {
                $rows[$number]['html'][$n] = $this->stack($type, $page, $row['size'], $n, $blocks);
            }
        }
        $comments = $isFirst && Layout::hasComments($type)
            ? $this->partial('comments', ['page' => $page, 'comments' => $this->comments->of($page['key'])]) : '';
        if ($this->editor !== null) {
            return $this->editor->page($rows) . $comments;
        }
        $html = '';
        foreach ($rows as $row) {
            $columns = array_filter($row['html'], static fn (string $c): bool => trim($c) !== '');
            if (count($columns) < 2) {
                $html .= implode('', $columns);
                continue;
            }
            // On narrow screens, the header goes before the narrow column.
            $isLed = $row['size'] === 'left' && ($row['columns'][1][0]['block'] ?? null) === 'header';
            $class = count($columns) < count($row['columns']) ? 'half' : $row['size'];
            $html .= "<div class=\"row $class" . ($isLed ? ' led' : '') . '"><div>' . implode('</div><div>', $columns) . '</div></div>';
        }
        return $html . $comments;
    }

    /** @param array<string, mixed> $page @param list<array<string, mixed>> $blocks of a column */
    private function stack(string $type, array $page, string $size, int $column, array $blocks): string
    {
        $isWide = Layout::isWide($size, $column);
        $html = $pair = '';
        foreach ($blocks as $block) {
            $content = $this->block($type, $page, $block);
            if ($this->editor !== null) {
                $content = $this->editor->block($block, $content, count($blocks), $size, $column);
            }
            if ($isWide && !empty($block['half'])) {
                $pair .= $content;
                continue;
            }
            $html .= self::pair($pair) . $content;
            $pair = '';
        }
        return $html . self::pair($pair);
    }

    /** Blocks that share the width of a column. */
    private static function pair(string $html): string
    {
        return trim($html) === '' ? '' : "<div class=\"parts\">$html</div>";
    }

    /** HTML of a block, which can be nothing. @param array<string, mixed> $page @param array<string, mixed> $block */
    private function block(string $type, array $page, array $block): string
    {
        $name = $block['block'];
        if (isset($block['text'])) {
            return $this->ownText($block['text']);
        }
        [$file, $shared] = in_array($name, Layout::own($type), true) ? [null, $name] : Layout::SHARED[$name] ?? [null, $name];
        $function = match (true) {
            $file !== null => $this->functions(Layout::blocks($file))[$shared],
            Layout::isGenreBlock($type, $name) => $this->functions($type)['genre'],
            in_array($name, Layout::own($type), true) => $this->functions(Layout::blocks($type))[$name] ?? null,
            default => null,
        } ?? $this->functions('home')[$name];
        ob_start();
        $function($page + ['without' => $block['without'] ?? []], $block);
        return (string) ob_get_clean();
    }

    /** @return array<string, \Closure> functions of a file of templates/blocks/, which print the HTML of a block, by name */
    private function functions(string $file): array
    {
        return $this->functions[$file] ??= (require dirname(__DIR__, 2) . "/templates/blocks/$file.php") + [
            'nowplaying' => static function (): void {
                echo NowPlaying::MARK;
            },
            'albums' => function (array $page): void {
                echo $this->albumList($page);
            },
            'songs' => function (array $page): void {
                echo $this->songList($page);
            },
            'artists' => function (array $page): void {
                echo $this->artistList($page);
            },
        ] + array_map(fn (string $list): \Closure => function (array $page, array $block) use ($list): void {
            echo $this->tops($list, $page, $block);
        }, array_combine(self::TOPS, self::TOPS))
        + array_map(fn (string $period): \Closure => function (array $page, array $block) use ($period): void {
            echo $this->chart($period, $page, $block);
        }, Layout::CHARTS);
    }

    /** A text of the owner, in the language of the page. Nothing when it is not written in it. @param array<string, mixed> $text */
    private function ownText(array $text): string
    {
        $version = $text['versions'][$this->text->language] ?? null;
        return $version === null ? '' : $this->partial('text', ['id' => $text['id']] + $version);
    }

    /** @return array<int, array<string, mixed>> pages of the owner that the visitor can see, by ID, as in ownPage() */
    public function ownPages(): array
    {
        return $this->ownPages ??= array_map($this->ownPage(...), array_filter(
            $this->own->pages(),
            fn (array $page): bool => $page['published'] || $this->isOwner
        ));
    }

    /** Name of a general page, such as the one of the statistics. */
    public function pageName(string $path): string
    {
        $entry = array_search($path, [...array_filter(App::MENU, is_string(...)), ...App::MENU['explore'], ...App::MENU['personal']], true);
        return match (true) {
            $path === '' => $this->custom('title'),
            $entry !== false => $this->text->t("nav.$entry"),
            $path === Pages::COMPILATIONS => $this->text->t('compilations.title'),
            $path === 'grouping/' => $this->text->t('index.grouping'),
            $path === 'credits/' => $this->text->t('credits.title'),
            Statistics::find($path) !== null => $this->text->t('modules.stats.charts.' . Statistics::find($path) . '.title'),
            Discoveries::find($path) !== null => $this->text->t('modules.' . Discoveries::find($path) . '.title'),
            $path === 'history/' => $this->text->t('modules.year_list.title'),
            preg_match('~^history/(\d{4})/$~', $path, $match) === 1 => $this->text->t('pages.history_year', ['year' => $match[1]]),
            default => rtrim($path, '/'),
        };
    }

    /**
     * A page of the owner in the language of the visitor or, when it is not written in it, in the default one or any other.
     *
     * @param array<string, mixed> $page from OwnStore::pages()
     * @return array<string, mixed> with title, html and lang, which is null when it is the language of the visitor
     */
    public function ownPage(array $page): array
    {
        $versions = $page['versions'];
        $language = null;
        foreach ([$this->text->language, $this->settings['site.languages.default'] ?? '', 'en', array_key_first($versions)] as $choice) {
            if (isset($versions[$choice])) {
                $language = $choice;
                break;
            }
        }
        $version = $versions[$language] ?? ['title' => '', 'html' => ''];
        $version['title'] = $version['title'] ?: rtrim($page['path'], '/');
        return $page + $version + ['lang' => $language === $this->text->language ? null : $language];
    }

    /** Whether the visitors can take part with comments, votes or recommend. */
    public function takes(string $what): bool
    {
        return $this->hasVisitors && ($this->settings["$what.on"] ?? true);
    }

    // Texts

    public static function e(string|int|float|null $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** @param array<string, string|int> $values */
    public function t(string $key, array $values = []): string
    {
        return self::e($this->text->t($key, $values));
    }

    public function n(string $key, int $count): string
    {
        return self::e($this->text->n($key, $count));
    }

    public function number(int $number): string
    {
        return self::e($this->text->number($number));
    }

    /** Facts of a header, on one line. The empty ones are left out. */
    public function facts(string ...$facts): string
    {
        return implode(self::SEPARATOR, array_filter($facts, static fn (string $f): bool => $f !== ''));
    }

    /** "page 2 of 5", only when there is more than one. */
    public function pageOf(array $pager): string
    {
        return $pager['total'] > 1
            ? $this->t('pager.page_of', ['n' => $pager['number'], 'total' => $pager['total']])
            : '';
    }

    /** Long titles are cut in lists. The whole one is in the title of the link and on its page. */
    public function cut(string $text): string
    {
        $most = (int) ($this->settings['display.truncate'] ?? 60);
        return $most && mb_strlen($text) > $most ? rtrim(mb_substr($text, 0, $most - 1)) . '…' : $text;
    }

    /** Text with its acronyms explained. */
    public function abbr(string $text): string
    {
        return self::explain($this->text, $text);
    }

    /** Link to the licence of the program. */
    public function license(): string
    {
        return '<a href="' . App::LICENSE . "\" title=\"{$this->t('powered.license_title')}\">"
            . $this->abbr($this->text->t('powered.license')) . '</a>';
    }

    /** The same as abbr(), for the pages that have no view. */
    public static function explain(Translator $translator, string $text): string
    {
        $names = $translator->section('abbr.');
        return (string) preg_replace_callback(
            '/\b(' . implode('|', array_keys($names)) . ')\b/',
            static fn (array $m): string => '<abbr title="' . self::e($names[$m[1]]) . "\">$m[1]</abbr>",
            self::e($text)
        );
    }

    /** Lines and paragraphs of a long text. */
    public function paragraphs(string $text): string
    {
        $text = trim((string) preg_replace('/\r\n?/', "\n", $text));
        $html = '';
        foreach (preg_split('/\n\s*\n/', $text) ?: [] as $paragraph) {
            $html .= '<p>' . str_replace("\n", '<br>', self::e(trim($paragraph))) . '</p>';
        }
        return $html;
    }

    public function time(int $time, bool $relative = false): string
    {
        return '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $time) . '"' . ($relative ? ' data-ago' : '') . '>'
            . self::e($this->text->dateTime($time)) . '</time>';
    }

    // Links

    public function url(string $path = ''): string
    {
        return self::e($this->base . $path);
    }

    /**
     * Attribute of a player that says to the script what the owner hears in it, as it is sent to heard/.
     *
     * @param array<string, string> $what song or station with its ID (uid), or videos with the song of each one
     */
    public function heard(array $what): string
    {
        return $this->heardToken === '' ? ''
            : ' data-heard="' . self::e(http_build_query($what + ['token' => $this->heardToken])) . '"';
    }

    /** A link, or only its text when there is no page to go to. The title is the text, unless another is given. */
    public function link(?string $path, string $text, ?string $title = null, string $attributes = ''): string
    {
        return $path === null
            ? self::e($text)
            : "<a href=\"{$this->url($path)}\" title=\"" . self::e($title ?? $text) . "\"$attributes>" . self::e($text)
                . '</a>';
    }

    /** Address of a page in one language. The other addresses of a page have the language of the visitor. */
    public static function inLanguage(string $path, string $language): string
    {
        return "$path?hl=$language";
    }

    public function external(string $url, string $text, string $title): string
    {
        return preg_match('~^https?://~i', $url)
            ? '<a href="' . self::e($url) . '" rel="noopener" title="' . self::e($title) . '">' . self::e($text) . '</a>'
            : self::e($text);
    }

    /** Name of a website, for the text of its link: Wikipedia, and not its address. */
    public static function siteName(string $url): string
    {
        $parts = explode('.', (string) preg_replace('~^www\.~', '', strtolower((string) parse_url($url, PHP_URL_HOST))));
        // In co.uk and the like, the name is before both.
        $last = count($parts) > 2 && strlen($parts[count($parts) - 2]) <= 3 ? 3 : 2;
        return mb_convert_case(strtr($parts[max(0, count($parts) - $last)], '-', ' '), MB_CASE_TITLE, 'UTF-8');
    }

    /** A link to a section, with the text and title it has in the menu. */
    public function section(string $name, string $path): string
    {
        return $this->link($path, $this->text->t("nav.$name"), $this->text->t("nav_titles.$name"));
    }

    public function pill(string $path, string $text, string $title): string
    {
        return $this->link($path, $this->text->t("more.$text"), $this->text->t($title), ' class="pill"');
    }

    /** @return array{string, string} path and title of the link of a heading */
    public function more(string $path, string $title): array
    {
        return [$path, $this->text->t($title)];
    }

    /** @param array<string, mixed> $song */
    public function song(array $song): string
    {
        return $this->link($song['path'], $this->cut($song['title']), $song['title'])
            . ($song['loved'] ? $this->heart() : '');
    }

    /** @param array<string, mixed> $station */
    public function station(array $station): string
    {
        return $this->link($station['path'], $station['name'], $this->text->t('titles.radio')) . ($station['loved'] ? $this->heart() : '');
    }

    public function heart(): string
    {
        $name = $this->t('fields.loved.label');
        return "<span class=\"love\" role=\"img\" aria-label=\"$name\" title=\"$name\">♥</span>";
    }

    /** @param array<string, mixed> $item song or album */
    public function album(array $item): string
    {
        $title = $item['album'] ?? $item['title'];
        return $this->link($item['album_path'] ?? $item['path'], $this->cut($title), $title);
    }

    /** @param array<string, mixed> $item artist, or song or album of the artist */
    public function artist(array $item): string
    {
        return $this->link($item['artist_path'], $this->cut($item['artist']), $item['artist']);
    }

    /** @param list<array<string, mixed>> $artists */
    public function artists(array $artists): string
    {
        return implode(', ', array_map($this->artist(...), $artists));
    }

    /** @param array<string, mixed> $term kind, name and path */
    public function term(array $term): string
    {
        return $this->link(
            $term['path'],
            $this->text->term($term['kind'], $term['name']),
            $this->text->t("titles.{$term['kind']}")
        );
    }

    /** @param list<array<string, mixed>> $terms */
    public function terms(array $terms, string $separator = ' '): string
    {
        return implode($separator, array_map($this->term(...), $terms));
    }

    /** Name of something that can be combined, not escaped. @param array<string, mixed> $item kind and name: see Combination */
    public function nameOf(array $item): string
    {
        return match ($item['kind']) {
            'decade' => $this->text->decade($item['name']),
            'heard' => $this->text->t('combine.heard_in', ['year' => $item['name']]),
            'loved' => $this->text->t('nav.loved'),
            'artist', 'album', 'playlist', 'year' => $item['name'],
            default => $this->text->term($item['kind'], $item['name']),
        };
    }

    /** @param array<string, array<string, mixed>> $chosen of a Combination */
    public function namesOf(array $chosen): string
    {
        return implode(' + ', array_map($this->nameOf(...), $chosen));
    }

    /** What the genres, countries and decades of a page are combined with, if anything. @param array<string, mixed> $page */
    private static function crossing(array $page): ?Combination
    {
        return $page['combination'] ?? $page['crossing'] ?? null;
    }

    /** @param array<string, mixed> $page @return list<int> IDs of the terms that all the songs of the page have */
    public static function shared(array $page): array
    {
        return self::crossing($page)?->terms() ?? [];
    }

    /**
     * A genre, country, decade, artist or year of listening in a block about the songs of a page. When these can be combined with it, it is a button
     * that does it, and not a link, so that the robots do not ask for every combination. It goes inside crossForm().
     *
     * @param array<string, mixed> $page
     * @param array<string, mixed> $item kind, name and path
     */
    public function cross(array $page, array $item): string
    {
        $crossing = self::crossing($page);
        $slot = $crossing?->free($item['kind']);
        if ($slot === null || $item['path'] === null || in_array($item['path'], array_column($crossing->chosen, 'path'), true)) {
            return match ($item['kind']) {
                'decade' => $this->decade($item['name']),
                'artist' => $this->artist(['artist' => $item['name'], 'artist_path' => $item['path']]),
                'heard' => $this->history($item['name']),
                default => $this->term($item),
            };
        }
        $name = $this->nameOf($item);
        $slug = self::e(Combination::slug($item['kind'], $item['path']));
        [$attributes, $title] = isset($page['combination'])
            ? ["form=\"combine\" name=\"add\" value=\"{$item['kind']}:$slug\"", $this->t('combine.add_title', ['name' => $name])]
            : ["name=\"$slot\" value=\"$slug\"", $this->t('combine.cross_title', ['names' => $this->namesOf([...array_values($crossing->chosen), $item])])];
        $label = match ($item['kind']) {
            'heard' => $item['name'],
            'artist' => $this->cut($name),
            default => $name,
        };
        return "<button type=\"submit\" $attributes title=\"$title\">" . self::e($label) . '</button>';
    }

    /** An artist in those blocks: see cross(). @param array<string, mixed> $page @param array<string, mixed> $item as in artist() */
    public function crossArtist(array $page, array $item): string
    {
        // The page of Various Artists is the one of the compilations.
        return str_starts_with((string) $item['artist_path'], 'artist/')
            ? $this->cross($page, ['kind' => 'artist', 'name' => $item['artist'], 'path' => $item['artist_path']])
            : $this->artist($item);
    }

    /** A year of listening in those blocks: see cross(). @param array<string, mixed> $page */
    public function crossHeard(array $page, int $year): string
    {
        return $this->cross($page, ['kind' => 'heard', 'name' => (string) $year, 'path' => "history/$year/"]);
    }

    /** The form of the buttons of cross(), when the page needs one. @param array<string, mixed> $page */
    public function crossForm(array $page, string $html): string
    {
        return isset($page['crossing'])
            ? "<form action=\"{$this->url('combine/')}\">" . self::hidden($page['crossing']) . "$html</form>"
            : $html;
    }

    /** Fields of a form with what is chosen. */
    private static function hidden(?Combination $combination): string
    {
        $fields = '';
        foreach ($combination?->slugs() ?? [] as $slot => $slug) {
            $fields .= "<input type=\"hidden\" name=\"$slot\" value=\"" . self::e($slug) . '">';
        }
        return $fields;
    }

    public function year(?int $year): string
    {
        $path = isset($this->catalog->years()[$year ?? 0]) ? 'date/' . LibraryBuilder::decade($year) . "/$year/" : null;
        return $year ? $this->link($path, (string) $year, $this->text->t('titles.year')) : '';
    }

    /** Link to what was played in a year. */
    public function history(string|int $year): string
    {
        return $this->link("history/$year/", (string) $year, $this->text->t('titles.history_year', ['year' => $year]));
    }

    /** @param string|null $decade such as 1960s */
    public function decade(?string $decade): string
    {
        return $decade === null
            ? ''
            : $this->link("date/$decade/", $this->text->decade($decade), $this->text->t('titles.decade'));
    }

    /** Names of a credit ("A/ B, C"): each one links to the page of the artist, when there is one. */
    public function people(string $credit): string
    {
        $link = fn (string $name): string => $this->link($this->catalog->artistPath($name), $name);
        return implode('/ ', array_map(function (string $part) use ($link): string {
            $part = trim($part);
            // A name with a comma, such as Earth, Wind & Fire, can be one artist.
            return $this->catalog->artistPath($part) !== null
                ? $link($part)
                : implode(', ', array_map($link, explode(', ', $part)));
        }, explode('/', $credit)));
    }

    // Parts of a card

    /**
     * Heading of a card, which can be the link to all that the card has a part of, and an optional help button.
     *
     * @param array{string, string}|null $more path and title of the link: see more()
     * @param string $help key of the module
     */
    public function head(string $id, string $title, ?array $more = null, string $help = ''): string
    {
        $text = $more === null ? self::e($title) : $this->link($more[0], $title, $more[1]);
        $heading = "<h2 id=\"$id\">$text</h2>";
        return $help === '' ? $heading : "<div class=\"sechead\">$heading{$this->help($help)}</div>";
    }

    public function help(string $module): string
    {
        $id = 'help-' . ++$this->ids;
        $title = $this->t("modules.$module.title");
        $button = $this->t('help.button', ['name' => $this->text->t("modules.$module.title")]);
        return "<button type=\"button\" class=\"help\" popovertarget=\"$id\" aria-label=\"$button\" title=\"$button\">"
            . "?</button><div id=\"$id\" popover class=\"pop\"><p><strong>$title</strong></p><p>"
            . $this->t("modules.$module.help") . '</p></div>';
    }

    /**
     * Button of a form that votes for a song.
     *
     * @param array<string, mixed> $song
     * @param int|null $votes that it has. Null: they are not shown
     */
    public function voteButton(array $song, ?int $votes = null): string
    {
        $title = $this->text->t('votes.vote_title', ['title' => $song['title']]);
        $count = $votes === null ? '' : $this->text->n('units.vote', $votes);
        return '<button type="submit" class="btn minor" name="song" value="' . self::e($song['uid']) . '" title="' . self::e($title) . '" aria-label="'
            . self::e($title . ($count === '' ? '' : " ($count)")) . '"><span aria-hidden="true">▲</span> '
            . ($votes === null ? $this->t('votes.vote') : $this->number($votes)) . '</button>';
    }

    /** One line of a list of facts. Nothing when it has no value. */
    public function fact(string $field, string $html, string $class = ''): string
    {
        return $html === '' ? '' : '<dt title="' . $this->t("fields.$field.help") . '">'
            . $this->abbr($this->text->t("fields.$field.label")) . '</dt><dd'
            . ($class === '' ? '' : " class=\"$class\"") . ">$html</dd>";
    }

    /** @return array<int, string>|null addresses of the icon of the website by size, when it has its own */
    public function icon(): ?array
    {
        $name = $this->settings['site.icon'] ?? null;
        $files = [];
        foreach ([32, 180, 512] as $size) {
            $files[$size] = $this->images->own($name === null ? null : "icon-$name-$size.png");
        }
        return in_array(null, $files, true) ? null : $files;
    }

    /**
     * The image of a page. While the page is being changed, it can be replaced.
     *
     * @param string $html of the image
     * @param bool $isChosen the owner has already replaced it
     */
    public function replaceable(string $html, bool $isChosen): string
    {
        return $this->editor?->image($html, $isChosen) ?? $html;
    }

    /** @param array<string, mixed> $station */
    public function stationLogo(array $station): ?string
    {
        return $this->images->own($station['own_image']) ?? $this->images->avatar($station['path'] ?? '');
    }

    /** @param array<string, mixed> $playlist */
    public function playlistImage(array $playlist): ?string
    {
        return $this->images->own($playlist['own_image']) ?? $this->images->cover($playlist['path']);
    }

    /** Attributes with the real size of an image of the website, which keep its place while it loads. */
    public function dimensions(string $image): string
    {
        $file = $this->images->find($image)['file'] ?? null;
        $size = $file === null ? false : @getimagesize($file);
        return $size ? " width=\"$size[0]\" height=\"$size[1]\"" : '';
    }

    /** Small cover of a list. */
    public function cover(?string $folder): string
    {
        $file = $folder === null ? null : $this->images->cover($folder);
        return $this->thumbnail($file);
    }

    /**
     * Cover of a row, which plays its song or album when there is a player for it.
     *
     * @param array<string, mixed> $item song or album
     * @param int $size as in thumbnail()
     */
    public function playable(array $item, int $size = ImageCopies::SMALL): string
    {
        $folder = array_key_exists('album_path', $item) ? $item['album_path'] : $item['path'];
        $cover = $folder === null ? null : $this->images->cover($folder);
        return $this->player($item, fn (string $title): string => $this->thumbnail($cover, $size, $title)) ?? $this->thumbnail($cover, $size);
    }

    /**
     * A page with https cannot play a stream without it.
     *
     * @param array<string, mixed> $station
     */
    public function isPlayable(array $station): bool
    {
        return str_starts_with($station['stream'], 'https://');
    }

    /**
     * Logo of a station, which plays it as playable() does with a song.
     *
     * @param array<string, mixed> $station
     * @param int $size as in thumbnail()
     */
    public function playableStation(array $station, int $size = ImageCopies::SMALL): string
    {
        $logo = $this->stationLogo($station);
        $title = $this->t('radio.play', ['name' => $station['name']]);
        return $this->isPlayable($station)
            ? "<a class=\"play\" href=\"{$this->url($station['path'])}\" title=\"$title\">{$this->thumbnail($logo, $size, $title)}</a>"
            : $this->thumbnail($logo, $size);
    }

    /**
     * Button before the title of a row without a cover, when it can be played. The styles leave its place in the others.
     *
     * @param array<string, mixed> $item song, album or station
     */
    public function playButton(array $item): string
    {
        if (isset($item['stream'])) {
            $title = $this->t('radio.play', ['name' => $item['name']]);
            return $this->isPlayable($item)
                ? "<a class=\"play button\" href=\"{$this->url($item['path'])}\" title=\"$title\"><span class=\"spoken\">$title </span></a>" : '';
        }
        return $this->player($item) ?? '';
    }

    /**
     * Link to the page with the player of a song or album, which the script plays without going there. Null when there is none.
     *
     * @param array<string, mixed> $item
     * @param (callable(string): string)|null $cover HTML of the cover, with the title of the link. Null: it is a button
     */
    private function player(array $item, ?callable $cover = null): ?string
    {
        $isAlbum = !array_key_exists('album_path', $item);
        if ($item['path'] === null
            || ($this->listening === null && Services::player($this->catalog->youtube($item['id'], $isAlbum)) === null)) {
            return null;
        }
        $title = $this->t('titles.play', ['title' => $item['title'], 'artist' => $item['artist']]);
        return '<a class="play' . ($cover === null ? ' button' : '') . "\" href=\"{$this->url($item['path'])}" . ($this->listening === null ? '' : '?play=1')
            . "\" title=\"$title\">" . ($cover === null ? "<span class=\"spoken\">$title </span>" : $cover($title)) . '</a>';
    }

    /** Address of an image, whose light copy is what the page gets. @param int $size 0: the one that it has */
    public function image(string $file, int $size = 0): string
    {
        return $this->url($this->images->light($file, $size));
    }

    /**
     * @param int $size 0 when it is larger than in a list
     * @param string $title HTML of what its link does, when it is all that the link has
     */
    public function thumbnail(?string $file, int $size = ImageCopies::SMALL, string $title = ''): string
    {
        $pixels = $size ?: 300;
        return $file === null
            ? '<span class="thumbnail nocover">' . ($title === '' ? '' : "<span class=\"spoken\">$title </span>") . '</span>'
            : "<img class=\"thumbnail\" src=\"{$this->image($file, $size)}\" alt=\"$title\" width=\"$pixels\" height=\"$pixels\" loading=\"lazy\""
                . ' decoding="async">';
    }

    /** Value of a row: plays, the date of the last play or a year. */
    public function value(int $value, string $kind): string
    {
        return match ($kind) {
            'plays' => $this->n('units.play', $value),
            'ago' => $this->time($value, true),
            default => (string) $value,
        };
    }

    // Parts that several pages share

    /** Attributes of the first card of a page, which can have an image behind. */
    public function highlight(string $class = 'head'): string
    {
        $photo = $this->background('header', '--photo');
        return "class=\"card highlight $class" . ($photo === '' ? '"' : " photo\" style=\"$photo\"");
    }

    /** Properties with the addresses of an image behind, for wide screens and for phones. Nothing when there is none. */
    public function background(string $place, string $property): string
    {
        $file = $this->backgrounds[$place]['file'] ?? null;
        $large = $this->images->own($file);
        return $large === null ? '' : "$property:url({$this->image($large)});$property-small:url("
            . $this->image($this->images->own(Images::SMALL . $file) ?? $large) . ')';
    }

    /**
     * Top or last albums or songs of the page, or of the whole library.
     *
     * @param array<string, mixed> $page
     * @param array<string, mixed> $block
     */
    public function tops(string $list, array $page, array $block): string
    {
        if (array_key_exists('scope', $page) && $page['scope'] === null) {
            return '';
        }
        $isWhole = !isset($page['scope']);
        if (!empty($block['periods'])) {
            return $this->partial('periods', [
                'periods' => $this->insights->songsByPeriod($block['limit'], $page['scope'] ?? null),
                'title' => $this->titleOf($page, $this->text->t('modules.charts.home_title')), 'isWhole' => $isWhole,
            ]);
        }
        return $this->partial('tops', [
            'list' => $list, 'scope' => self::scope($page), 'limit' => $block['limit'], 'view' => $block['view'] ?? 'list',
            'name' => $isWhole ? '' : $page['scope_name'] ?? $page['name'],
        ]);
    }

    /**
     * Card with the most played songs, albums, artists and genres of a period, of the page or of the library.
     *
     * @param array<string, mixed> $page
     * @param array<string, mixed> $block
     */
    public function chart(string $period, array $page, array $block): string
    {
        if (array_key_exists('scope', $page) && $page['scope'] === null) {
            return '';
        }
        $chart = $this->insights->period($period, $block['limit'], $page['scope'] ?? null);
        return $chart === null ? '' : $this->partial('chart', [
            'page' => $page, 'chart' => $chart, 'period' => $period, 'title' => $this->titleOf($page, $this->text->t("panel.blocks.chart_$period")),
            'isShort' => $block['limit'] <= 5, 'isLinked' => $page['type'] !== 'charts' && !isset($page['scope']), 'without' => $page['without'],
            'view' => $block['view'],
        ]);
    }

    /** The songs that a page is about: by default, all of them. @param array<string, mixed> $page */
    public static function scope(array $page): Scope
    {
        return $page['scope'] ?? Scope::all();
    }

    /** Title of a general block, with the name of what the page is about. @param array<string, mixed> $page */
    public function titleOf(array $page, string $title): string
    {
        return isset($page['scope'])
            ? $this->text->t('blocks.of', ['title' => $title, 'name' => $page['scope_name'] ?? $page['name']])
            : $title;
    }

    /**
     * Card with the table of songs of this page and the links to the others.
     *
     * @param array<string, mixed> $page
     */
    public function songList(array $page): string
    {
        $page = ($page['lists']['songs'] ?? []) + $page;
        if (empty($page['songs'])) {
            return $page['type'] === 'loved' ? "<section class=\"card\"><p class=\"note\">{$this->t('loved.empty')}</p></section>" : '';
        }
        // All the songs of an artist can be only by them.
        $isByOne = $page['type'] === 'artist' && !$page['artist']['is_various']
            && !array_diff(array_column($page['songs'], 'artist'), [$page['artist']['name']]);
        $title = $page['type'] === 'recent' ? 'headings.all_played' : 'headings.all_songs';
        return "<section class=\"card\" aria-labelledby=\"songs-h\"><h2 id=\"songs-h\">{$this->listTitle($page, $title)}</h2>"
            . $this->sortable($page, ($page['pager']['total'] > 1 || count($page['songs']) > 1 ? $this->sortBar($page['sort']) : '') . $this->partial('table', [
                'songs' => $page['songs'], 'sort' => $page['sort'], 'start' => $page['type'] === 'playlist' ? $page['pager']['start'] + 1 : null,
                'without' => [...$page['without'], ...$isByOne ? ['artist'] : []], 'hasSource' => $page['type'] === 'loved',
                'caption' => $page['type'] === 'recent' ? $title : 'headings.songs',
                'hasHeard' => $page['type'] === 'recent' || $page['sort']['order']?->column === 'heard',
            ])) . '</section>';
    }

    /**
     * Card with the albums of this page, as covers or as a table, and the links to the others.
     *
     * @param array<string, mixed> $page
     */
    public function albumList(array $page): string
    {
        $page = ($page['lists']['albums'] ?? []) + $page;
        return empty($page['albums']) ? '' : $this->partial('album-list', [
            'page' => $page, 'title' => $this->listTitle($page, $page['type'] === 'compilations' ? 'headings.all_compilations' : 'headings.all_albums'),
            'isByOne' => in_array($page['type'], ['artist', 'song'], true) && count(array_unique(array_column($page['albums'], 'artist_id'))) === 1,
        ]);
    }

    /**
     * Card with the artists of this page, with their photos or as a table, and the links to the others.
     *
     * @param array<string, mixed> $page
     */
    public function artistList(array $page): string
    {
        $page = ($page['lists']['artists'] ?? []) + $page;
        return empty($page['artists']) ? '' : $this->partial('artist-list', ['page' => $page]);
    }

    /**
     * Photos for the grid of artists. An artist without one has the cover of its most recent album, as on its page.
     *
     * @param list<array<string, mixed>> $artists with id and artist_path
     * @return array<int, string> files, by ID of the artist
     */
    public function artistPhotos(array $artists): array
    {
        $photos = array_filter(array_map(
            fn (string $path): ?string => $this->images->photo($path)['small'] ?? null,
            array_column($artists, 'artist_path', 'id')
        ));
        $others = array_values(array_diff(array_column($artists, 'id'), array_keys($photos)));
        foreach ($others ? $this->catalog->albumPaths($others) : [] as $artist => $albums) {
            foreach ($albums as $album) {
                if ($cover = $this->images->cover($album)) {
                    $photos[$artist] = $cover;
                    break;
                }
            }
        }
        return $photos;
    }

    /** The heading of a list says of what it is only when the page is about another thing. @param array<string, mixed> $page */
    private function listTitle(array $page, string $title): string
    {
        return self::e(isset($page['scope_name']) ? $this->titleOf($page, $this->text->t($title)) : $this->text->t($title));
    }

    /**
     * A list that can be put in another order, with the links to its other pages. The columns are
     * buttons of a form, and not links, so that the robots do not ask for every order of every list.
     * site.js changes only this part of the page.
     *
     * @param array<string, mixed> $page with pager and sort
     */
    public function sortable(array $page, string $list): string
    {
        $fields = self::hidden($page['combination'] ?? null);
        $id = isset($page['pager']['name']) ? "{$page['pager']['name']}-list" : 'list';
        $place = $id === 'list' ? '' : "#$id";
        return "<form class=\"list\" id=\"$id\" action=\"{$this->url($page['pager']['base'] . $place)}\">$fields$list"
            . $this->partial('pager', ['pager' => $page['pager']]) . '</form>';
    }

    /**
     * Heading of a column of a table, which sorts by it when the list can be sorted.
     *
     * @param array{columns: array<string, string>, order: ?Order}|null $sort
     */
    public function column(string $name, string $text, ?array $sort, string $class = ''): string
    {
        $class = $class === '' ? '' : " class=\"$class\"";
        if (!isset($sort['columns'][$name])) {
            return "<th scope=\"col\"$class>{$this->t($text)}</th>";
        }
        $state = $sort['order']?->column === $name
            ? ' aria-sort="' . ($sort['order']->descending ? 'descending' : 'ascending') . '"' : '';
        return "<th scope=\"col\"$class$state>{$this->sortButton($name, $text, $sort)}</th>";
    }

    /** @param array{columns: array<string, string>, order: ?Order, name: string} $sort */
    public function sortButton(string $name, string $text, array $sort, string $attributes = ''): string
    {
        $next = $sort['order']?->pressed($name, $sort['columns']) ?? Order::by($name, $sort['columns']);
        $title = $this->t('sort.title', [
            'column' => $this->text->t($text), 'direction' => $this->text->t("sort.{$next->kind}_{$next->direction()}"),
        ]);
        $sign = $sort['order']?->column !== $name ? ''
            : ' <span aria-hidden="true">' . ($sort['order']->descending ? '↓' : '↑') . '</span>';
        return "<button type=\"submit\" name=\"{$sort['name']}\" value=\"$next\" title=\"$title\"$attributes>{$this->t($text)}$sign</button>";
    }

    /** Name of a column that sorts a list, in the languages. */
    private static function sortName(string $column): string
    {
        return match ($column) {
            'source' => 'loved.source',
            'artists' => 'headings.artists',
            'added', 'name', 'plays', 'heard', 'position', 'listened' => "sort.$column",
            default => "table.$column",
        };
    }

    /**
     * Every order that a list can have, by how it is written in the addresses, with its name.
     *
     * @param array<string, string> $columns as in Order::COLUMNS
     * @return array<string, string>
     */
    public function orderNames(array $columns): array
    {
        $names = [];
        foreach (Order::all($columns) as $order) {
            $names[(string) $order] = $this->text->t('blocks.of', [
                'title' => $this->text->t(self::sortName($order->column)),
                'name' => $this->text->t("sort.{$order->kind}_{$order->direction()}"),
            ]);
        }
        return $names;
    }

    /**
     * The orders of a list, for the form of sortable(): a button for each column, the same on every list.
     * Pressing the one that is on turns the order around.
     *
     * @param array{columns: array<string, string>, order: ?Order, name: string} $sort
     */
    public function sortBar(array $sort): string
    {
        $buttons = '';
        foreach (array_keys($sort['columns']) as $name) {
            $state = $name === $sort['order']?->column ? ' aria-pressed="true"' : '';
            $buttons .= "<li>{$this->sortButton($name, self::sortName($name), $sort, $state)}</li>";
        }
        return "<ul class=\"seg sort\" aria-label=\"{$this->t('sort.label')}\">$buttons</ul>";
    }

    /**
     * Albums as the owner has chosen in their block.
     *
     * @param string $view grid, with their covers, or list
     * @param list<array<string, mixed>> $albums with a value or a note, when they have something to say
     * @param string|null $kind of the value, as in value(). Null: it is not shown
     * @param bool $artist false when all of them are by the artist of the page
     */
    public function albumsAs(string $view, array $albums, ?string $kind = null, bool $ranked = false, bool $artist = true): string
    {
        $note = fn (array $album): string => isset($album['note']) ? self::e($album['note'])
            : ($kind === null ? '' : $this->value($album['value'], $kind));
        return $this->partial($view === 'grid' ? 'gallery' : 'albums', [
            'albums' => $albums, 'note' => $note, 'ranked' => $ranked, 'artist' => $artist,
        ]);
    }

    /**
     * Card with the first items of a list of what is hardly heard.
     *
     * @param array<string, mixed> $page
     * @param array<string, mixed> $block
     */
    public function discovery(string $list, array $page, array $block): string
    {
        $scope = $page['scope'] ?? null;
        $items = Discoveries::items($this->discoveries, $list, scope: $scope);
        if (!$items) {
            return '';
        }
        $id = strtr($list, '_', '-');
        $title = $this->text->t("modules.$list.title");
        $more = $scope !== null || count($items) <= $block['limit'] ? null
            : [Discoveries::path($list), $this->text->t('titles.see_all_n', ['n' => $this->text->number(count($items))])];
        return "<section class=\"card\" aria-labelledby=\"$id\">" . $this->head($id, $this->titleOf($page, $title), $more, $list)
            . "<p class=\"note\">{$this->t("modules.$list.intro")}</p>"
            . $this->discovered($list, array_slice($items, 0, $block['limit']), $block['view'] ?? 'list', $page['without']) . '</section>';
    }

    /** @param list<array<string, mixed>> $items of Discoveries::items() @param list<string> $without columns */
    public function discovered(string $list, array $items, string $view, array $without = []): string
    {
        return match ($list) {
            'half_heard' => $this->albumsAs($view, array_map(fn (array $a): array => $a + ['note' => $this->text->t('discover.heard', [
                'n' => $this->text->number($a['heard']), 'total' => $this->text->number($a['songs']),
            ])], $items)),
            'never_heard' => $this->albumsAs($view, $items),
            'quiet_artists' => $this->partial('quiet-artists', ['artists' => $items, 'without' => $without]),
        };
    }

    /** Places that something has gone up or down since the year before. @param int|null $before null: it was not there */
    public function change(int $place, ?int $before, int $year): string
    {
        $n = $before === null ? 0 : $before - $place;
        $text = $this->t(match (true) {
            $before === null => 'history.absent',
            $n === 0 => 'history.same',
            default => $n > 0 ? 'history.up' : 'history.down',
        }, ['n' => $this->text->number(abs($n)), 'year' => $year]);
        $mark = match (true) {
            $before === null => '↑',
            $n === 0 => '=',
            default => ($n > 0 ? '↑' : '↓') . $this->text->number(abs($n)),
        };
        return "<span class=\"value\" title=\"$text\"><span aria-hidden=\"true\">$mark</span><span class=\"spoken\">$text</span></span>";
    }

    /** Card with the last plays of the page, or of the library. @param array<string, mixed> $page @param array<string, mixed> $block */
    public function recentlyPlayed(array $page, array $block): string
    {
        $songs = $this->insights->recentlyPlayed($block['limit'], $page['scope'] ?? null);
        if (!isset($page['scope'])) {
            $songs = [...$songs, ...$this->catalog->lastStations($block['limit'])];
            usort($songs, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);
            $songs = array_slice($songs, 0, $block['limit']);
        }
        return !$songs ? '' : '<section class="card" aria-labelledby="recent-played">'
            . $this->head(
                'recent-played',
                $this->titleOf($page, $this->text->t('modules.recent_played.title')),
                isset($page['scope']) ? null : $this->more('recent/', 'nav_titles.recent'),
                'recent_played'
            ) . ($block['view'] === 'table'
                ? $this->partial('table', ['songs' => $songs, 'without' => ['year', 'time', 'plays'], 'hasHeard' => true])
                : $this->partial('songs', ['songs' => $songs, 'kind' => 'ago'])) . '</section>';
    }

    /**
     * @param list<array<string, mixed>> $artists with a value
     * @param array<string, mixed> $page that they are crossed with: see cross()
     * @return list<array{0: string, 1: int}> rows of templates/partials/bars.php
     */
    public function artistBars(array $artists, array $page = []): array
    {
        return array_map(fn (array $a): array => [$this->crossArtist($page, $a), $a['value']], $artists);
    }

    /**
     * @param list<array<string, mixed>> $terms with a value
     * @param array<string, mixed> $page that they are crossed with: see cross()
     * @return list<array{0: string, 1: int}> rows of templates/partials/bars.php
     */
    public function termBars(array $terms, array $page = []): array
    {
        return array_map(fn (array $t): array => [$this->cross($page, $t), $t['value']], $terms);
    }

    /**
     * A list of stations in the order of the visitor or of the block. The visitor can only change it on the page of the radios.
     *
     * @param array<string, mixed> $page
     * @param array<string, mixed> $block
     * @param (callable(array<string, mixed>): bool)|null $isHere the stations that it has. Null: all of them
     */
    public function stationList(array $page, array $block, ?callable $isHere = null): string
    {
        $list = $page['type'] === 'radios' ? $page['lists'][$block['block']] ?? null : null;
        $order = $list['sort']['order'] ?? Order::from($block['order'], Order::COLUMNS['stations']);
        $stations = array_values(array_filter($this->catalog->stationsBy($order), $isHere ?? static fn (): bool => true));
        if (!$stations) {
            return '';
        }
        $html = $this->partial('stations', ['stations' => $page['type'] === 'radios' ? $stations : array_slice($stations, 0, $block['limit'] ?? null)]);
        return $list === null ? $html : $this->sortable($list + $page, (count($stations) > 1 ? $this->sortBar($list['sort']) : '') . $html);
    }

    /** How many times a station has been played, and for how long. @param array<string, mixed> $station */
    public function heardOf(array $station): string
    {
        return $this->facts(
            $station['play_count'] ? $this->n('units.play', $station['play_count']) : '',
            $station['listened'] ? self::e($this->text->totalLength($station['listened'])) : ''
        );
    }

    /**
     * @param array<string, mixed> $station
     * @return list<array<string, mixed>>
     */
    public function stationGenres(array $station): array
    {
        return array_map(
            fn (string $name): array => $this->catalog->termNamed('genre', $name),
            Terms::values($station['genre'])
        );
    }

    /** @return array<string, string> names of the genres of the stations, from A to Z, by the name of their block */
    public function radioGenres(): array
    {
        $genres = [];
        foreach ($this->catalog->stations() as $station) {
            foreach (Terms::values($station['genre']) as $genre) {
                $genres[Layout::genreBlock($genre)] ??= $genre;
            }
        }
        asort($genres, SORT_FLAG_CASE | SORT_STRING);
        return $genres;
    }

    // Texts written by the owner

    /** Title, tagline or other text of the settings, not escaped, in the language of the page when it is translated. */
    public function custom(string $field): string
    {
        return $this->fillCustom($this->customText($field), false);
    }

    /** The same with HTML, for the texts that can have it. */
    public function customHtml(string $field): string
    {
        $text = $this->customText($field);
        return $this->fillCustom(str_contains($text, '<') ? $text : '<p>' . self::e($text) . '</p>', true);
    }

    /** The text of the owner as it was written. A language without it has the one of the default language. */
    public function customText(string $field): string
    {
        $default = $this->settings['site.languages.default'] ?? '';
        return (string) ($this->settings["site.translations.{$this->text->language}.$field"]
            ?? $this->settings["site.translations.$default.$field"] ?? $this->settings["site.$field"] ?? '');
    }

    private function fillCustom(string $text, bool $html): string
    {
        if (!str_contains($text, '{')) {
            return $text;
        }
        $totals = $this->catalog->totals();
        $updated = (int) ($this->settings['library.updated_at'] ?? 0);
        $values = [
            'updated' => $this->text->date($updated),
            'year' => date('Y'),
            'songs' => $this->text->number($totals['songs']),
            'albums' => $this->text->number($totals['albums']),
            'artists' => $this->text->number($totals['artists']),
            'genres' => $this->text->number($totals['genres']),
            'scrobbles' => $this->text->number($totals['plays']),
            // Without their own variables, so that a text cannot contain itself.
            'site_title' => strtr($this->customText('title'), ['{' => '', '}' => '']),
            'tagline' => strtr($this->customText('tagline'), ['{' => '', '}' => '']),
        ];
        $marks = [];
        foreach ($values as $name => $value) {
            $marks["{{$name}}"] = $html ? self::e($value) : $value;
        }
        if ($html && $updated) {
            $marks['{updated}'] = '<time datetime="' . gmdate('Y-m-d', $updated) . "\">{$marks['{updated}']}</time>";
        }
        return strtr($text, $marks);
    }
}
