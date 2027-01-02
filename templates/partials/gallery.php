<?php
/**
 * Albums with their cover, and a note in the ones of View::albumsAs().
 *
 * @var list<array<string, mixed>> $albums
 * @var callable(array<string, mixed>): string|null $note HTML
 * @var bool $ranked they are in the order of their note
 * @var bool $artist false when all of them are by the artist of the page
 */
$artist ??= true;
$note ??= static fn (array $album): string => '';
$tag = ($ranked ??= false) ? 'ol' : 'ul';
?>
<<?= $tag ?> class="grid">
<?php foreach ($albums as $album): ?>
<?php $cover = $this->images->cover($album['path']) ?>
<li><a href="<?= $this->url($album['path']) ?>" title="<?= self::e($album['title']) ?>"><?php if ($cover): ?><img class="thumbnail" src="<?= $this->image($cover) ?>" alt="" width="300" height="300" loading="lazy" decoding="async"><?php else: ?><span class="thumbnail nocover"></span><?php endif ?><span class="title"><?= self::e($this->cut($album['title'])) ?></span></a> <span class="detail"><?= $this->facts($artist ? $this->artist($album) : '', $this->year($album['year'])) ?></span><?= ($text = $note($album)) === '' ? '' : " <span class=\"detail\">$text</span>" ?></li>
<?php endforeach ?>
</<?= $tag ?>>
