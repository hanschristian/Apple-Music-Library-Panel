<?php
/**
 * List of songs, and of the radio stations among them, with cover, artist and a value.
 *
 * @var list<array<string, mixed>> $songs
 * @var string $kind plays, ago or year
 * @var bool $ranked
 */
$ranked ??= false;
?>
<ol class="rows<?= $ranked ? ' ranked' : '' ?>">
<?php foreach ($songs as $i => $song): ?>
<li><?= $ranked ? '<span class="place number">' . $i + 1 . '</span> ' : '' ?><?php if (isset($song['stream'])): ?><?= $this->playableStation($song) ?> <span class="main"><span class="title"><?= $this->station($song) ?></span> <span class="detail"><?= $this->t('kind.radio_station') ?></span></span><?php else: ?><?= $this->playable($song) ?> <span class="main"><span class="title"><?= $this->song($song) ?></span> <span class="detail"><?= $this->artist($song) ?></span></span><?php endif ?> <span class="value"><?= $this->value($song['value'], $kind) ?></span></li>
<?php endforeach ?>
</ol>
