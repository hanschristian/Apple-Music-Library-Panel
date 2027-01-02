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
    ? '<li><a class="pill" rel="' . ($to < $place ? 'prev' : 'next') . '" href="' . $this->url($path)
        . self::e(($query ?? '') === '' ? '?' : "$query&") . 'play=' . $to + 1 . '" title="'
        . $this->t('titles.play', ['title' => $songs[$to]['title'], 'artist' => $songs[$to]['artist']]) . '">' . $this->t($text) . '</a></li>'
    : '';
if ($song === null) {
    return;
}
?>
<div class="queue">
<?php if ($this->listening !== 'on'): ?>
<p class="note"><?= $this->t("listen.$this->listening") ?></p>
<?php else: ?>
<p<?= count($songs) > 1 ? '' : ' class="only"' ?>><span><?= count($songs) > 1 ? '<span class="note">' . $this->t('listen.place', ['n' => $place + 1, 'total' => count($songs)]) . '</span> ' : '' ?><?= $this->facts('<strong>' . $this->song($song) . '</strong>', $this->artist($song)) ?></span><?= $this->partial('close') ?></p>
<audio controls preload="none" src="<?= $address($song) ?>"<?= isset($songs[$place + 1]) ? ' data-next="' . $address($songs[$place + 1]) . '"' : '' ?><?= $this->heard(['song' => $song['uid']]) ?> aria-label="<?= $this->t('titles.play', ['title' => $song['title'], 'artist' => $song['artist']]) ?>"></audio>
<p class="note" role="status"></p>
<?= $this->partial('heard', ['what' => ['song' => $song['uid']], 'path' => $path]) ?>
<?php if (count($songs) > 1): ?>
<ul class="pills"><?= $link($place - 1, 'listen.previous') ?><?= $link($place + 1, 'listen.next') ?></ul>
<?php endif ?>
<?php endif ?>
</div>
