<?php
/**
 * Artists with their songs and plays.
 *
 * @var list<array<string, mixed>> $artists from DiscoveryStore::quietArtists()
 * @var list<string> $without columns that are not shown
 */
$columns = array_diff(['songs', 'plays'], $without);
?>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $this->t('table.artist') ?></th><?php foreach ($columns as $column): ?><th scope="col" class="n"><?= $this->t("table.$column") ?></th><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($artists as $artist): ?>
<tr><td><?= $this->artist($artist) ?><?php foreach ($columns as $column): ?><td class="n"><?= $this->number($artist[$column]) ?><?php endforeach ?>


<?php endforeach ?>
</tbody></table></div>
