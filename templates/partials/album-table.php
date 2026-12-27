<?php
/**
 * Table of albums of the long lists.
 *
 * @var list<array<string, mixed>> $albums
 * @var array<int, list<array<string, mixed>>> $genres by ID of the album
 * @var array<string, mixed> $sort order of the list: see View::column()
 */
?>
<div class="scroll"><table>
<thead><tr><?= $this->column('name', 'table.album', $sort) ?><?= $this->column('artist', 'table.artist', $sort) ?><?= $this->column('year', 'table.year', $sort, 'n') ?><?= $this->column('genres', 'fields.genres.label', $sort) ?></tr></thead>
<tbody>
<?php foreach ($albums as $album): ?>
<tr><td><?= $this->album($album) ?><td><?= $this->artist($album) ?><td class="n"><?= $this->year($album['year']) ?><td><?= $this->terms($genres[$album['id']] ?? [], ', ') ?>

<?php endforeach ?>
</tbody></table></div>
