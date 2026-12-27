<?php
/** Blocks of the page of a folder of playlists. */
return [
    'header' => function (array $page): void {
        $folder = $page['playlist'];
        $cover = $this->playlistImage($folder); ?>
<section <?= $this->highlight() ?> aria-labelledby="page-h">
<?php if ($cover !== null || $this->editor !== null): ?>
<div class="cvn show"><?= $this->replaceable($cover === null
    ? '<span class="cover nocover small"></span>'
    : "<img class=\"cover small\" src=\"{$this->url($cover)}\" alt=\"{$this->t('alt.playlist', ['name' => $folder['name']])}\" width=\"300\" height=\"300\">", $folder['own_image'] !== null) ?></div>
<?php endif ?>
<div class="htext"><p class="kicker"><?= $this->t('kind.folder') ?></p><h1 id="page-h" class="cl2"><?= self::e($page['name']) ?></h1>
<?= $folder['description'] ? '<div class="lead">' . $this->paragraphs($folder['description']) . '</div>' : '' ?>
<p class="m"><?= $this->n('units.playlist', count($page['playlists'])) ?></p></div></section>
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
