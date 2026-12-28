<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\Panel\Sections\Account;
use MusicLibrary\Panel\Sections\Agent;
use MusicLibrary\Panel\Sections\Analytics;
use MusicLibrary\Panel\Sections\Comments;
use MusicLibrary\Panel\Sections\Dashboard;
use MusicLibrary\Panel\Sections\Discogs;
use MusicLibrary\Panel\Sections\Editing;
use MusicLibrary\Panel\Sections\Help;
use MusicLibrary\Panel\Sections\Listeners;
use MusicLibrary\Panel\Sections\Menus;
use MusicLibrary\Panel\Sections\Names;
use MusicLibrary\Panel\Sections\OwnPages;
use MusicLibrary\Panel\Sections\Playlists;
use MusicLibrary\Panel\Sections\Radios;
use MusicLibrary\Panel\Sections\Recommendations;
use MusicLibrary\Panel\Sections\Seo;
use MusicLibrary\Panel\Sections\Site;
use MusicLibrary\Panel\Sections\Songs;
use MusicLibrary\Panel\Sections\Theme;
use MusicLibrary\Panel\Sections\Votes;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Render\View;
use MusicLibrary\Storage\CommentStore;
use MusicLibrary\Storage\DiscogsStore;
use MusicLibrary\Storage\RecommendationStore;

/**
 * The control panel, at admin/. Every form is sent to the page that has it, with the name of the action
 * and the token of the session. The answer is a redirect with a message or, when panel.js saves one
 * field, a small JSON.
 */
final class Panel
{
    /** Sections by address, in the groups of the menu. */
    public const MENU = [
        'library' => ['dashboard' => '', 'songs' => 'songs/', 'playlists' => 'playlists/', 'radios' => 'radios/', 'names' => 'names/',
            'discogs' => 'discogs/'],
        'website' => ['own_pages' => 'pages/', 'menus' => 'menus/', 'site' => 'site/', 'theme' => 'theme/', 'seo' => 'seo/', 'analytics' => 'analytics/'],
        'mac' => ['agent' => 'agent/', 'listeners' => 'listeners/', 'help' => 'help/'],
        'visitors' => ['comments' => 'comments/', 'votes' => 'votes/', 'recommendations' => 'recommendations/'],
    ];

    private const HEADERS = [
        'Content-Type' => 'text/html; charset=utf-8',
        'Cache-Control' => 'no-store',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
        'X-Robots-Tag' => 'noindex, nofollow',
        // The previews of the colours are style attributes.
        'Content-Security-Policy' => "default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
            . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
    ];

    private readonly View $view;
    private readonly Access $access;

    /**
     * @param array{base: string, origin: string, secret: string, theme: string, languages: array<string, string>, devel: bool,
     *     stylesheet: string, script: string} $frame what the frame of every page needs
     */
    public function __construct(private readonly Desk $desk, private readonly array $frame)
    {
        $this->view = $desk->view;
        $this->view->isOwner = true;
        $this->access = $desk->access;
    }

    /** @param string $path after admin/ */
    public function handle(Request $request, string $path): Response
    {
        if (!in_array($request->method, ['GET', 'HEAD', 'POST'], true)) {
            return new Response('', 405, ['Allow' => 'GET, HEAD, POST']);
        }
        $isPost = $request->method === 'POST';
        if ($isPost && !$this->isFromHere($request)) {
            return $this->problem($request, Outcome::error('form'), 403);
        }
        if (!$this->access->isInside()) {
            return $this->door($request, $path);
        }
        if ($path === 'logout' && $isPost && $this->access->isToken($request->field('token'))) {
            $this->access->leave();
            return $this->redirect('');
        }
        $section = $this->section($path);
        if ($section === null) {
            return $this->page($request, $path, ['template' => 'missing', 'title' => $this->desk->t('missing')], 404);
        }
        if (!$isPost) {
            if ($request->text('file') !== '' && $file = $section->file($request)) {
                return new Response($file['content'], 200, [
                    'Content-Type' => $file['type'], 'Content-Disposition' => "attachment; filename=\"{$file['name']}\"",
                ] + self::HEADERS);
            }
            $page = $section->show($request);
            return $this->page($request, $path, $page, $page['template'] === 'missing' ? 404 : 200);
        }
        // Without files and fields, what was sent was over the limit of the server.
        $isTooBig = !$request->form && (int) $request->header('content-length') > 0;
        if ($isTooBig || !$this->access->isToken($request->field('token'))) {
            return $this->problem($request, Outcome::error($isTooBig ? 'too_big' : 'expired'), 403, $path);
        }
        $outcome = $section->act($request->field('action'), $request);
        if (!$outcome->isError) {
            $this->desk->cache->clear();
        }
        if ($this->wantsJson($request)) {
            return $this->json($outcome);
        }
        if ($outcome->show !== null) {
            return $this->page($request, $path, $outcome->show, 200, $outcome);
        }
        if ($outcome->isError) {
            return $this->page($request, $path, $section->show($request), 422, $outcome);
        }
        $this->access->setMessage(['text' => $this->message($outcome), 'error' => false]);
        return $outcome->site === null
            ? $this->redirect($outcome->page ?? $this->address($path, $request))
            : $this->redirect($outcome->site, '');
    }

