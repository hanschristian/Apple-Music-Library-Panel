<?php
/**
 * Artists with their songs and plays.
 *
 * @var list<array<string, mixed>> $artists from DiscoveryStore::quietArtists()
 */
?>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $this->t('table.artist') ?></th><th scope="col" class="n"><?= $this->t('table.songs') ?></th><th scope="col" class="n"><?= $this->t('table.plays') ?></th></tr></thead>
<tbody>
<?php foreach ($artists as $artist): ?>
<tr><td><?= $this->artist($artist) ?><td class="n"><?= $this->number($artist['songs']) ?><td class="n"><?= $this->number($artist['plays']) ?>

<?php endforeach ?>
</tbody></table></div>
