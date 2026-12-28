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
<div class="scroll"><table>
<thead><tr><?= $this->column('name', 'table.album', $sort) ?><?= isset($is['artist']) ? $this->column('artist', 'table.artist', $sort) : '' ?><?= isset($is['year']) ? $this->column('year', 'table.year', $sort, 'n') : '' ?><?= isset($is['genres']) ? $this->column('genres', 'fields.genres.label', $sort) : '' ?></tr></thead>
<tbody>
<?php foreach ($albums as $album): ?>
<tr><td><?= $this->playButton($album) . $this->album($album) ?><?= isset($is['artist']) ? '<td>' . $this->artist($album) : '' ?><?= isset($is['year']) ? '<td class="n">' . $this->year($album['year']) : '' ?><?= isset($is['genres']) ? '<td>' . $this->terms($genres[$album['id']] ?? [], ', ') : '' ?>


<?php endforeach ?>
</tbody></table></div>
