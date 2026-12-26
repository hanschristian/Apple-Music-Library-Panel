<?php
/** Blocks of the page of the loved songs and albums. */
return [
    'header' => function (array $page): void {
        $total = $page['totals'];
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(
                $this->n('units.song', $total['songs']),
                $this->n('units.album', count($page['albums'])),
                $this->pageOf($page['pager'])
            ),
            'text' => '<p class="m">' . $this->t($total['lastfm'] ? 'loved.sources' : 'loved.apple_only') . '</p>',
        ]);
    },

    'albums' => function (array $page): void {
        if ($page['pager']['number'] === 1 && $page['albums']): ?>
<section class="card" aria-labelledby="albums-h"><h2 id="albums-h"><?= $this->t('headings.albums') ?></h2>
<?= $this->partial('gallery', ['albums' => $page['albums']]) ?>
</section>
<?php endif;
    },

    'songs' => function (array $page): void { ?>
<section class="card" aria-labelledby="songs-h"><h2 id="songs-h"><?= $this->t('headings.songs') ?></h2>
<?php if ($page['songs']): ?>
<?php ob_start() ?>
<div class="scroll"><table>
<thead><tr><?= $this->column('title', 'table.title', $page['sort']) ?><?= $this->column('artist', 'table.artist', $page['sort']) ?><?= $this->column('album', 'table.album', $page['sort']) ?><?= $this->column('source', 'loved.source', $page['sort']) ?></tr></thead>
<tbody>
<?php foreach ($page['songs'] as $row): ?>
<?php $song = $row['song'] ?>
<tr><td><?= $song ? $this->song($song) : self::e($row['title']) ?><td><?= $song ? $this->artist($song) : self::e($row['artist']) ?><td><?= $song ? $this->album($song) : '' ?><td><?= $this->facts($row['apple'] ? $this->t('loved.apple') : '', $row['lastfm'] ? $this->t('loved.lastfm') : '') ?>

<?php endforeach ?>
</tbody></table></div>
<?= $this->sortable($page, (string) ob_get_clean()) ?>
<?php else: ?>
<p class="m"><?= $this->t('loved.empty') ?></p>
<?php endif ?>
</section>
<?php },
];
