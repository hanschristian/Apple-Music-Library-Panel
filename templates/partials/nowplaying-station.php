<?php
/**
 * The radio station that plays now or the last thing that did. MusicLibrary\Render\NowPlaying keeps it out of the cache.
 *
 * @var array<string, mixed> $station
 * @var string $onAir what the station says that it plays, or nothing
 * @var int $time
 * @var bool $live
 */
$country = (string) $station['country'];
?>
<section class="card np" data-nowplaying<?= $live ? '="live"' : '' ?> aria-labelledby="np-h"><?= $this->thumbnail($this->stationLogo($station)) ?>
<div class="main"><p class="kicker" id="np-h"><?= $live ? '<span class="eq" aria-hidden="true"><i></i><i></i><i></i></span>' : '' ?><?= $this->t($live ? 'nowplaying.label' : 'nowplaying.last') ?></p>
<?= $this->link($station['path'], $station['name'], null, ' class="t"') ?>

<?php if ($onAir !== ''): ?>
<p class="s"><?= self::e($onAir) ?></p>
<?php endif ?>
<p class="s"><?= $this->facts(
    $country === '' ? '' : $this->term($this->catalog->termNamed('country', $country)),
    $this->terms($this->stationGenres($station), ' · ')
) ?></p>
<?php if ((string) $station['description'] !== ''): ?>
<p class="np-about m"><?= $this->abbr($station['description']) ?></p>
<?php endif ?>
<p class="np-when m"><?= $this->time($time, true) ?></p></div>
<?= $this->pill('radio/', 'radios', 'nav_titles.radios') ?></section>