    // Entry

    /** Everything that is shown before entering: first account, password and second step. */
    private function door(Request $request, string $path): Response
    {
        $action = $request->method === 'POST' ? $request->field('action') : '';
        $to = preg_match('~^[a-z]*/?(\?[\w=&%:.-]*)?$~', $request->field('to')) ? $request->field('to') : '';
        $outcome = null;
        if ($action !== '' && $this->access->isBlocked()) {
            $outcome = Outcome::error('blocked');
        } elseif ($this->access->needsSetup()) {
            $outcome = $action === 'setup' ? $this->setUp($request) : null;
        } elseif ($action === 'leave') {
            $this->access->leave();
            return $this->redirect('');
        } elseif ($action === 'login') {
            $password = is_string($request->form['password'] ?? null) ? $request->form['password'] : '';
            $outcome = $this->access->enter($request->field('email'), $password) ? null : Outcome::error('login');
        } elseif ($action === 'code' && $this->access->needsCode()) {
            $outcome = $this->access->enterCode($request->field('code')) ? null : Outcome::error('code', field: 'code');
        } elseif ($action === 'passkey') {
            $answer = is_string($request->form['answer'] ?? null) ? json_decode($request->form['answer'], true) : null;
            $answer = is_array($answer) ? array_map(strval(...), array_filter($answer, is_scalar(...))) : [];
            $outcome = $this->access->enterWithPasskey($answer) ? null : Outcome::error('passkey');
        }
        if ($this->access->isInside()) {
            return $this->redirect($to);
        }
        if ($this->access->needsSetup() && $path !== '') {
            return $this->redirect('');
        }
        $template = match (true) {
            $this->access->needsSetup() => 'setup',
            $this->access->needsCode() => 'code',
            default => 'login',
        };
        return $this->page($request, $path, [
            'template' => $template, 'title' => $this->desk->t("$template.title"), 'isDoor' => true,
            'to' => $action === '' ? $this->address($path, $request) : $to, 'email' => $request->field('email'),
            'options' => $template === 'login' ? $this->access->passkeyOptions() : null,
            'needsKey' => !$this->frame['devel'],
        ], $outcome === null ? 200 : 422, $outcome);
    }

    /**
     * The first person who arrives becomes the owner, so on a server they have to know the secret of config.ini.
     */
    private function setUp(Request $request): ?Outcome
    {
        $key = is_string($request->form['key'] ?? null) ? trim($request->form['key']) : '';
        $email = $request->field('email', 200);
        $password = is_string($request->form['new'] ?? null) ? $request->form['new'] : '';
        if (!$this->frame['devel'] && !hash_equals($this->frame['secret'], $key)) {
            return Outcome::error('setup_key', field: 'key');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Outcome::error('email', field: 'email');
        }
        if ($error = Account::passwordError($password)) {
            return $error;
        }
        $this->access->setUp($email, $password);
        return null;
    }

    /** Browsers say which website sends a form. */
    private function isFromHere(Request $request): bool
    {
        $origin = $request->header('origin');
        $from = $request->header('sec-fetch-site');
        return $origin !== '' ? $origin === $this->frame['origin'] : in_array($from, ['', 'same-origin'], true);
    }

    // Sections

