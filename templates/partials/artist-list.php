<?php
/**
 * Card with a list of artists, which can be sorted. The owner chooses whether it has photos or is a table.
 *
 * @var array<string, mixed> $page with artists, pager, sort, is_table and without: see MusicLibrary\Render\Pages
 */
$shown = array_diff(['country', 'albums', 'songs', 'plays'], $page['without'], $page['type'] === 'country' ? ['country'] : []);
$photos = $page['is_table'] ? [] : $this->artistPhotos($page['artists']);
$count = fn (string $unit, int $number): string => $number ? $this->n($unit, $number) : '';
$cell = fn (string $column, array $artist): string => match ($column) {
    'country' => '<td>' . ($artist['path'] === null ? '' : $this->term($artist)) . '</td>',
    default => '<td class="number">' . ($artist[$column] ? $this->number($artist[$column]) : '') . '</td>',
};
ob_start();
if ($page['is_table']): ?>
<div class="scroll"><table><caption class="spoken"><?= $this->t('headings.artists') ?></caption>
<thead><tr><?= $this->column('name', 'table.artist', $page['sort']) ?><?php foreach ($shown as $column): ?><?= $this->column($column, "table.$column", $page['sort'], $column === 'country' ? '' : 'number') ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($page['artists'] as $artist): ?>
<tr><th scope="row"><?= $this->artist($artist) ?></th><?php foreach ($shown as $column): ?><?= $cell($column, $artist) ?><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
<?php else: ?>
<ul class="grid">
<?php foreach ($page['artists'] as $artist): ?>
<?php $details = array_filter([$this->facts($count('units.album', $artist['albums']), $count('units.song', $artist['songs'])), $count('units.play', $artist['plays'])]) ?>
<li><a href="<?= $this->url($artist['artist_path']) ?>" title="<?= self::e($artist['artist']) ?>"><?= $this->thumbnail($photos[$artist['id']] ?? null, 0) ?><span class="title"><?= self::e($this->cut($artist['artist'])) ?></span></a><?php foreach ($details as $detail): ?> <span class="detail"><?= $detail ?></span><?php endforeach ?></li>
<?php endforeach ?>
</ul>
<?php endif;
$list = (string) ob_get_clean();
$tools = $page['pager']['total'] > 1 || count($page['artists']) > 1 ? $this->sortBar($page['sort']) : '';
?>
<section class="card" aria-labelledby="artists-h"><h2 id="artists-h"><?= $this->t('headings.all_artists') ?></h2>
<?= $this->sortable($page, $tools . $list) ?>
</section>
