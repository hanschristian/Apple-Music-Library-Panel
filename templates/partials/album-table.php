<?php
/**
 * Table of albums of the long lists.
 *
 * @var list<array<string, mixed>> $albums
 * @var array<int, list<array<string, mixed>>> $genres by ID of the album
 * @var array<string, mixed> $sort order of the list: see View::column()
 * @var list<string> $without columns that are not shown
 */
$is = array_fill_keys(array_diff(['artist', 'year', 'genres'], $without), true);
?>
<div class="scroll"><table><caption class="spoken"><?= $this->t('headings.albums') ?></caption>
<thead><tr><?= $this->column('name', 'table.album', $sort) ?><?= isset($is['artist']) ? $this->column('artist', 'table.artist', $sort) : '' ?><?= isset($is['year']) ? $this->column('year', 'table.year', $sort, 'number') : '' ?><?= isset($is['genres']) ? $this->column('genres', 'fields.genres.label', $sort) : '' ?></tr></thead>
<tbody>
<?php foreach ($albums as $album): ?>
<tr><th scope="row"><?= $this->playButton($album) . $this->album($album) ?></th><?= isset($is['artist']) ? '<td>' . $this->artist($album) . '</td>' : '' ?><?= isset($is['year']) ? '<td class="number">' . $this->year($album['year']) . '</td>' : '' ?><?= isset($is['genres']) ? '<td>' . $this->terms($genres[$album['id']] ?? [], ', ') . '</td>' : '' ?></tr>
<?php endforeach ?>
</tbody></table></div>
