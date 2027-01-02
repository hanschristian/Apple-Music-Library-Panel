<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use DateTimeImmutable;
use DateTimeZone;
use MusicLibrary\Config;
use MusicLibrary\I18n\Languages;
use MusicLibrary\I18n\Translator;
use MusicLibrary\Panel\Access;
use MusicLibrary\Panel\Desk;
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Panel\Sections\Songs;
use MusicLibrary\Panel\Panel;
use MusicLibrary\Panel\Passkey;
use MusicLibrary\Panel\Picture;
use MusicLibrary\Storage\AccountStore;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Storage\CatalogStore;
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\CommentStore;
use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\DiscoveryStore;
use MusicLibrary\Storage\InsightStore;
use MusicLibrary\Storage\OwnStore;
use MusicLibrary\Storage\PlayerStore;
use MusicLibrary\Storage\Playing;
use MusicLibrary\Storage\RelatedStore;
use MusicLibrary\Storage\SearchIndex;
use MusicLibrary\Storage\RecommendationStore;
use MusicLibrary\Storage\SearchStore;
use MusicLibrary\Storage\SettingsStore;
use MusicLibrary\Storage\UrlStore;
use MusicLibrary\Storage\VoteStore;
use MusicLibrary\Storage\YearStore;
use MusicLibrary\Sync\Api;
use MusicLibrary\Sync\ImageFiles;
use MusicLibrary\Sync\Token;

/**
 * The website: an answer for each request.
 *
 * Every page has one address in all the languages, and ?hl=<language> after it asks for one of them. The
 * language and the theme are in cookies, which the footer sets. Without them, the language is that of the
 * browser, or the default one, which is what search engines see.
 */
final class App
{
    public const VERSION = '0.62.0';

    /** Website of the project. */
    public const WEBSITE = 'https://hanschristian.net/music/';

    public const LICENSE = 'https://github.com/hanschristian/Apple-Music-Library-Panel/blob/main/LICENSE';

    /** First line of the styles and scripts that are sent, which are copies of the program without its LICENSE. */
    private const NOTICE = '/*! Music Library | Copyright (c) 2026 Hans Christian | MIT License | ' . self::WEBSITE . " */\n";

    private const THEMES = ['system', 'light', 'dark'];

    /** Sections by name. A group has its own page first. The menus have them while the owner does not change them: see Menu. */
    public const MENU = [
        'artists' => 'artists/', 'albums' => 'albums/', 'songs' => 'songs/', 'genres' => 'genres/',
        'radios' => 'radio/',
        'explore' => [
            'explore_overview' => 'explore/', 'combine' => 'combine/', 'dates' => 'date/',
            'languages' => 'language/', 'countries' => 'country/', 'discover' => 'discover/',
        ],
        'personal' => [
            'personal_overview' => 'personal/', 'charts' => 'charts/', 'stats' => 'stats/',
            'recent' => 'recent/', 'loved' => 'loved/', 'playlists' => 'playlist/', 'votes' => 'votes/',
            'recommend' => 'recommend/',
        ],
    ];

    /** Orders of the list of albums that had an address of their own. */
    private const ALBUM_ORDERS = [
        'albums/added/oldest/' => 'added-asc', 'albums/year/' => 'year-desc', 'albums/year/oldest/' => 'year-asc',
        'albums/name/' => 'name-asc', 'albums/name/z-a/' => 'name-desc', 'albums/artist/' => 'artist-asc',
        'albums/artist/z-a/' => 'artist-desc', 'albums/plays/' => 'plays-desc', 'albums/plays/least/' => 'plays-asc',
    ];

    /** Addresses that sections had before. */
    public const MOVED = [
        'decades/' => 'date/', 'languages/' => 'language/', 'playlist/radio-stations/' => 'radio/', 'history/' => 'stats/',
        'recent/plays/' => 'recent/',
    ];

    /** Results of each kind in the suggestions of the search. */
    private const SUGGESTIONS = 5;

    /** Seconds that the clock of a browser can be ahead. */
    private const AHEAD = 300;

    /** Script of the tools of the owner on the pages. */
    private const EDITOR = ['forms.js', 'edit.js'];

    /** An address with a version never changes, and the version changes with the file. */
    private const FOREVER = 'public, max-age=31536000, immutable';

    private readonly string $base;
    private readonly bool $devel;
    private readonly PageCache $cache;
    private ?Db $db = null;

    /** @var array<string, mixed> */
    private array $settings = [];

    public function __construct(private readonly Config $config)
    {
        $this->base = $config->get('site', 'base_path', '/music/');
        $this->devel = $config->get('site', 'environment', 'production') === 'devel';
        // In development, every page shows the last change of the templates.
        $this->cache = new PageCache($this->devel ? '' : $config->get('storage', 'cache'));
    }

    public function base(): string
    {
        return $this->base;
    }

    /** Whether it is one of the bots that the owner does not want. */
    private function isBlocked(string $agent): bool
    {
        foreach ($this->settings['site.blocked_bots'] ?? [] as $name) {
            if (stripos($agent, $name) !== false) {
                return true;
            }
        }
        return false;
    }

    public function handle(Request $request): Response
    {
        if ($redirect = $this->mainHost($request)) {
            return $redirect;
        }
        if (!str_starts_with($request->path, $this->base)) {
            return $request->path . '/' === $this->base || $this->devel
                ? Response::redirect($this->base, $this->devel ? 302 : 301)
                : new Response('', 404);
        }
        $path = substr($request->path, strlen($this->base));
        if ($path === 'health') {
            return $this->health();
        }
        if ($path === 'preferences') {
            return $this->savePreferences($request);
        }
        if ($path === 'admin' || str_starts_with($path, 'admin/')) {
            return $this->panel($request, substr($path, strlen('admin/')));
        }
        if (str_starts_with($path, 'api/')) {
            return $this->api($request, substr($path, strlen('api/')));
        }
        $this->open();
        return $this->rememberLanguage($request, $this->website($request, $path));
    }

