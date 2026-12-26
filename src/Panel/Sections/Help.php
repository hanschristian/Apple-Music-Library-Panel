<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Section;
use MusicLibrary\Render\Request;

/** How to install, use and remove the agent, and what it sends. */
final class Help extends Section
{
    /** Parts of the page, with the kind of list of each one: ol has steps and ul has facts. */
    private const PARTS = [
        'needs' => 'ul', 'install' => 'ol', 'permissions' => 'ul', 'use' => 'ul', 'how' => 'ul', 'ids' => 'ol',
        'lastfm' => 'ol', 'sent' => 'ul', 'problems' => 'ul',
    ];

    public function show(Request $request): array
    {
        $parts = [];
        foreach (self::PARTS as $name => $list) {
            $parts[$name] = ['list' => $list, 'items' => $this->desk->view->text->section("panel.guide.$name.")];
        }
        return ['template' => 'help', 'title' => $this->t('nav.help'), 'parts' => $parts];
    }
}
