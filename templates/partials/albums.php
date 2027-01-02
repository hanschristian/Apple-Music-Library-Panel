<?php
/**
 * List of albums with cover, artist, year and a note: see View::albumsAs().
 *
 * @var list<array<string, mixed>> $albums
 * @var callable(array<string, mixed>): string $note HTML
 * @var bool $ranked
 * @var bool $artist false when all of them are by the artist of the page
 */
?>
<ol class="rows<?= $ranked ? ' ranked' : '' ?>">
<?php foreach ($albums as $i => $album): ?>
<?php $value = $note($album) ?>
<li><?= $ranked ? '<span class="place number">' . $i + 1 . '</span> ' : '' ?><?= $this->playable($album) ?> <span class="main"><span class="title"><?= $this->album($album) ?></span> <span class="detail"><?= $this->facts($artist ? $this->artist($album) : '', $this->year($album['year'])) ?></span></span><?= $value === '' ? '' : " <span class=\"value\">$value</span>" ?></li>
<?php endforeach ?>
</ol>