    /** @param string $path of a page or a file of the website, without the base */
    private function website(Request $request, string $path): Response
    {
        if ($this->isBlocked($request->header('user-agent'))) {
            return new Response('', 403);
        }
        if ($path === 'listen/') {
            return $this->listen($request);
        }
        if ($path === 'comments/') {
            return $this->comment($request);
        }
        if ($path === 'votes/' && $request->method === 'POST') {
            return $this->vote($request);
        }
        if ($path === 'recommend/' && ($request->method === 'POST' || array_intersect_key($request->query, ['write' => 1, 'sent' => 1]))) {
            return $this->recommend($request);
        }
        if ($path === 'heard/' && $request->method === 'POST') {
            return $this->heard($request);
        }
        if ($path === 'playing/' && $request->method === 'POST') {
            return $this->playing($request);
        }
        if (str_starts_with($path, 'audio/')) {
            $who = $this->who($request);
            return $who === null ? Listening::problem('access', 403) : $this->listening()->song($request, $who, substr($path, 6));
        }
        if (!in_array($request->method, ['GET', 'HEAD'], true)) {
            return new Response('', 405, ['Allow' => 'GET, HEAD']);
        }
        $image = $this->images()->find($path);
        if ($image !== null) {
            return $this->file($request, $image['file'], $image['type'], str_starts_with($path, Images::OWN) ? self::FOREVER : 'public, max-age=2592000');
        }
        return match ($path) {
            'favicon.svg' => $this->file($request, Assets::path($path), 'image/svg+xml', 'public, max-age=2592000'),
            'map.svg' => $this->answer(
                $request,
                (string) gzencode(Assets::read([$path]), 9),
                type: 'image/svg+xml',
                cache: $this->devel ? 'no-cache' : self::FOREVER
            ),
            'style.css' => $this->text($request, $this->stylesheet(), 'text/css'),
            'site.js' => $this->answer(
                $request,
                $this->light($this->script($request->text('lang')), 'text/javascript'),
                type: 'text/javascript',
                // Asked for once a day, so that the access log has the language of each visitor (docs/analytics.md).
                cache: $this->devel ? 'no-cache' : 'public, max-age=' . (strtotime('tomorrow') - time())
            ),
            'sitemap.xml' => $this->seo()->hasSitemap() ? $this->sitemap($request) : new Response('', 404),
            'nowplaying' => $this->answer($request, $this->nowPlaying($this->listeningView($request))),
            'search.php' => Response::redirect("{$this->base}search/?q=" . rawurlencode($request->text('q'))),
            'search/' => $this->search($request),
            default => $this->page($request, $path),
        };
    }

    /** For the program that looks every now and then whether the website works (docs/publishing.md). */
    private function health(): Response
    {
        $checks = (new Health($this->config))->checks(time());
        $isWell = !in_array(false, $checks, true);
        return new Response(
            json_encode(['status' => $isWell ? 'ok' : 'error', 'version' => self::VERSION, 'checks' => $checks], JSON_THROW_ON_ERROR),
            $isWell ? 200 : 503,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']
        );
    }

    /** What to show when the website cannot answer, such as when it has no database yet. */
    public function failure(Request $request): Response
    {
        $language = Languages::preferred($request->header('accept-language'), array_keys(Languages::ALL));
        $text = new Translator($language ?? $this->config->get('site', 'default_language', 'en'));
        ob_start();
        require dirname(__DIR__, 2) . '/templates/error.php';
        return new Response((string) ob_get_clean(), 503, [
            'Content-Type' => 'text/html; charset=utf-8', 'Retry-After' => '600', 'Cache-Control' => 'no-store',
        ]);
    }

    private function open(): void
    {
        if ($this->db === null) {
            $this->db = new Db($this->config->get('storage', 'database'));
            // The new tables of an update are made on the first visit.
            $this->db->migrate(dirname(__DIR__, 2) . '/sql/sqlite');
        }
        $this->settings = (new SettingsStore($this->db))->all();
        date_default_timezone_set($this->settings['site.timezone'] ?? 'UTC');
    }

    /** @param string $path after api/ */
    private function api(Request $request, string $path): Response
    {
        $db = $this->db = new Db($this->config->get('storage', 'database'));
        $db->migrate(dirname(__DIR__, 2) . '/sql/sqlite');
        $this->settings = (new SettingsStore($db))->all();
        $store = new AgentStore($db);
        return (new Api(
            $db,
            new Token($store, $this->config->get('security', 'session_secret')),
            new ImageFiles($this->config->get('storage', 'images'), $store, new OwnStore($this->db)),
            rtrim($this->config->get('storage', 'cache'), '/'),
            $this->listening(),
            time()
        ))->handle($request, $path);
    }

