<?php
/** Blocks of the page of a folder of playlists. */
return [
    'header' => function (array $page): void {
        $folder = $page['playlist'];
        $cover = $this->playlistImage($folder); ?>
<section <?= $this->highlight() ?> aria-labelledby="page-h">
<?php if ($cover !== null || $this->editor !== null): ?>
<div class="art-head always"><?= $this->replaceable($cover === null
    ? '<span class="cover nocover"></span>'
    : "<img class=\"cover\" src=\"{$this->image($cover)}\" alt=\"{$this->t('alt.playlist', ['name' => $folder['name']])}\" width=\"300\" height=\"300\">", $folder['own_image'] !== null) ?></div>
<?php endif ?>
<div class="htext"><p class="kicker"><?= $this->t('kind.folder') ?></p><h1 id="page-h" class="long-title"><?= self::e($page['name']) ?></h1>
<?= $folder['description'] ? '<div class="lead">' . $this->paragraphs($folder['description']) . '</div>' : '' ?>
<p class="note"><?= $this->n('units.playlist', count($page['playlists'])) ?></p></div></section>
<?php },

    'playlists' => function (array $page): void { ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>">
<?= $this->partial('playlists', ['playlists' => $page['playlists']]) ?>
</section>
<?php },
];
