<?php
/**
 * Table of songs of the long lists.
 *
 * @var list<array<string, mixed>> $songs
 * @var int|null $start number of the first song, when they are numbered
 * @var bool $artist
 * @var bool $year
 */
$start ??= null;
$artist ??= true;
$year ??= true;
?>
<div class="scroll"><table>
<thead><tr><?php if ($start !== null): ?><th scope="col" class="n"><?= $this->t('table.number') ?></th><?php endif ?><th scope="col"><?= $this->t('table.title') ?></th><?php if ($artist): ?><th scope="col"><?= $this->t('table.artist') ?></th><?php endif ?><th scope="col"><?= $this->t('table.album') ?></th><?php if ($year): ?><th scope="col" class="n"><?= $this->t('table.year') ?></th><?php endif ?><th scope="col" class="n"><?= $this->t('table.time') ?></th><th scope="col" class="n"><?= $this->t('table.plays') ?></th></tr></thead>
<tbody>
<?php foreach ($songs as $i => $song): ?>
<tr><?= $start === null ? '' : '<td class="n">' . $start + $i ?><td><?= $this->song($song) ?><?= $artist ? '<td>' . $this->artist($song) : '' ?><td><?= $this->album($song) ?><?= $year ? '<td class="n">' . $this->year($song['year']) : '' ?><td class="n"><?= $this->text->length($song['length']) ?><td class="n"><?= $song['plays'] ? $this->number($song['plays']) : '' ?>

<?php endforeach ?>
</tbody></table></div>
