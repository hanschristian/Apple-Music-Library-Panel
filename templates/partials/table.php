<?php
/**
 * Table of songs of the long lists.
 *
 * @var list<array<string, mixed>> $songs
 * @var int|null $start number of the first song, when they are numbered
 * @var list<string> $without columns that are not shown: see Layout::columns()
 * @var bool $hasSource whether each song says where it is loved
 * @var bool $hasHeard whether each song says when it was last played. In a list of plays, each one has its date in value
 * @var array<string, mixed>|null $sort order of the list, when it can be changed: see View::column()
 */
$start ??= null;
$without ??= [];
$sort ??= null;
$hasSource ??= false;
$hasHeard ??= false;
$columns = array_diff_key(($hasHeard ? ['heard' => ''] : []) + ['artist' => '', 'album' => '', 'year' => 'number', 'time' => 'number', 'plays' => 'number'] + ($hasSource ? ['source' => ''] : []), array_flip($without));
$cell = fn (string $column, array $song): string => isset($song['stream']) && $column !== 'heard' ? ($column === 'artist' ? $this->t('kind.radio_station') : '') : match ($column) {
    'artist' => $this->artist($song),
    'album' => $this->album($song),
    'year' => $this->year($song['year']),
    'time' => $this->text->length($song['length']),
    'plays' => $song['plays'] ? $this->number($song['plays']) : '',
    'heard' => ($song['value'] ?? $song['heard_at'] ?? 0) ? $this->time($song['value'] ?? $song['heard_at'], true) : '',
    'source' => $this->facts($song['apple'] ? $this->t('loved.apple') : '', $song['lastfm'] ? $this->t('loved.lastfm') : ''),
};
?>
<div class="scroll"><table><caption class="spoken"><?= $this->t('headings.songs') ?></caption>
<thead><tr><?= $start === null ? '' : $this->column('position', 'table.number', $sort, 'number') ?><?= $this->column('title', 'table.title', $sort) ?><?php foreach ($columns as $column => $class): ?><?= $this->column($column, $column === 'source' ? 'loved.source' : "table.$column", $sort, $class) ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($songs as $i => $song): ?>
<tr><?= $start === null ? '' : '<td class="number">' . ($song['position'] ?? $start + $i) . '</td>' ?><th scope="row"><?= isset($song['stream']) ? $this->station($song) : $this->playButton($song) . $this->song($song) ?></th><?php foreach ($columns as $column => $class): ?><td<?= $class === '' ? '' : " class=\"$class\"" ?>><?= $cell($column, $song) ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
