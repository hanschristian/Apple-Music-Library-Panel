<?php
/**
 * Table of songs of the long lists.
 *
 * @var list<array<string, mixed>> $songs
 * @var int|null $start number of the first song, when they are numbered
 * @var list<string> $without columns that are not shown: see Layout::columns()
 * @var array<string, mixed>|null $sort order of the list, when it can be changed: see View::column()
 */
$start ??= null;
$without ??= [];
$sort ??= null;
$columns = array_diff_key(['artist' => '', 'album' => '', 'year' => 'n', 'time' => 'n', 'plays' => 'n'], array_flip($without));
$cell = fn (string $column, array $song): string => match ($column) {
    'artist' => $this->artist($song),
    'album' => $this->album($song),
    'year' => $this->year($song['year']),
    'time' => $this->text->length($song['length']),
    'plays' => $song['plays'] ? $this->number($song['plays']) : '',
};
?>
<div class="scroll"><table>
<thead><tr><?= $start === null ? '' : $this->column('position', 'table.number', $sort, 'n') ?><?= $this->column('title', 'table.title', $sort) ?><?php foreach ($columns as $column => $class): ?><?= $this->column($column, "table.$column", $sort, $class) ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($songs as $i => $song): ?>
<tr><?= $start === null ? '' : '<td class="n">' . ($song['position'] ?? $start + $i) ?><td><?= $this->playButton($song) . $this->song($song) ?><?php foreach ($columns as $column => $class): ?><td<?= $class === '' ? '' : " class=\"$class\"" ?>><?= $cell($column, $song) ?><?php endforeach ?>

<?php endforeach ?>
</tbody></table></div>
