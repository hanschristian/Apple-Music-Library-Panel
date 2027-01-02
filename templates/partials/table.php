<?php
/**
 * Table of songs of the long lists, and of the radio stations among them.
 *
 * @var list<array<string, mixed>> $songs
 * @var int|null $start number of the first song, when they are numbered
 * @var list<string> $without columns that are not shown: see Layout::columns()
 * @var bool $hasSource whether each song says where it is loved
 * @var bool $hasHeard whether each song says when it was last played. In a list of plays, each one has its date in value
 * @var string $caption name of the text
 * @var array<string, mixed>|null $sort order of the list, when it can be changed: see View::column()
 */
$start ??= null;
$without ??= [];
$sort ??= null;
$hasSource ??= false;
$hasHeard ??= false;
$caption ??= 'headings.songs';
$columns = array_diff_key(($hasHeard ? ['heard' => ''] : []) + ['artist' => '', 'album' => '', 'year' => 'number', 'time' => 'number', 'plays' => 'number'] + ($hasSource ? ['source' => ''] : []), array_flip($without));
$cell = fn (string $column, array $song): string => match (isset($song['stream']) && $column !== 'heard' ? "station_$column" : $column) {
    'station_artist' => $this->t('kind.radio_station'),
    'station_plays' => $song['play_count'] ? $this->number($song['play_count']) : '',
    'artist' => $this->artist($song),
    'album' => $this->album($song),
    'year' => $this->year($song['year']),
    'time' => $this->text->length($song['length']),
    'plays' => $song['plays'] ? $this->number($song['plays']) : '',
    'heard' => ($song['value'] ?? $song['heard_at'] ?? 0) ? $this->time($song['value'] ?? $song['heard_at'], true) : '',
    'source' => $this->facts($song['apple'] ? $this->t('loved.apple') : '', $song['lastfm'] ? $this->t('loved.lastfm') : ''),
    default => '',
};
?>
<div class="scroll"><table><caption class="spoken"><?= $this->t($caption) ?></caption>
<thead><tr><?= $start === null ? '' : $this->column('position', 'table.number', $sort, 'number') ?><?= $this->column('title', 'table.title', $sort) ?><?php foreach ($columns as $column => $class): ?><?= $this->column($column, $column === 'source' ? 'loved.source' : "table.$column", $sort, $class) ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($songs as $i => $song): ?>
<tr><?= $start === null ? '' : '<td class="number">' . ($song['position'] ?? $start + $i) . '</td>' ?><th scope="row"><?= $this->playButton($song) . (isset($song['stream']) ? $this->station($song) : $this->song($song)) ?></th><?php foreach ($columns as $column => $class): ?><td<?= $class === '' ? '' : " class=\"$class\"" ?>><?= $cell($column, $song) ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
