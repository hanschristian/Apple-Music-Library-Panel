<?php
/**
 * Playlists and folders with their image.
 *
 * @var list<array<string, mixed>> $playlists the folders, with their number of children
 */
?>
<ul class="grid">
<?php foreach ($playlists as $playlist): ?>
<?php $cover = $this->playlistImage($playlist) ?>
<li><a href="<?= $this->url($playlist['path']) ?>" title="<?= self::e($playlist['name']) ?>"><?php if ($cover): ?><img class="thumbnail" src="<?= $this->image($cover) ?>" alt="" width="300" height="300" loading="lazy" decoding="async"><?php else: ?><span class="thumbnail nocover"></span><?php endif ?><span class="title"><?= self::e($this->cut($playlist['name'])) ?></span></a> <span class="detail"><?= $playlist['kind'] === 'folder' ? $this->facts($this->t('kind.folder'), $this->n('units.playlist', $playlist['children'])) : $this->n('units.song', $playlist['items']) ?></span></li>
<?php endforeach ?>
</ul>
