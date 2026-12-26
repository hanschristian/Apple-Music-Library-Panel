<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Desk;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\App;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\AgentStore;
use MusicLibrary\Sync\Download;
use MusicLibrary\Sync\Token;

/** The agent of the Mac: how it is, its download and what it is asked to do. */
final class Agent extends Section
{
    /** Seconds without news after which it is not connected. It asks every minute. */
    private const AWAY = 300;

    /** @param string $address of the website */
    public function __construct(Desk $desk, private readonly string $address, private readonly string $secret)
    {
        parent::__construct($desk);
    }

    public function show(Request $request): array
    {
        $store = $this->desk->agent;
        $seen = $store->get('seen');
        $jobs = $store->jobs();
        return [
            'template' => 'agent', 'title' => $this->t('nav.agent'), 'seen' => $seen,
            'isHere' => $seen !== null && $this->desk->now - $seen['at'] < self::AWAY,
            'isOld' => $seen !== null && version_compare($seen['version'], App::VERSION, '<'),
            'isPaused' => (bool) $store->get('paused', false),
            'sync' => $jobs['sync'] ?? null, 'jobs' => $jobs,
            'fanart' => (string) $store->get('fanart_key', ''),
            'isSafe' => str_starts_with($this->address, 'https:')
                || in_array(parse_url($this->address, PHP_URL_HOST), ['localhost', '127.0.0.1'], true),
            'hasFolders' => $this->desk->hasFolders(),
        ];
    }

    public function file(Request $request): ?array
    {
        return [
            'name' => Download::NAME, 'type' => 'application/zip',
            'content' => Download::make(
                $this->address,
                $this->token()->value(),
                $this->desk->view->text->section('panel.program.'),
                $this->desk->now
            ),
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = $this->desk->agent;
        if ($action === 'job') {
            $kind = $request->field('kind');
            if (!in_array($kind, AgentStore::JOBS, true)) {
                return Outcome::error('form');
            }
            $store->lookAgain($kind);
            $store->ask($kind, $this->desk->now);
            return Outcome::done('asked');
        }
        if ($action === 'accept') {
            $store->set('accept_removals', true);
            $store->ask('sync', $this->desk->now);
            return Outcome::done('asked');
        }
        if ($action === 'pause' || $action === 'resume') {
            $store->set('paused', $action === 'pause');
            return Outcome::done($action === 'pause' ? 'paused' : 'resumed');
        }
        if ($action === 'token') {
            $this->token()->replace();
            return Outcome::done('new_token');
        }
        if ($action === 'fanart') {
            $key = strtolower($request->field('key'));
            if (!preg_match('/^([a-f0-9]{32})?$/', $key)) {
                return Outcome::error('fanart_key', field: 'key');
            }
            $store->set('fanart_key', $key === '' ? null : $key);
            return Outcome::done();
        }
        return Outcome::error('form');
    }

    private function token(): Token
    {
        return new Token($this->desk->agent, $this->secret);
    }
}
