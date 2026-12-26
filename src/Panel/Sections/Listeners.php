<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Desk;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Listening;
use MusicLibrary\Render\Request;
use MusicLibrary\Storage\ListenStore;

/** Who can listen to the songs of the Mac, and how many people at the same time. */
final class Listeners extends Section
{
    /** @param string $address of the website */
    public function __construct(Desk $desk, private readonly string $address, private readonly string $secret)
    {
        parent::__construct($desk);
    }

    public function show(Request $request): array
    {
        $listeners = (new ListenStore($this->desk->db))->listeners();
        foreach ($listeners as $i => $listener) {
            $listeners[$i]['link'] = "{$this->address}listen/?code=" . Listening::code($listener['id'], $listener['key'], $this->secret);
        }
        return ['template' => 'listeners', 'title' => $this->t('nav.listeners'), 'listeners' => $listeners];
    }

    public function act(string $action, Request $request): Outcome
    {
        $store = new ListenStore($this->desk->db);
        if ($action === 'create') {
            $name = $request->field('name', 100);
            if ($name === '') {
                return Outcome::error('required', field: 'name');
            }
            $store->add($name, $this->desk->now);
            return Outcome::done('created', ['name' => $name]);
        }
        $listener = $store->listener((int) $request->field('id'));
        if ($listener === null || !in_array($action, ['renew', 'delete'], true)) {
            return parent::act($action, $request);
        }
        $action === 'renew' ? $store->renew($listener['id']) : $store->remove($listener['id']);
        return Outcome::done($action === 'renew' ? 'new_link' : 'deleted', ['name' => $listener['name']]);
    }
}
