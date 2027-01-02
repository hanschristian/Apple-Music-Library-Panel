<?php
/** Blocks of the page of a radio station. $page['station'] is CatalogStore::station(). */
return [
    'header' => function (array $page): void {
        $station = $page['station'];
        $avatar = $this->stationLogo($station);
        $terms = $this->stationGenres($station);
        foreach (['language', 'country'] as $kind) {
            if ($station[$kind]) {
                $terms[] = $this->catalog->termNamed($kind, $station[$kind]);
            }
        } ?>
<section <?= $this->highlight() ?> aria-labelledby="page-h" data-station>
<?php if ($avatar !== null || $this->editor !== null): ?>
<div class="art-head always"><?= $this->replaceable($avatar === null
    ? '<span class="cover nocover"></span>'
    : "<img class=\"cover\" src=\"{$this->image($avatar)}\" alt=\"{$this->t('alt.station_logo', ['name' => $station['name']])}\" width=\"300\" height=\"300\">", $station['own_image'] !== null) ?></div>
<?php endif ?>
<div class="htext"><p class="kicker"><?= $this->t('kind.radio_station') ?></p><h1 id="page-h" class="long-title title"><?= self::e($station['name']) ?><?= $station['loved'] ? $this->heart() : '' ?></h1>
<?= $station['description'] ? '<p class="lead">' . self::e($station['description']) . '</p>' : '' ?>
<?= $terms ? "<p class=\"chips\">{$this->terms($terms)}</p>" : '' ?>
<?php if ($this->heardToken !== ''): $love = $station['loved'] ? 'unlove' : 'love' ?>
<form method="post" action="<?= $this->url('admin/edit/') ?>" data-live><?php foreach (['token' => $this->heardToken, 'action' => 'love', 'page' => $station['path'], 'view' => '1'] as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= self::e($value) ?>"><?php endforeach ?><button type="submit" class="btn minor" name="do" value="<?= $love ?>" title="<?= $this->t("titles.$love") ?>"><?= $this->t("radio.$love") ?></button></form>
<?php endif ?>
<div class="player">
<?php if ($this->isPlayable($station)): ?>
<p class="only"><span><strong><?= $this->link($station['path'], $station['name'], $this->text->t('titles.radio')) ?></strong></span><?= $this->partial('close') ?></p>
<?php endif ?>
<?= $this->partial('player', ['station' => $station]) ?>
<p class="note" role="status"></p>
<?= $this->partial('heard', ['what' => ['station' => $station['uid']], 'path' => $station['path']]) ?></div></div></section>
<?php },

    'details' => function (array $page): void {
        $station = $page['station'];
        $website = (string) $station['website'];
        $note = str_starts_with($station['stream'], 'https://') ? '' : ' <span class="note">' . $this->t('radio.http_note') . '</span>';
        $since = $this->catalog->stationsSince();
        $listened = !$station['listened'] ? '' : $this->t('radio.listened_since', [
            'time' => $this->text->totalLength($station['listened']), 'date' => $this->text->date($since),
        ]); ?>
<section class="card" aria-labelledby="details-h"><h2 id="details-h" class="label"><?= $this->t('headings.details') ?></h2><dl class="meta">
<?= $this->fact('station_plays', $station['play_count'] ? $this->number($station['play_count']) : '') ?>
<?= $this->fact('station_time', $listened) ?>
<?= $this->fact('station_last', $station['last_played_at'] ? self::e($this->text->date($station['last_played_at'])) : '') ?>
<?= $this->fact('city', self::e($station['city'])) ?>
<?= $this->fact('website', $website === '' ? '' : $this->external($website, self::siteName($website), $this->text->t('titles.website'))) ?>
<?= $this->fact('stream', $this->external($station['stream'], $this->text->t('radio.open_stream'), $this->text->t('titles.stream')) . $note) ?>
</dl></section>
<?php },
];
