<?php
/**
 * Albums with their cover.
 *
 * @var list<array<string, mixed>> $albums
 * @var bool $artist false when all of them are by the artist of the page
 */
$artist ??= true;
?>
<ul class="grid">
<?php foreach ($albums as $album): ?>
<?php $cover = $this->images->cover($album['path']) ?>
<li><a href="<?= $this->url($album['path']) ?>" title="<?= self::e($album['title']) ?>"><?php if ($cover): ?><img class="cov" src="<?= $this->image($cover) ?>" alt="" width="300" height="300" loading="lazy" decoding="async"><?php else: ?><span class="cov nocover"></span><?php endif ?><span class="t"><?= self::e($this->cut($album['title'])) ?></span></a><span class="s"><?= $this->facts($artist ? $this->artist($album) : '', $this->year($album['year'])) ?></span>
<?php endforeach ?>
</ul>