    private function section(string $path): ?Section
    {
        return match ($path) {
            '' => new Dashboard($this->desk),
            'songs/' => new Songs($this->desk),
            'playlists/' => new Playlists($this->desk),
            'radios/' => new Radios($this->desk),
            'names/' => new Names($this->desk),
            'discogs/' => new Discogs($this->desk),
            'menus/' => new Menus($this->desk),
            'seo/' => new Seo($this->desk),
            'site/' => new Site($this->desk),
            'edit/' => new Editing($this->desk),
            'pages/' => new OwnPages($this->desk),
            'theme/' => new Theme($this->desk),
            'agent/' => new Agent($this->desk, $this->frame['origin'] . $this->frame['base'], $this->frame['secret']),
            'listeners/' => new Listeners($this->desk, $this->frame['origin'] . $this->frame['base'], $this->frame['secret']),
            'help/' => new Help($this->desk),
            'comments/' => new Comments($this->desk),
            'votes/' => new Votes($this->desk),
            'recommendations/' => new Recommendations($this->desk),
            'analytics/' => new Analytics($this->desk),
            'account/' => new Account($this->desk),
            default => null,
        };
    }

    // Answers

    /** @param array<string, mixed> $page */
    private function page(
        Request $request,
        string $path,
        array $page,
        int $status = 200,
        ?Outcome $outcome = null
    ): Response {
        $isDoor = $page['isDoor'] ?? false;
        $form = new Form($this->view, $isDoor ? '' : $this->access->token(), $outcome);
        $message = $outcome !== null
            ? ['text' => $this->message($outcome), 'error' => $outcome->isError]
            : ($isDoor ? null : $this->access->takeMessage());
        $html = $this->view->render('panel/layout', [
            'page' => $page, 'form' => $form, 'content' => $this->view->render("panel/{$page['template']}", $page + ['form' => $form]),
            'token' => $isDoor ? '' : $this->access->token(), 'message' => $message, 'path' => $path,
            'frame' => $this->frame, 'isDoor' => $isDoor,
            'here' => 'admin/' . $this->address($path, $request),
            'waiting' => $isDoor ? [] : [
                'discogs' => (new DiscogsStore($this->desk->db))->counts()['review'],
                'comments' => (new CommentStore($this->desk->db))->counts()['waiting'],
                'recommendations' => (new RecommendationStore($this->desk->db))->counts()['waiting'],
            ],
        ]);
        return new Response(ltrim($html), $status, self::HEADERS, $this->access->cookies());
    }

    /** What cannot be done at all: a form of another website or of an old session. */
    private function problem(Request $request, Outcome $outcome, int $status, string $path = ''): Response
    {
        if ($this->wantsJson($request)) {
            return $this->json($outcome, $status);
        }
        $title = $this->desk->t('errors.title');
        return $this->page($request, $path, [
            'template' => 'problem', 'title' => $title, 'isDoor' => !$this->access->isInside(),
            'back' => $this->address($path, $request),
        ], $status, $outcome);
    }

    private function json(Outcome $outcome, int $status = 200): Response
    {
        return new Response(
            (string) json_encode([
                'ok' => !$outcome->isError, 'message' => $this->message($outcome), 'field' => $outcome->field,
            ], JSON_UNESCAPED_UNICODE),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'] + self::HEADERS,
            $this->access->cookies()
        );
    }

    private function redirect(string $to, string $folder = 'admin/'): Response
    {
        $answer = Response::redirect($this->frame['base'] . $folder . $to, 303);
        return new Response('', 303, $answer->headers + self::HEADERS, $this->access->cookies());
    }

    private function wantsJson(Request $request): bool
    {
        return str_starts_with($request->header('accept'), 'application/json');
    }

    private function message(Outcome $outcome): string
    {
        $values = array_map(
            fn (mixed $v): string => is_string($v) ? $v : $this->view->text->number($v),
            $outcome->values
        );
        return $this->desk->t($outcome->key, $values);
    }

    /** Address of the page inside the panel, with what it needs of the query. */
    private function address(string $path, Request $request): string
    {
        $query = array_filter(array_intersect_key($request->query, array_flip([
            'page', 'id', 'tab', 'list', 'period', 'artist', 'of', 'q', 'missing', 'edit', 'songs',
        ])), static fn (mixed $value): bool => is_string($value)
            || (is_array($value) && array_filter($value, is_string(...)) === $value));
        return $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
    }
}
