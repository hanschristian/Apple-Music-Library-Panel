<?php
/**
 * List of albums with cover, artist, year and a value.
 *
 * @var list<array<string, mixed>> $albums
 * @var string $kind plays or ago
 */
$ranked = $kind === 'plays';
?>
<ol class="rows<?= $ranked ? ' ranked' : '' ?>">
<?php foreach ($albums as $i => $album): ?>
<li><?= $ranked ? '<span class="i n">' . $i + 1 . '</span>' : '' ?><?= $this->cover($album['path']) ?><span class="main"><span class="t"><?= $this->album($album) ?></span><span class="s"><?= $this->facts($this->artist($album), $this->year($album['year'])) ?></span></span><span class="v"><?= $this->value($album['value'], $kind) ?></span>
<?php endforeach ?>
</ol>
