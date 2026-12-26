<?php
/** Blocks of the page of a playlist. $page['playlist'] is CatalogStore::playlist(). */
return [
    'header' => function (array $page): void {
        $playlist = $page['playlist'];
        $kinds = ['smart' => 'kind.smart_playlist', 'web' => 'kind.web_playlist', 'manual' => 'kind.playlist'];
        $cover = $this->playlistImage($playlist); ?>
<section class="card highlight head" aria-labelledby="playlist-h">
<?php if ($cover !== null || $this->editor !== null): ?>
<div class="cvn show"><?= $this->replaceable($cover === null
    ? '<span class="cover nocover small"></span>'
    : "<img class=\"cover small\" src=\"{$this->url($cover)}\" alt=\"{$this->t('alt.playlist', ['name' => $playlist['name']])}\" width=\"300\" height=\"300\">", $playlist['own_image'] !== null) ?></div>
<?php endif ?>
<div class="htext"><p class="kicker"><?= $this->t($kinds[$playlist['kind']]) ?></p>
<h1 id="playlist-h" class="cl2"><?= self::e($playlist['name']) ?></h1>
<?= $playlist['description'] ? '<div class="lead">' . $this->paragraphs($playlist['description']) . '</div>' : '' ?>
<p class="m"><?= $this->facts(
    $playlist['songs'] ? $this->n('units.song', $playlist['songs']) : '',
    $playlist['songs'] ? self::e($this->text->totalLength($playlist['length'])) : '',
    $page['stations'] ? $this->n('units.radio_station', count($page['stations'])) : '',
    $this->pageOf($page['pager'])
) ?></p></div></section>
<?php },

    'listen' => function (array $page): void {
        if ($this->listening !== null && $page['songs']) {
            echo $this->partial('listen', ['isWide' => true, 'player' => $this->partial('queue', [
                'songs' => $page['songs'], 'path' => $page['path'], 'query' => $page['pager']['query'],
            ])]);
        }
    },

    'songs' => function (array $page): void {
        if ($page['songs']) {
            echo $this->songList($page, ['start' => $page['pager']['start'] + 1], 'headings.songs');
        }
        if ($page['stations'] && $page['pager']['number'] === 1): ?>
<section class="card" aria-labelledby="stations-h"><h2 id="stations-h"><?= $this->t('headings.radio_stations') ?></h2>
<?= $this->partial('stations', ['stations' => $page['stations']]) ?>
</section>
<?php endif;
    },
];