    /** @param string $path after admin/ */
    private function panel(Request $request, string $path): Response
    {
        if ($request->path === "{$this->base}admin" || ($path !== '' && !preg_match('~(/|\.\w+|^logout)$~', $path))) {
            return Response::redirect("$request->path/");
        }
        $this->open();
        $language = $this->language($request);
        $script = $this->script($language, ['forms.js', 'panel.js'], 'panel.js.');
        $stylesheet = $this->stylesheet(Assets::PANEL, true);
        if ($path === 'edit.css') {
            return $this->text($request, Assets::read(Assets::EDITOR), 'text/css');
        }
        if ($path === 'edit.js') {
            return $this->text($request, $this->script($request->text('lang'), self::EDITOR, 'panel.js.'), 'text/javascript');
        }
        if ($path === 'panel.css') {
            return $this->text($request, $stylesheet, 'text/css');
        }
        if ($path === 'panel.js') {
            return $this->text($request, $this->script($request->text('lang'), ['forms.js', 'panel.js'], 'panel.js.'), 'text/javascript');
        }
        $view = $this->view($language);
        $secret = $this->config->get('security', 'session_secret');
        if (strlen($secret) < 32) {
            return new Response($view->render('panel/no-secret', ['theme' => $this->theme($request)]), 503, [
                'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store',
            ]);
        }
        return (new Panel($this->desk($view, $this->access($request)), [
            'base' => $this->base, 'origin' => $this->origin(), 'secret' => $secret, 'devel' => $this->devel,
            'theme' => $this->theme($request),
            'languages' => array_intersect_key(Languages::ALL, array_flip($this->languages())),
            'stylesheet' => 'admin/panel.css?' . self::version($stylesheet),
            'script' => "admin/panel.js?lang=$language&" . self::version($script),
        ]))->handle($request, $path);
    }

    private function desk(View $view, Access $access): Desk
    {
        return new Desk(
            $this->db,
            $view,
            new PageCache($this->config->get('storage', 'cache')),
            new Picture($this->config->get('storage', 'images')),
            $this->config->get('storage', 'images'),
            $access,
            $this->config->get('storage', 'analytics'),
            $this->config->get('storage', 'access_log'),
            $this->languages()[0],
            time(),
            rtrim($this->config->get('site', 'base_url'), '/')
        );
    }

    private function access(Request $request): Access
    {
        $secret = $this->config->get('security', 'session_secret');
        return new Access(new AccountStore($this->db), $secret, new Passkey($this->origin()), $request, time());
    }

    /** Scheme, host and port of the website. */
    private function origin(): string
    {
        $address = parse_url($this->config->get('site', 'base_url'));
        return "{$address['scheme']}://{$address['host']}" . (isset($address['port']) ? ":{$address['port']}" : '');
    }

    /** The session of the owner, or null for any other visitor. */
    private function owner(Request $request): ?Access
    {
        if (!Access::isClaimed($request) || strlen($this->config->get('security', 'session_secret')) < 32) {
            return null;
        }
        $access = $this->access($request);
        return $access->isInside() ? $access : null;
    }

    // The songs of the Mac

    private function listening(): Listening
    {
        return new Listening(
            $this->db,
            $this->settings,
            $this->config->get('security', 'session_secret'),
            rtrim($this->config->get('storage', 'cache'), '/'),
            time()
        );
    }

    /** Who can listen to the songs of the Mac: the owner, the ID of a listener, or null for any other visitor. */
    private function who(Request $request): ?string
    {
        if (!$this->listening()->isOn()) {
            return null;
        }
        if ($this->owner($request)) {
            return Listening::OWNER;
        }
        $listener = $this->listening()->listener($request->cookies[Listening::COOKIE] ?? null);
        return $listener === null ? null : (string) $listener['id'];
    }

    /** Puts the player of the Mac in the pages of someone who can listen. */
    private function allowListening(View $view, Request $request, string $who): void
    {
        $view->listening = $this->listening()->state($who);
        $view->play = isset($request->query['play']) ? max(1, (int) $request->text('play')) : null;
    }

    /** For the parts that are never in the page cache. */
    private function listeningView(Request $request): View
    {
        $view = $this->view($this->language($request));
        $who = $this->who($request);
        if ($who !== null) {
            $this->allowListening($view, $request, $who);
        }
        return $view;
    }

    /**
     * The player of the owner says what it plays, and is told whether it has to pause. Only the script does it: without
     * it, nobody knows what plays.
     */
    private function playing(Request $request): Response
    {
        $access = $this->owner($request);
        if ($access === null || !$access->isToken($request->field('token'))) {
            return new Response('', 403, ['Cache-Control' => 'no-store']);
        }
        $id = $request->field('id');
        $kind = $request->field('station') === '' ? 'song' : 'station';
        $uid = $request->field($kind);
        $state = $request->field('state');
        $catalog = new CatalogStore($this->db);
        $isKnown = $state === 'stop' || ($kind === 'song' ? $catalog->songWithId($uid) : $catalog->stationOnMac($uid, '')) !== null;
        if (!preg_match('/^[a-z0-9]{8,20}$/', $id) || !in_array($state, ['start', 'go', 'stop'], true) || !$isKnown) {
            return new Response('', 422, ['Cache-Control' => 'no-store']);
        }
        $playing = $this->whatPlays(time());
        $hasToPause = false;
        if ($state === 'stop') {
            $playing->stopWeb($id);
        } else {
            $hasToPause = $playing->setWeb($id, $kind, $uid, $state === 'start');
        }
        return new Response(
            json_encode(['pause' => $hasToPause], JSON_THROW_ON_ERROR),
            200,
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'],
            $access->cookies()
        );
    }

