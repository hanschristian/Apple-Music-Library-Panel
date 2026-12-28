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

    'songs' => function (array $page): void {
        $columns = array_diff(['artist', 'album', 'source'], $page['without']);
        $cell = fn (string $column, array $row, ?array $song): string => match ($column) {
            'artist' => $song ? $this->artist($song) : self::e($row['artist']),
            'album' => $song ? $this->album($song) : '',
            'source' => $this->facts($row['apple'] ? $this->t('loved.apple') : '', $row['lastfm'] ? $this->t('loved.lastfm') : ''),
        }; ?>
<section class="card" aria-labelledby="songs-h"><h2 id="songs-h"><?= $this->t('headings.songs') ?></h2>
<?php if ($page['songs']): ?>
<?php ob_start() ?>
<div class="scroll"><table>
<thead><tr><?= $this->column('title', 'table.title', $page['sort']) ?><?php foreach ($columns as $column): ?><?= $this->column($column, $column === 'source' ? 'loved.source' : "table.$column", $page['sort']) ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($page['songs'] as $row): ?>
<?php $song = $row['song'] ?>
<tr><td><?= $song ? $this->playButton($song) . $this->song($song) : '<span class="play"></span>' . self::e($row['title']) ?><?php foreach ($columns as $column): ?><td><?= $cell($column, $row, $song) ?><?php endforeach ?>


<?php endforeach ?>
</tbody></table></div>
<?= $this->sortable($page, (string) ob_get_clean()) ?>
<?php else: ?>
<p class="m"><?= $this->t('loved.empty') ?></p>
<?php endif ?>
</section>
<?php },
];
