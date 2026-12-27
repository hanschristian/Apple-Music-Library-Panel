<?php
/**
 * Buttons that open the player of YouTube, which the script makes from the template.
 *
 * Nothing is asked of YouTube until one is pressed. Its frame then needs the address of the website, which the pages do not give.
 * The rules of YouTube do not allow a frame under 200 pixels, one that is hidden, or anything over it.
 *
 * @var array<string, mixed> $song
 * @var array{youtube?: string, clip?: string} $players
 */
$names = ['title' => $song['title'], 'service' => $this->text->t('listen_services.youtube')];
?>
<p class="plays">
<?php if (isset($players['youtube'])): ?>
<button type="button" class="btn primary" value="<?= self::e($players['youtube']) ?>" title="<?= $this->t('titles.play_song', $names) ?>"><span aria-hidden="true">▶︎</span><?= $this->t('player.play') ?></button>
<?php endif ?>
<?php if (isset($players['clip'])): ?>
<button type="button" class="btn secondary" name="clip" value="<?= self::e($players['clip']) ?>" title="<?= $this->t('titles.play_clip', $names) ?>"><?= $this->t('player.clip') ?></button>
<?php endif ?>
</p>
<template><aside id="player" aria-label="<?= $this->t('player.title', $names) ?>"><iframe title="<?= $this->t('player.title', $names) ?>" allow="autoplay; encrypted-media; fullscreen; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin"></iframe><p><span><?= $this->facts('<strong>' . $this->song($song) . '</strong>', $this->artist($song)) ?></span><?= $this->partial('close') ?></p></aside></template>