    /**
     * What the owner has played on the website: a song, or a station and its seconds so far. The script says it while it
     * plays and, without it, the button of the player.
     */
    private function heard(Request $request): Response
    {
        $access = $this->owner($request);
        if ($access === null || !$access->isToken($request->field('token'))) {
            return new Response('', 403, ['Cache-Control' => 'no-store']);
        }
        $now = time();
        $isButton = $request->field('at') === '';
        $seconds = $isButton ? 60 * (int) $request->field('minutes') : (int) $request->field('seconds');
        $at = $isButton ? $now - $seconds : (int) $request->field('at');
        // The clock of the browser can be a little ahead.
        $isPossible = $at > $now - 2 * 86400 && $at <= $now + self::AHEAD && $seconds >= 0 && $seconds <= $now - $at + self::AHEAD;
        $store = new PlayerStore($this->db);
        $isCounted = $isPossible && match (true) {
            $request->field('song') !== '' => $store->song($request->field('song'), $at),
            $seconds > 0 => $store->station($request->field('station'), $at, $seconds),
            default => false,
        };
        if ($isCounted) {
            $this->cache->clearLater();
        }
        if ($isButton) {
            $text = $this->view($this->language($request))->text->t($isCounted ? 'heard.done' : 'heard.failed');
            $access->setMessage(['text' => $text, 'error' => !$isCounted]);
            $page = $request->field('page', 1000);
            $answer = Response::redirect($this->isOwnPage($page) ? $page : $this->base, 303);
            return new Response('', 303, $answer->headers + ['Cache-Control' => 'no-store'], $access->cookies());
        }
        return new Response('', $isCounted ? 204 : 422, ['Cache-Control' => 'no-store'], $access->cookies());
    }

