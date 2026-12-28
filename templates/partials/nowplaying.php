<?php
/**
 * The song that plays now or the last one. MusicLibrary\Render\NowPlaying keeps it out of the page cache.
 *
 * @var array<string, mixed>|null $song
 * @var int $time
 * @var bool $live
 */
if ($song === null) {
    echo '<div data-nowplaying hidden></div>';
    return;
}
$user = (string) ($this->settings['site.lastfm_user'] ?? '');
$label = $live ? $this->text->t('nowplaying.label') : $this->text->t('nowplaying.last');
?>
<section class="card np" data-nowplaying<?= $live ? '="live"' : '' ?> aria-labelledby="np-h"><?= $this->thumbnail($song['album_path'] === null ? null : $this->images->cover($song['album_path']), 0) ?>
<div class="main"><h2 class="kicker" id="np-h"><?= $live ? '<span class="eq" aria-hidden="true"><i></i><i></i><i></i></span>' : '' ?><?= $this->link('recent/', $label, $this->text->t('nav_titles.recent')) ?></h2>
<?= $this->link($song['path'], $song['title'], null, ' class="t"') ?>

<p class="s"><?= $this->facts($this->artist($song), $song['album'] === '' ? '' : $this->album($song)) ?></p>
<p class="np-when m"><?= $this->facts(
    $this->time($time, true),
    $live && $user !== '' ? $this->external('https://www.last.fm/user/' . rawurlencode($user), 'Last.fm', $this->text->t('nowplaying.link_title')) : ''
) ?></p></div></section>
