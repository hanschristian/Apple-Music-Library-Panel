<?php
/** Blocks of the page of the loved songs and albums. */
return [
    'header' => function (array $page): void {
        $total = $page['totals'];
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(
                $this->n('units.song', $total['songs']),
                $this->n('units.album', $page['album_total']),
                $this->pageOf($page['pager'])
            ),
            'text' => '<p class="note">' . $this->t($total['lastfm'] ? 'loved.sources' : 'loved.apple_only') . '</p>',
        ]);
    },
];
