<?php
/** @var list<array<string, mixed>> $stations */
?>
<ul class="stations">
<?php foreach ($stations as $station): ?>
<li class="inner" data-station><?= $this->thumbnail($this->stationLogo($station)) ?> <span class="main"><a class="title" href="<?= $this->url($station['path']) ?>" title="<?= self::e($station['name']) ?>"><?= self::e($station['name']) ?></a><?= $station['loved'] ? $this->heart() : '' ?> <span class="detail"><?= $this->facts(
    $this->terms($this->stationGenres($station), ' · '),
    implode(', ', array_filter([
        self::e($station['city']),
        $station['country'] ? $this->term($this->catalog->termNamed('country', $station['country'])) : '',
    ]))
) ?></span><?= ($heard = $this->heardOf($station)) === '' ? '' : " <span class=\"detail\">$heard</span>" ?></span> <span class="value"><?= $this->partial('player', ['station' => $station]) ?></span></li>
<?php endforeach ?>
</ul>
