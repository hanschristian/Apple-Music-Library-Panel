<?php
/**
 * Table of songs of the long lists.
 *
 * @var list<array<string, mixed>> $songs
 * @var int|null $start number of the first song, when they are numbered
 * @var bool $artist
 * @var bool $year
 * @var array<string, mixed>|null $sort order of the list, when it can be changed: see View::column()
 */
$start ??= null;
$artist ??= true;
$year ??= true;
$sort ??= null;
?>
<div class="scroll"><table>
<thead><tr><?= $start === null ? '' : $this->column('position', 'table.number', $sort, 'n') ?><?= $this->column('title', 'table.title', $sort) ?><?= $artist ? $this->column('artist', 'table.artist', $sort) : '' ?><?= $this->column('album', 'table.album', $sort) ?><?= $year ? $this->column('year', 'table.year', $sort, 'n') : '' ?><?= $this->column('time', 'table.time', $sort, 'n') ?><?= $this->column('plays', 'table.plays', $sort, 'n') ?></tr></thead>
<tbody>
<?php foreach ($songs as $i => $song): ?>
<tr><?= $start === null ? '' : '<td class="n">' . ($song['position'] ?? $start + $i) ?><td><?= $this->song($song) ?><?= $artist ? '<td>' . $this->artist($song) : '' ?><td><?= $this->album($song) ?><?= $year ? '<td class="n">' . $this->year($song['year']) : '' ?><td class="n"><?= $this->text->length($song['length']) ?><td class="n"><?= $song['plays'] ? $this->number($song['plays']) : '' ?>

<?php endforeach ?>
</tbody></table></div>
