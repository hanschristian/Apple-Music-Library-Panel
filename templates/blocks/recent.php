<?php
/** Header of what has been played lately. Its table has each song and each radio station once, and its other blocks are in every page: see home.php. */
return [
    'header' => function (array $page): void {
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(...[...array_map(self::e(...), $page['counts']), $this->pageOf($page['pager'])]),
            'text' => $page['total'] === 0 ? "<p class=\"note\">{$this->t('recent.empty')}</p>" : '',
        ]);
    },
];