    /** Where a listener enters with their link, and leaves. */
    private function listen(Request $request): Response
    {
        $listening = $this->listening();
        if ($request->method === 'POST') {
            $code = $request->field('code');
            $isLeaving = $code === '';
            $answer = Response::redirect($this->base . ($isLeaving || $listening->listener($code) ? '' : 'listen/?wrong'), 303);
            $cookies = $isLeaving || $listening->listener($code) ? [Listening::COOKIE => $code] : [];
            return new Response('', 303, $answer->headers + ['Cache-Control' => 'no-store'], $cookies);
        }
        $view = $this->view($this->language($request));
        $title = $view->text->t('listen.title');
        $page = [
            'template' => 'listen', 'path' => 'listen/', 'name' => $title, 'title' => $title, 'description' => '', 'index' => false,
            'pager' => null, 'code' => $request->text('code'), 'isWrong' => isset($request->query['wrong']),
            'listener' => $listening->listener($request->cookies[Listening::COOKIE] ?? null),
        ];
        return new Response($this->render($view, $page, $this->theme($request)), 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'same-origin',
        ]);
    }

    // What the visitors do

    /** The form of a comment, for the page of ?on= and for the comment of ?to=, and what is sent with it. */
    private function comment(Request $request): Response
    {
        $access = $this->owner($request);
        $view = $this->view($this->language($request));
        $view->isOwner = $access !== null;
        $isSent = $request->method === 'POST';
        $path = $isSent ? $request->field('on', 1000) : $request->text('on', 1000);
        $on = (new Pages($view))->find($path);
        if (!isset($on['type']) || !Layout::hasComments($on['type']) || !$view->takes('comments')) {
            return $this->answer($request, $this->render($view, $this->notFound($view, 'comments/'), $this->theme($request)), status: 404);
        }
        // Only the comments of that page that answer no other one can be answered.
        $answered = array_column($view->comments->of($on['key']), null, 'id')[(int) ($isSent ? $request->field('to') : $request->text('to'))] ?? null;
        $to = (int) ($answered['id'] ?? 0);
        $secret = $this->config->get('security', 'session_secret');
        $comments = new Comments($view->comments, $secret, Visitors::code($request, $secret, time()), time());
        $result = null;
        if ($isSent) {
            $result = Visitors::isFromHere($request, $this->origin())
                ? $comments->send($request->form, $on['key'], $to, $access !== null, $this->settings['comments.blocked'] ?? [])
                : 'again';
            if (is_int($result)) {
                $this->cache->clear();
            }
            $next = match (true) {
                is_int($result) => $path . "#comment-$result",
                $result === 'sent' => 'comments/?sent&on=' . rawurlencode($path),
                default => null,
            };
            if ($next !== null) {
                return new Response('', 303, Response::redirect($this->base . $next, 303)->headers + ['Cache-Control' => 'no-store']);
            }
        }
        $title = $view->text->t($to ? 'comments.reply_title' : 'comments.write_title');
        $page = [
            'template' => 'comment', 'path' => 'comments/', 'name' => $title, 'title' => $title, 'description' => '', 'index' => false,
            'pager' => null, 'on' => $path, 'on_name' => $on['name'] ?: $view->custom('title'), 'to' => $to, 'answered' => $answered,
            'mark' => $comments->mark($on['key'], $to), 'problem' => $result, 'isSent' => isset($request->query['sent']),
            'written' => $isSent ? Comments::clean($request->form) : [
                'name' => $access === null ? '' : (string) ($this->settings['comments.name'] ?? ''), 'email' => '', 'url' => '', 'text' => '',
            ],
            'return' => 'comments/?' . http_build_query(['on' => $path] + ($to ? ['to' => $to] : []), '', '&', PHP_QUERY_RFC3986),
        ];
        return new Response($this->render($view, $page, $this->theme($request)), $result === null ? 200 : 422, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store',
        ]);
    }

    private function vote(Request $request): Response
    {
        $secret = $this->config->get('security', 'session_secret');
        $isRight = $this->view($this->language($request))->takes('votes') && Visitors::isFromHere($request, $this->origin());
        $result = $isRight
            ? Visitors::vote($this->db, $request->field('song'), Visitors::code($request, $secret, time()), time())
            : 'none';
        $query = array_filter(['vote' => $result, 'q' => $request->field('q', 100)]);
        $address = "{$this->base}votes/?" . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return new Response('', 303, Response::redirect($address, 303)->headers + ['Cache-Control' => 'no-store']);
    }

    /** The form of a recommendation, and what is sent with it. */
    private function recommend(Request $request): Response
    {
        $view = $this->view($this->language($request));
        if (!$view->takes('recommend')) {
            return $this->answer($request, $this->render($view, $this->notFound($view, 'recommend/'), $this->theme($request)), status: 404);
        }
        $secret = $this->config->get('security', 'session_secret');
        $form = new Recommendations($view->recommendations, $secret, Visitors::code($request, $secret, time()), time());
        $problem = null;
        if ($request->method === 'POST') {
            $problem = Visitors::isFromHere($request, $this->origin()) ? $form->send($request->form, $this->settings['comments.blocked'] ?? []) : 'again';
            if ($problem === 'sent') {
                return $this->after('recommend/?sent');
            }
        }
        $title = $view->text->t('recommend.write');
        return $this->fresh($request, $view, [
            'template' => 'recommend', 'path' => 'recommend/', 'name' => $title, 'title' => $title, 'description' => '', 'index' => false,
            'pager' => null, 'mark' => $form->mark(), 'problem' => $problem, 'isSent' => isset($request->query['sent']),
            'written' => Recommendations::clean($request->form), 'return' => 'recommend/?write',
        ], $problem === null ? 200 : 422);
    }

    /** Where the browser goes after a form. */
    private function after(string $path): Response
    {
        return new Response('', 303, Response::redirect($this->base . $path, 303)->headers + ['Cache-Control' => 'no-store']);
    }

    /** A page only for who asks for it. @param array<string, mixed> $page */
    private function fresh(Request $request, View $view, array $page, int $status): Response
    {
        return new Response(
            str_replace(NowPlaying::MARK, $this->nowPlaying($view), $this->render($view, $page, $this->theme($request))),
            $status,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']
        );
    }

    // Pages

    /**
     * The redirect to the address of a combination that says only what was found, if it is another one.
     *
     * @param array<string, mixed>|null $page
     */
    private function cleanCombination(Request $request, ?array $page): ?Response
    {
        return isset($page['combination']) && !$page['combination']->isClean()
            ? Response::redirect(rtrim("$request->path?" . $page['combination']->query(), '?'), 302)
            : null;
    }

    /**
     * A page with the tools of the owner. It is never in the cache, neither that of the website nor
     * that of the browser, so nobody else receives them.
     */
    private function ownerPage(Request $request, string $path, Access $access): Response
    {
        $view = $this->view($this->language($request));
        $view->isOwner = true;
        $view->heardToken = $access->token();
        if ($this->listening()->isOn()) {
            $this->allowListening($view, $request, Listening::OWNER);
        }
        $page = (new Pages($view, $request->query))->find($path);
        if ($better = $this->cleanCombination($request, $page)) {
            return $better;
        }
        $status = 200;
        if ($page === null) {
            $page = $this->oldPage($view, $path);
            if ($page instanceof Response) {
                return $page;
            }
            $status = $page === null ? 404 : 200;
            $page ??= $this->notFound($view, $path);
        }
        $isEditing = isset($request->query['edit'], $page['type']);
        if ($isEditing && ($page['pager']['number'] ?? 1) > 1) {
            return Response::redirect("$this->base{$page['pager']['base']}?edit", 302);
        }
        $songs = $isEditing && in_array($page['type'], PageEditor::WITH_TAGS, true)
            ? (new Songs($this->desk($view, $access)))->ofPage($page['path']) : null;
        $editor = new PageEditor($view, $page, $access->token(), $access->takeMessage(), $songs);
        $view->editor = $isEditing ? $editor : null;
        $html = $this->render($view, $page, $this->theme($request), $editor);
        return new Response(
            str_replace(NowPlaying::MARK, $this->nowPlaying($view), $html),
            $status,
            [
                'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store',
                'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin',
            ],
            $access->cookies()
        );
    }

    private function page(Request $request, string $path): Response
    {
        if ($access = $this->owner($request)) {
            return $this->ownerPage($request, $path, $access);
        }
        $language = $this->language($request);
        $theme = $this->theme($request);
        // A list in another order and a combination have too many addresses to keep them, and the votes change often.
        $listener = isset($request->cookies[Listening::COOKIE]) ? $this->who($request) : null;
        $isKept = $listener === null && $path !== 'votes/' && !preg_grep('~-sort$~', array_keys($request->query)) && !array_intersect_key($request->query, array_flip(['sort', 'add', 'map', ...Pages::LISTS, ...array_keys(Combination::SLOTS)]));
        $view = $this->view($language);
        if ($listener !== null) {
            $this->allowListening($view, $request, $listener);
        }
        // The home page has blocks that change every day, and the others can have them too.
        $day = $path === '' || $view->layout->changesDaily() ? date('Y-m-d') : '';
        $votes = $path === '' ? $view->votes->mark() : '';
        $key = implode('|', [self::VERSION, $language, $theme, $path, $day, $votes]);
        $stored = $isKept ? $this->cache->get($key) : null;
        if ($stored !== null) {
            return $this->answer($request, $stored, static fn (): View => $view);
        }
        $page = (new Pages($view, $isKept ? [] : $request->query))->find($path);
        if ($better = $this->cleanCombination($request, $page)) {
            return $better;
        }
        if ($page === null) {
            $page = $this->oldPage($view, $path);
            if ($page instanceof Response) {
                return $page;
            }
        }
        $html = $this->render($view, $page ?? $this->notFound($view, $path), $theme);
        if ($page === null) {
            return $this->answer($request, $html, status: 404);
        }
        if ($listener !== null) {
            return $this->answer($request, $html, static fn (): View => $view, cache: 'private, no-store');
        }
        // A page that is completed on every visit is not worth compressing. Those of the links of the languages are
        // not kept: the search engines ask for all of them.
        if ($isKept && !isset($request->query['hl'])) {
            $this->cache->put($key, str_contains($html, NowPlaying::MARK) ? $html : (string) gzencode($html, 9));
        }
        return $this->answer($request, $html, static fn (): View => $view);
    }

    /**
     * An address that is not of a page now: another one took its place, or its thing left the library.
     *
     * @return Response|array<string, mixed>|null
     */
    private function oldPage(View $view, string $path): Response|array|null
    {
        $chosen = $this->seo()->redirect($path);
        $link = $chosen === null ? null : (new Menu($view, self::MENU, Menu::HEADER))->links([['to' => $chosen, 'texts' => []]])[0] ?? null;
        if ($link !== null && $link['path'] !== $path) {
            return Response::redirect($link['address']);
        }
        preg_match('~^(.+/)(page/\d+/)?$~U', $path, $match);
        if (isset(self::ALBUM_ORDERS[$match[1] ?? ''])) {
            return Response::redirect(
                "{$this->base}albums/" . ($match[2] ?? '') . '?sort=' . self::ALBUM_ORDERS[$match[1]]
            );
        }
        $moved = self::MOVED[$match[1] ?? ''] ?? self::MOVED["$path/"] ?? (string) preg_replace('~(^|/)index\.(html|php)$~', '$1', $path);
        if ($moved !== $path) {
            return Response::redirect($this->base . $moved);
        }
        $own = $view->own->movedPage($path);
        if ($own !== null) {
            return Response::redirect($this->base . $own);
        }
        $old = (new UrlStore($this->db))->find($path);
        if ($old !== null && $old['path'] !== $path) {
            return Response::redirect($this->base . $old['path']);
        }
        if ($old !== null && $old['state'] === 'archived') {
            $kind = strtok($old['key'], ':');
            return [
                'template' => 'archived', 'path' => $path, 'old' => $old, 'index' => false,
                'kind' => $kind === 'radio' ? 'radio_station' : $kind,
                'title' => $view->text->t('pages.archived.title', ['title' => $old['title']]), 'pager' => null,
                'name' => $old['title'], 'description' => $view->text->t('pages.archived.description'),
            ];
        }
        // Another page of a list that has moved.
        $list = isset($match[2]) ? (new UrlStore($this->db))->find($match[1]) : null;
        if ($list !== null && $list['state'] === 'current' && $list['path'] !== $match[1]) {
            return Response::redirect($this->base . $list['path']);
        }
        // A page of a list that is shorter now.
        $list = preg_match('~^(.+/)page/(\d+)/$~', $path, $match) ? (new Pages($view))->find($match[1]) : null;
        if (isset($list['pager'])) {
            $last = $list['pager']['total'];
            return Response::redirect(
                $this->base . $match[1] . ($last === 1 || $match[2] < 2 ? '' : "page/$last/")
            );
        }
        // Without the last slash.
        $page = str_ends_with($path, '/') ? null : (new Pages($view))->find("$path/");
        return $page === null && (str_ends_with($path, '/') || !(new UrlStore($this->db))->find("$path/"))
            ? null
            : Response::redirect("$this->base$path/");
    }

    /** @return array<string, mixed> */
    private function notFound(View $view, string $path): array
    {
        $title = $view->text->t('pages.not_found.title');
        return [
            'template' => 'not-found', 'path' => $path, 'name' => $title, 'title' => $title, 'description' => '',
            'index' => false, 'pager' => null, 'return' => self::encode($path),
        ];
    }

    private function search(Request $request): Response
    {
        $query = $request->text('q');
        $view = $this->listeningView($request);
        if ($request->text('format') === 'json') {
            $found = (new SearchStore($this->db))->find($query, $view->catalog, self::SUGGESTIONS);
            return $this->answer(
                $request,
                (string) json_encode($this->suggestions($view, $found), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                type: 'application/json'
            );
        }
        $index = new SearchIndex($this->db);
        // The first search after an update of the program writes the index.
        if ($index->isEmpty()) {
            $index->fill();
        }
        $page = (new SearchPage($view, $index, new SearchStore($this->db)))
            ->find($query, $request->text('in'), max(1, (int) $request->text('page', 6)));
        return $this->answer($request, $this->render($view, $page, $this->theme($request)));
    }

    /**
     * @param array<string, array{total: int, items: list<array<string, mixed>>}> $found
     * @return array<string, mixed> results for the suggestions of site.js
     */
    private function suggestions(View $view, array $found): array
    {
        $text = $view->text;
        $groups = [];
        foreach ($found as $kind => $results) {
            $items = array_map(fn (array $item): array => match ($kind) {
                'song' => [$item['title'], "{$item['artist']} · {$item['album']}", $item['path']],
                'album' => [$item['title'], $item['artist'], $item['path']],
                'artist' => [$item['artist'], $text->n('units.album', $item['albums']), $item['artist_path']],
                'playlist' => [$item['name'], $text->n('units.song', $item['songs']), $item['path']],
                default => [$text->term($kind, $item['name']), $text->n('units.song', $item['songs']), $item['path']],
            }, $results['items']);
            foreach ($items as $i => $item) {
                $items[$i][2] = $this->base . $item[2];
            }
            $groups[] = ['name' => $text->t("search.kinds.$kind"), 'items' => $items];
        }
        return [
            'groups' => $groups, 'summary' => $text->n('units.result', array_sum(array_column($found, 'total'))),
        ];
    }

    /**
     * @param array<string, mixed> $page
     * @param PageEditor|null $editor when the visitor is the owner
     */
    private function render(View $view, array $page, string $theme, ?PageEditor $editor = null): string
    {
        $language = $view->text->language;
        $seo = $this->seo();
        $isIndexed = $page['index'] && $seo->isIndexed($page['path']);
        $page['metas'] = $seo->metas($page['path'], $isIndexed);
        $address = $isIndexed || isset($page['canonical']) ? $this->address($page['canonical'] ?? $page['path']) : null;
        $languages = $this->languages();
        $page['canonical'] = $address;
        $page['languages'] = [];
        if ($address !== null && $this->hasLanguageLinks()) {
            $page['canonical'] = $language === $languages[0] ? $address : View::inLanguage($address, $language);
            foreach ($isIndexed ? $languages : [] as $other) {
                $page['languages'][$other] = $other === $languages[0] ? $address : View::inLanguage($address, $other);
            }
        }
        $view->backgrounds = isset($page['key']) ? $view->own->backgrounds($page['key']) : [];
        return Minify::html($view->render('layout', [
            'page' => $page,
            'content' => $view->render("pages/{$page['template']}", ['page' => $page]),
            'editor' => $editor,
            'site' => [
                'header' => new Menu($view, self::MENU, Menu::HEADER),
                'footer' => new Menu($view, self::MENU, Menu::FOOTER),
                'theme' => $theme,
                'languages' => array_intersect_key(Languages::ALL, array_flip($languages)),
                'has_language_links' => $this->hasLanguageLinks(),
                'stylesheet' => "{$this->base}style.css?" . self::version($this->stylesheet()),
                'script' => "{$this->base}site.js?lang=$language&" . self::version($this->script($language)),
            ] + ($editor === null ? [] : [
                'edit_stylesheet' => "{$this->base}admin/edit.css?" . self::version(Assets::read(Assets::EDITOR)),
                'edit_script' => "{$this->base}admin/edit.js?lang=$language&"
                    . self::version($this->script($language, self::EDITOR, 'panel.js.')),
            ]),
        ]));
    }

    private function seo(): Seo
    {
        return new Seo($this->settings, $this->base);
    }

    private function sitemap(Request $request): Response
    {
        $key = self::VERSION . '|sitemap';
        $stored = $this->cache->get($key);
        if ($stored === null) {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            $paths = (new Pages($this->view($this->languages()[0])))->all();
            foreach ($paths as $path) {
                if (!$this->seo()->isIndexed($path)) {
                    continue;
                }
                $xml .= '<url><loc>' . View::e($this->address($path)) . "</loc></url>\n";
            }
            $stored = (string) gzencode($xml . "</urlset>\n", 9);
            $this->cache->put($key, $stored);
        }
        return $this->answer($request, $stored, type: 'application/xml');
    }

    private function whatPlays(int $now): Playing
    {
        return new Playing($this->config->get('storage', 'cache'), $now);
    }

    private function nowPlaying(View $view): string
    {
        $now = time();
        return (new NowPlaying($this->whatPlays($now)))->html($view, $now);
    }

    // Choices of the visitor

    /** Whether it is the address of a page of this website, and of no other. */
    private function isOwnPage(mixed $page): bool
    {
        return is_string($page) && str_starts_with($page, $this->base)
            && !preg_match('~//|[\\\\\x00-\x1F\x7F]~', $page);
    }

    private function savePreferences(Request $request): Response
    {
        $page = $request->form['page'] ?? '';
        $isOwn = $this->isOwnPage($page);
        $choices = ['lang' => array_keys(Languages::ALL), 'theme' => self::THEMES];
        $cookies = [];
        foreach ($choices as $name => $values) {
            if (in_array($request->form[$name] ?? null, $values, true)) {
                $cookies[$name] = $request->form[$name];
            }
        }
        $answer = Response::redirect($isOwn ? $page : $this->base, 303);
        return new Response('', 303, $answer->headers + ['Cache-Control' => 'no-store'], $cookies);
    }

    private function language(Request $request): string
    {
        $enabled = $this->languages();
        $asked = $this->askedLanguage($request);
        if ($asked !== null) {
            return $asked;
        }
        $chosen = $request->cookies['lang'] ?? null;
        if (in_array($chosen, $enabled, true)) {
            return $chosen;
        }
        $detect = $this->settings['site.languages.detect'] ?? true;
        return ($detect ? Languages::preferred($request->header('accept-language'), $enabled) : null) ?? $enabled[0];
    }

    /** Whether each language has its own address. */
    private function hasLanguageLinks(): bool
    {
        return count($this->languages()) > 1 && ($this->settings['site.languages.links'] ?? true);
    }

    /** The language of ?hl= in the address, if the website has it. */
    private function askedLanguage(Request $request): ?string
    {
        return isset($request->query['hl']) && $this->hasLanguageLinks()
            ? Languages::preferred($request->text('hl', 20), $this->languages())
            : null;
    }

    /** The language of the address is also that of the pages that the visitor opens next. */
    private function rememberLanguage(Request $request, Response $response): Response
    {
        $asked = $this->askedLanguage($request);
        return $asked === null || $asked === ($request->cookies['lang'] ?? null)
            ? $response
            : new Response($response->body, $response->status, $response->headers, $response->cookies + ['lang' => $asked], $response->file);
    }

    /** @return non-empty-list<string> languages of the interface that are switched on, the default one first */
    private function languages(): array
    {
        $all = array_keys(Languages::ALL);
        $default = $this->settings['site.languages.default'] ?? $this->config->get('site', 'default_language', 'en');
        $enabled = array_intersect($this->settings['site.languages.enabled'] ?? $all, $all);
        return array_values(array_unique([in_array($default, $all, true) ? $default : 'en', ...$enabled]));
    }

    private function theme(Request $request): string
    {
        $theme = $request->cookies['theme'] ?? $this->settings['display.default_theme'] ?? 'system';
        return in_array($theme, self::THEMES, true) ? $theme : 'system';
    }

    // Files

    /**
     * @param list<string> $files
     * @param bool $withAllFonts also the ones that no element has, to show them in the panel
     */
    private function stylesheet(array $files = Assets::WEBSITE, bool $withAllFonts = false): string
    {
        return Theme::css($this->settings, $this->base, $withAllFonts) . Assets::read($files);
    }

    /** The script with its texts in one language. @param list<string> $files */
    private function script(string $language, array $files = ['site.js'], string $texts = 'js.'): string
    {
        $language = in_array($language, $this->languages(), true) ? $language : $this->languages()[0];
        $texts = (new Translator($language))->section($texts);
        // Inside a block, so that a page can have two of them.
        return '{const TEXTS=' . json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . ";\n"
            . Assets::read($files) . '}';
    }

    /** Part of the address of a file that changes with it, and with the version, which can prepare it in another way. */
    private static function version(string $content): string
    {
        return 'v=' . substr(sha1(self::VERSION . $content), 0, 10);
    }

    /** A style or a script without what only its source needs, compressed. It is made once for each content. */
    private function light(string $source, string $type): string
    {
        $key = self::VERSION . "|$type|" . sha1($source);
        $stored = $this->cache->get($key);
        if ($stored === null) {
            $stored = (string) gzencode(self::NOTICE . ($type === 'text/css' ? Minify::css($source) : Minify::js($source)), 9);
            $this->cache->put($key, $stored);
        }
        return $stored;
    }

    private function file(Request $request, string $file, string $type, string $cache): Response
    {
        $modified = gmdate('D, d M Y H:i:s', (int) filemtime($file)) . ' GMT';
        $headers = ['Content-Type' => $type, 'Cache-Control' => $cache, 'Last-Modified' => $modified];
        return $request->header('if-modified-since') === $modified
            ? new Response('', 304, $headers)
            : new Response('', 200, $headers, [], $file);
    }

    private function text(Request $request, string $text, string $type): Response
    {
        return $this->answer($request, $this->light($text, $type), type: $type, cache: $this->devel ? 'no-cache' : self::FOREVER);
    }

    // Answers

    /**
     * @param string $body can be compressed with gzip already
     * @param (callable(): View)|null $view of the page, when it can have a block that is not in the cache
     */
    private function answer(
        Request $request,
        string $body,
        ?callable $view = null,
        int $status = 200,
        string $type = 'text/html',
        string $cache = 'private, no-cache',
    ): Response {
        $accepts = str_contains($request->header('accept-encoding'), 'gzip');
        $compressed = str_starts_with($body, "\x1F\x8B");
        if ($compressed && !$accepts) {
            $body = (string) gzdecode($body);
        } elseif ($view !== null && str_contains($body, NowPlaying::MARK)) {
            $body = str_replace(NowPlaying::MARK, $this->nowPlaying($view()), $body);
        }
        $headers = [
            'Content-Type' => "$type; charset=utf-8",
            'Cache-Control' => $cache,
            'ETag' => 'W/"' . substr(sha1($body), 0, 20) . '"',
            'Vary' => str_starts_with($cache, 'public') ? 'Accept-Encoding' : 'Accept-Encoding, Accept-Language, Cookie',
        ];
        if ($status === 200 && $request->header('if-none-match') === $headers['ETag']) {
            return new Response('', 304, $headers);
        }
        return $accepts
            ? new Response($compressed ? $body : (string) gzencode($body), $status, $headers + ['Content-Encoding' => 'gzip'])
            : new Response($body, $status, $headers);
    }

    /** The website has one address: other names of the server, and HTTP when it has HTTPS, redirect to it. */
    private function mainHost(Request $request): ?Response
    {
        $main = parse_url($this->config->get('site', 'base_url'));
        $host = ($main['host'] ?? '') . (isset($main['port']) ? ":{$main['port']}" : '');
        $isRight = $request->header('host') === $host && !($request->isPlain && ($main['scheme'] ?? '') === 'https');
        return $this->devel || $host === '' || $request->method === 'POST' || $isRight
            ? null
            : Response::redirect("{$main['scheme']}://$host" . ($_SERVER['REQUEST_URI'] ?? $this->base));
    }

    private function address(string $path): string
    {
        return rtrim($this->config->get('site', 'base_url'), '/') . $this->base . self::encode($path);
    }

    private static function encode(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    /** @param array<string, string> $chosen by the owner */
    private function images(array $chosen = []): Images
    {
        return new Images(rtrim($this->config->get('storage', 'images'), '/'), $this->config->get('storage', 'cache'), $chosen);
    }

    private function view(string $language): View
    {
        $zone = $this->settings['site.timezone'] ?? 'UTC';
        $catalog = new CatalogStore($this->db);
        $weights = [];
        foreach ($this->settings as $name => $value) {
            if (str_starts_with($name, 'related.weights.')) {
                $weights[substr($name, strlen('related.weights.'))] = (float) $value;
            }
        }
        $own = new OwnStore($this->db);
        $view = new View(
            $this->base,
            new Translator($language, $zone),
            $this->settings,
            new Layout($this->settings),
            $catalog,
            new InsightStore($this->db, $catalog, new DateTimeImmutable('now', new DateTimeZone($zone))),
            new RelatedStore($this->db, $weights),
            $this->images($own->images()),
            $own,
            new YearStore($this->db, new DateTimeZone($zone)),
            new DiscoveryStore($this->db),
            new CommentStore($this->db),
            new VoteStore($this->db),
            new RecommendationStore($this->db)
        );
        $view->hasVisitors = strlen($this->config->get('security', 'session_secret')) >= 32;
        return $view;
    }
}
