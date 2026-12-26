<?php
$total = $page['totals'];
?>
<?= $this->partial('crumbs', ['links' => $page['crumbs'], 'here' => $page['name']]) ?>
<?= $this->partial('header', [
    'title' => $page['name'],
    'facts' => $this->facts(
        $this->n('units.song', $total['songs']),
        $this->n('units.album', count($page['albums'])),
        $this->pageOf($page['pager'])
    ),
    'text' => '<p class="m">' . $this->t($total['lastfm'] ? 'loved.sources' : 'loved.apple_only') . '</p>',
]) ?>
<?php if ($page['pager']['number'] === 1 && $page['albums']): ?>
<section class="card" aria-labelledby="albums-h"><h2 id="albums-h"><?= $this->t('headings.albums') ?></h2>
<?= $this->partial('gallery', ['albums' => $page['albums']]) ?>
</section>
<?php endif ?>
<section class="card" aria-labelledby="songs-h"><h2 id="songs-h"><?= $this->t('headings.songs') ?></h2>
<?php if ($page['songs']): ?>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $this->t('table.title') ?></th><th scope="col"><?= $this->t('table.artist') ?></th><th scope="col"><?= $this->t('table.album') ?></th><th scope="col"><?= $this->t('loved.source') ?></th></tr></thead>
<tbody>
<?php foreach ($page['songs'] as $row): ?>
<?php $song = $row['song'] ?>
<tr><td><?= $song ? $this->song($song) : self::e($row['title']) ?><td><?= $song ? $this->artist($song) : self::e($row['artist']) ?><td><?= $song ? $this->album($song) : '' ?><td><?= $this->facts($row['apple'] ? $this->t('loved.apple') : '', $row['lastfm'] ? $this->t('loved.lastfm') : '') ?>

<?php endforeach ?>
</tbody></table></div>
<?php else: ?>
<p class="m"><?= $this->t('loved.empty') ?></p>
<?php endif ?>
<?= $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
