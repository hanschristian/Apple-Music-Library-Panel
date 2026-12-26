<?php
/** Blocks of the page of a folder of playlists. */
return [
    'header' => function (array $page): void { ?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><p class="kicker"><?= $this->t('kind.folder') ?></p><h1 id="page-h" class="cl2"><?= self::e($page['name']) ?></h1><p class="m"><?= $this->n('units.playlist', count($page['playlists'])) ?></p></div></section>
<?php },

    'playlists' => function (array $page): void { ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>"><ul class="grid">
<?php foreach ($page['playlists'] as $playlist): ?>
<?php $cover = $this->playlistImage($playlist) ?>
<li><a href="<?= $this->url($playlist['path']) ?>" title="<?= self::e($playlist['name']) ?>"><?php if ($cover): ?><img class="cov" src="<?= $this->url($cover) ?>" alt="" width="300" height="300" loading="lazy" decoding="async"><?php else: ?><span class="cov nocover"></span><?php endif ?><span class="t"><?= self::e($this->cut($playlist['name'])) ?></span></a><span class="s"><?= $playlist['kind'] === 'folder' ? $this->facts($this->t('kind.folder'), $this->n('units.playlist', $playlist['children'])) : $this->n('units.song', $playlist['items']) ?></span>
<?php endforeach ?>
</ul></section>
<?php },
];
