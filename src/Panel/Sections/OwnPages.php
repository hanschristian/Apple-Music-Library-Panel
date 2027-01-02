<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Pages;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\View;
use MusicLibrary\Sync\Text;

/** Pages that the owner writes. They are changed on the website, with Editing. */
final class OwnPages extends Section
{
    /** First parts of the addresses that the website uses, or can use, for itself. */
    public const RESERVED = [
        'admin', 'album', 'api', 'artist', 'assets', 'audio', 'combine', 'comments', 'health', 'heard', 'install', 'listen', 'nowplaying', 'own', 'page', 'playing',
        'preferences', 'search', 'song',
    ];

    public function show(Request $request): array
    {
        return [
            'template' => 'pages', 'title' => $this->t('nav.own_pages'),
            'pages' => $this->desk->view->ownPages(),
            'deleted' => array_map($this->desk->view->ownPage(...), $this->desk->own->pages(true)),
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $own = $this->desk->own;
        if ($action === 'create') {
            $title = $request->field('title', 200);
            if ($title === '') {
                return Outcome::error('required', field: 'title');
            }
            $path = $this->newPath($title);
            $id = $own->addPage($path, $this->desk->now);
            $own->writePage($id, $this->desk->view->text->language, ['title' => $title], $this->desk->now);
            return Outcome::done('created', ['name' => $title])->at("$path?edit");
        }
        $page = $own->pages(true)[(int) $request->field('id')] ?? null;
        if ($action !== 'restore' || $page === null) {
            return Outcome::error('form');
        }
        $isFree = self::isFree($page['path'], $this->desk->view, $page['id']);
        $own->setPage($page['id'], [
            'deleted_at' => null, 'path' => $isFree ? $page['path'] : $this->newPath(rtrim($page['path'], '/')),
        ]);
        return Outcome::done('restored');
    }

    /** Whether a page can have an address. @param int|null $id of the page, when it is not new */
    public static function isFree(string $path, View $view, ?int $id = null): bool
    {
        $page = (new Pages($view))->find($path);
        return !in_array(rtrim($path, '/'), self::RESERVED, true)
            && ($page === null || ($page['own']['id'] ?? null) === $id && $id !== null)
            && !$view->own->isLibraryFolder($path);
    }

    /** The address of a title, with a number when there is another page there. */
    private function newPath(string $title): string
    {
        $slug = Text::slug($title) ?: 'page-1';
        for ($path = "$slug/", $n = 2; !self::isFree($path, $this->desk->view); $n++) {
            $path = "$slug-$n/";
        }
        return $path;
    }
}
