<?php
/** Header of what has been played lately. Its table has each song once, and its other blocks are in every page: see home.php. */
use MusicLibrary\Render\Pages;

return [
    'header' => function (array $page): void {
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts($this->n('units.song', $page['total']), $this->pageOf($page['pager'])),
            'text' => $page['total'] === 0 ? "<p class=\"m\">{$this->t('recent.empty')}</p>"
                : '<p>' . $this->pill(Pages::PLAYS, 'history', 'nav_titles.plays') . '</p>',
        ]);
    },
];
