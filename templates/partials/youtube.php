<?php
/**
 * Button that opens the player of YouTube, which the script makes from the template.
 *
 * Nothing is asked of YouTube until it is pressed. Its frame then needs the address of the website, which the pages do not give.
 * The rules of YouTube do not allow a frame under 200 pixels, one that is hidden, or anything over it.
 *
 * @var array<string, mixed> $item song or album
 * @var string $address of the player
 * @var array<string, string> $addresses on YouTube of the songs, by ID (uid)
 */
use MusicLibrary\Render\Services;

$names = ['title' => $item['title'], 'service' => $this->text->t('listen_services.youtube')];
?>
<p class="plays"><button type="button" class="btn primary" value="<?= self::e($address) ?>" title="<?= $this->t('titles.play_song', $names) ?>"><span aria-hidden="true">▶︎</span><?= $this->t('player.play') ?></button></p>
<template><aside class="docked" aria-label="<?= $this->t('player.title', $names) ?>"><iframe loading="lazy"<?= $this->heard(['videos' => json_encode(array_flip(Services::videos($addresses)), JSON_FORCE_OBJECT)]) ?> title="<?= $this->t('player.title', $names) ?>" allow="autoplay; encrypted-media; fullscreen; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin"></iframe><p><span><?= $this->facts('<strong>' . (isset($item['tracks']) ? $this->album($item) : $this->song($item)) . '</strong>', $this->artist($item), $this->external(Services::watch($address), $names['service'], $this->text->t('titles.listen', $names))) ?></span><?= $this->partial('close') ?></p></aside></template>
