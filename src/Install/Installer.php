<?php
declare(strict_types=1);

namespace MusicLibrary\Install;

use MusicLibrary\I18n\Languages;
use MusicLibrary\I18n\Translator;
use MusicLibrary\Panel\Access;
use MusicLibrary\Panel\Passkey;
use MusicLibrary\Panel\Sections\Account;
use MusicLibrary\Render\Request;
use MusicLibrary\Render\Response;
use MusicLibrary\Render\Theme;
use MusicLibrary\Storage\AccountStore;
use MusicLibrary\Storage\Db;
use RuntimeException;
use Throwable;

/**
 * The page install/, which writes config.ini, makes the database and creates the account of the panel.
 *
 * It only answers while there is no config.ini (see public/index.php), and it never writes over a file.
 * To install, the visitor needs a code that is in a file of the server, so nobody can do it before the owner.
 */
final class Installer
{
    private const CODE = 'install-code.txt';

    private const HEADERS = [
        'Content-Type' => 'text/html; charset=utf-8',
        'Cache-Control' => 'no-store',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
        'X-Robots-Tag' => 'noindex, nofollow',
        'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; "
            . "form-action 'self'; frame-ancestors 'none'",
    ];

    /** Folder of config.ini, the code and the folder data. */
    private readonly string $home;

    private readonly string $base;

    /**
     * @param string $root folder of the program. When it is called app, as in the download, the settings and
     *     the data go beside it, so that a new version does not touch them
     * @param array<string, mixed>|null $server null: $_SERVER
     */
    public function __construct(private readonly string $root, private ?array $server = null)
    {
        $this->server ??= $_SERVER;
        $this->home = basename($root) === 'app' ? dirname($root) : $root;
        $this->base = $this->findBase();
    }

    public function base(): string
    {
        return $this->base;
    }

    public function handle(Request $request): Response
    {
        if ($request->path === "{$this->base}install/style.css") {
            $style = Theme::css([], $this->base) . file_get_contents("$this->root/public/assets/style.css")
                . file_get_contents("$this->root/public/assets/forms.css")
                . file_get_contents("$this->root/public/assets/panel.css");
            return new Response($style, 200, ['Content-Type' => 'text/css; charset=utf-8', 'Cache-Control' => 'no-cache']);
        }
        if ($request->path !== "{$this->base}install/") {
            return $this->redirect('install/', 302);
        }
        if ($this->hasData()) {
            return $this->page($request, 503, problem: 'has_data');
        }
        $requirements = $this->requirements($request);
        if (!$requirements->areMet()) {
            return $this->page($request, 503);
        }
        $this->makeCode();
        return $request->method === 'POST' ? $this->install($request) : $this->page($request);
    }

    /** When something that was not foreseen happens. */
    public function failure(Request $request): Response
    {
        return $this->page($request, 500, problem: 'unexpected');
    }

