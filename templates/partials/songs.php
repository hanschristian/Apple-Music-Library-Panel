<?php
/**
 * List of songs with cover, artist and a value.
 *
 * @var list<array<string, mixed>> $songs
 * @var string $kind plays, ago or year
 * @var bool $ranked
 */
$ranked ??= false;
?>
<ol class="rows<?= $ranked ? ' ranked' : '' ?>">
<?php foreach ($songs as $i => $song): ?>
<li><?= $ranked ? '<span class="i n">' . $i + 1 . '</span>' : '' ?><?= $this->cover($song['album_path']) ?><span class="main"><span class="t"><?= $this->song($song) ?></span><span class="s"><?= $this->artist($song) ?></span></span><span class="v"><?= $this->value($song['value'], $kind) ?></span>
<?php endforeach ?>
</ol>
