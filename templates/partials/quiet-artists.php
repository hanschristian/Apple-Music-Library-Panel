<?php
/**
 * Artists with their songs and plays.
 *
 * @var list<array<string, mixed>> $artists from DiscoveryStore::quietArtists()
 * @var list<string> $without columns that are not shown
 */
$columns = array_diff(['songs', 'plays'], $without);
?>
<div class="scroll"><table><caption class="spoken"><?= $this->t('headings.artists') ?></caption>
<thead><tr><th scope="col"><?= $this->t('table.artist') ?></th><?php foreach ($columns as $column): ?><th scope="col" class="number"><?= $this->t("table.$column") ?></th><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($artists as $artist): ?>
<tr><th scope="row"><?= $this->artist($artist) ?></th><?php foreach ($columns as $column): ?><td class="number"><?= $this->number($artist[$column]) ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