    private function install(Request $request): Response
    {
        $email = $request->field('email', 200);
        $password = is_string($request->form['new'] ?? null) ? $request->form['new'] : '';
        $code = strtolower($request->field('code'));
        if (!hash_equals($this->code(), $code)) {
            return $this->page($request, 422, 'code', 'install.wrong_code');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->page($request, 422, 'email', 'panel.errors.email');
        }
        if ($error = Account::passwordError($password)) {
            return $this->page($request, 422, 'new', "panel.$error->key", $error->values);
        }
        $lock = fopen("$this->home/" . self::CODE, 'r');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB) || $this->hasData()) {
            return $this->page($request, 409, problem: 'busy');
        }
        $language = $this->language($request);
        try {
            $cookies = $this->write($request, $language, $email, $password);
        } catch (Throwable $error) {
            $this->undo();
            throw $error;
        }
        unlink("$this->home/" . self::CODE);
        return $this->redirect('admin/agent/', 303, $cookies + ['lang' => $language]);
    }

    /**
     * The settings are the last file to be written: until then, the website is not installed.
     *
     * @return array<string, array{value: string, path: string, seconds: int}> cookie of the session
     */
    private function write(Request $request, string $language, string $email, string $password): array
    {
        foreach (['', '/images', '/cache', '/logs'] as $folder) {
            if (!is_dir("$this->home/data$folder") && !mkdir("$this->home/data$folder", 0700)) {
                throw new RuntimeException("The folder data$folder cannot be made.");
            }
        }
        $secret = bin2hex(random_bytes(32));
        $origin = $this->origin($request);
        $db = new Db("$this->home/data/library.db");
        $db->migrate("$this->root/sql/sqlite");
        $access = new Access(new AccountStore($db), $secret, new Passkey($origin), $request, time());
        $access->setUp($email, $password);

        $settings = [
            'site' => [
                'environment' => PHP_SAPI === 'cli-server' ? 'devel' : 'production', 'base_url' => $origin,
                'base_path' => $this->base, 'default_language' => $language,
            ],
            'storage' => array_map(fn (string $name): string => "$this->home/data/$name", [
                'database' => 'library.db', 'images' => 'images', 'cache' => 'cache', 'logs' => 'logs',
            ]),
            'security' => ['session_secret' => $secret],
        ];
        $text = "; Written by the installer. All the settings are explained in config.sample.ini\n";
        foreach ($settings as $section => $values) {
            $text .= "\n[$section]\n";
            foreach ($values as $name => $value) {
                $text .= "$name = \"$value\"\n";
            }
        }
        $file = fopen("$this->home/config.part", 'x');
        if ($file === false || !chmod("$this->home/config.part", 0600) || fwrite($file, $text) !== strlen($text)) {
            throw new RuntimeException('config.ini cannot be written.');
        }
        fclose($file);
        // A link does not replace a file that is already there.
        if (!@link("$this->home/config.part", "$this->home/config.ini")
            && (file_exists("$this->home/config.ini") || !rename("$this->home/config.part", "$this->home/config.ini"))) {
            throw new RuntimeException('config.ini cannot be written.');
        }
        if (file_exists("$this->home/config.part")) {
            unlink("$this->home/config.part");
        }
        return $access->cookies();
    }

    /** Leaves the server as it was. There was no database before: see hasData(). */
    private function undo(): void
    {
        foreach (['config.part', 'data/library.db', 'data/library.db-wal', 'data/library.db-shm'] as $file) {
            if (file_exists("$this->home/$file")) {
                unlink("$this->home/$file");
            }
        }
    }

    /** An installation that has lost its config.ini is not a new one. */
    private function hasData(): bool
    {
        return file_exists("$this->home/data/library.db") || file_exists("$this->home/config.ini");
    }

    private function makeCode(): void
    {
        $file = "$this->home/" . self::CODE;
        if (!file_exists($file) && $handle = fopen($file, 'x')) {
            fwrite($handle, bin2hex(random_bytes(8)) . "\n");
            fclose($handle);
        }
    }

    private function code(): string
    {
        $code = trim((string) file_get_contents("$this->home/" . self::CODE));
        return strlen($code) >= 16 ? $code : throw new RuntimeException('The code is missing.');
    }

    // Answers

    /** @param array<string, int> $values of the error */
    private function page(
        Request $request,
        int $status = 200,
        string $field = '',
        string $error = '',
        array $values = [],
        string $problem = '',
    ): Response {
        $text = new Translator($this->language($request));
        $page = [
            'text' => $text, 'field' => $field, 'error' => $error === '' ? '' : $text->t($error, $values),
            'problem' => $problem, 'checks' => $this->requirements($request)->checks(),
            'isReady' => $this->requirements($request)->areMet(), 'address' => $this->origin($request) . $this->base,
            'code' => "$this->home/" . self::CODE, 'home' => $this->home, 'base' => $this->base,
            'email' => is_string($request->form['email'] ?? null) ? $request->form['email'] : '',
        ];
        $html = (static function () use ($page): string {
            extract($page);
            ob_start();
            require dirname(__DIR__, 2) . '/templates/install.php';
            return ltrim((string) ob_get_clean());
        })();
        return new Response($html, $status, self::HEADERS);
    }

    /** @param array<string, mixed> $cookies */
    private function redirect(string $path, int $status, array $cookies = []): Response
    {
        $answer = Response::redirect($this->base . $path, $status);
        return new Response('', $status, $answer->headers + ['Cache-Control' => 'no-store'], $cookies);
    }

    private function language(Request $request): string
    {
        $all = array_keys(Languages::ALL);
        $chosen = $request->form['lang'] ?? $request->query['lang'] ?? null;
        return in_array($chosen, $all, true)
            ? $chosen
            : Languages::preferred($request->header('accept-language'), $all) ?? 'en';
    }

    private function requirements(Request $request): Requirements
    {
        $host = parse_url($this->origin($request), PHP_URL_HOST);
        // The server of PHP for development only shows what public/index.php answers.
        $public = PHP_SAPI === 'cli-server' ? '' : (string) ($this->server['DOCUMENT_ROOT'] ?? '');
        return new Requirements(
            $this->home,
            $public,
            !$request->isPlain || in_array($host, ['localhost', '127.0.0.1'], true)
        );
    }

    private function origin(Request $request): string
    {
        $host = strtolower($request->header('host'));
        return ($request->isPlain ? 'http://' : 'https://')
            . (preg_match('/^[a-z0-9._-]+(:\d+)?$/', $host) ? $host : 'localhost');
    }

    /** Address of the folder with index.php, with both slashes. */
    private function findBase(): string
    {
        $script = (string) ($this->server['SCRIPT_NAME'] ?? '');
        $folder = str_ends_with($script, '/index.php') ? substr($script, 0, -strlen('index.php')) : '';
        return PHP_SAPI !== 'cli-server' && preg_match('~^/([^"\x00-\x1F]+/)?$~', $folder) ? $folder : '/music/';
    }
}
