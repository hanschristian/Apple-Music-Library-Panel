<?php
/**
 * Player of the songs of the Mac, for who can listen to them.
 *
 * @var list<array<string, mixed>> $songs
 * @var string $path of the page
 * @var string $query of the page, such as ?sort=title-asc
 */
$songs = array_values(array_filter($songs, static fn (array $song): bool => $song['path'] !== null));
$place = min($this->play ?? 1, count($songs)) - 1;
$song = $songs[$place] ?? null;
$address = fn (array $song): string => $this->url('audio/' . $song['uid']);
$link = fn (int $to, string $text): string => isset($songs[$to])
    ? '<a class="pill" rel="' . ($to < $place ? 'prev' : 'next') . '" href="' . $this->url($path)
        . self::e(($query ?? '') === '' ? '?' : "$query&") . 'play=' . $to + 1 . '" title="'
        . $this->t('titles.play', ['title' => $songs[$to]['title'], 'artist' => $songs[$to]['artist']]) . '">' . $this->t($text) . '</a>'
    : '';
if ($song === null) {
    return;
}
?>
<div class="queue">
<?php if ($this->listening !== 'on'): ?>
<p class="m"><?= $this->t("listen.$this->listening") ?></p>
<?php else: ?>
<p<?= count($songs) > 1 ? '' : ' class="only"' ?>><span><?= count($songs) > 1 ? '<span class="m">' . $this->t('listen.place', ['n' => $place + 1, 'total' => count($songs)]) . '</span> ' : '' ?><?= $this->facts('<strong>' . $this->song($song) . '</strong>', $this->artist($song)) ?></span><?= $this->partial('close') ?></p>
<audio controls preload="none" src="<?= $address($song) ?>"<?= $this->play === null ? '' : ' autoplay' ?><?= isset($songs[$place + 1]) ? ' data-next="' . $address($songs[$place + 1]) . '"' : '' ?> aria-label="<?= $this->t('titles.play', ['title' => $song['title'], 'artist' => $song['artist']]) ?>"></audio>
<p class="m" role="status"></p>
<?php if (count($songs) > 1): ?>
<p class="pills"><?= $link($place - 1, 'listen.previous') ?><?= $link($place + 1, 'listen.next') ?></p>
<?php endif ?>
<?php endif ?>
</div>
