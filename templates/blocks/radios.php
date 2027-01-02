<?php
/** Blocks of the list of radio stations. */
use MusicLibrary\I18n\Cities;
use MusicLibrary\Render\App;
use MusicLibrary\Render\StationMap;
use MusicLibrary\Sync\Terms;
use MusicLibrary\Sync\Text;

return [
    'header' => function (array $page): void {
        $stations = $this->catalog->stations();
        $sum = static fn (string $column): int => array_sum(array_column($stations, $column));
        echo $this->partial('header', ['title' => $page['name'], 'facts' => $this->facts(
            $this->n('units.radio_station', count($stations)),
            $this->heardOf(['play_count' => $sum('play_count'), 'listened' => $sum('listened')])
        )]);
    },

    'map' => function (array $page): void {
        $map = new StationMap($this->catalog->stations(), new Cities());
        if (!$map->cities) {
            return;
        }
        $continents = $map->continents();
        $chosen = in_array($page['continent'] ?? null, $continents, true) ? $page['continent'] : null;
        $view = $map->view($chosen);
        $name = fn (array $city): string => implode(', ', array_filter([$city['city'], $this->text->term('country', (string) $city['country'])]));
        $names = static fn (array $city): string => implode(', ', array_column($city['stations'], 'name')); ?>
<section class="card map" id="map" aria-labelledby="map-h"><?= $this->head('map-h', $this->text->t('modules.radio_map.title'), null, 'radio_map') ?>
<?php if ($continents): ?>
<nav aria-label="<?= $this->t('radio_map.parts') ?>"><ul class="seg">
<?php foreach ([null, ...$continents] as $continent): ?>
<?php $text = $this->text->t($continent === null ? 'radio_map.all' : "continents.$continent") ?>
<li><?= $this->link('radio/' . ($continent === null ? '' : "?map=$continent") . '#map', $text, $this->text->t('radio_map.part_title', ['name' => $text]), $continent === $chosen ? ' aria-current="true"' : '') ?></li>
<?php endforeach ?>
</ul></nav>
<?php endif ?>
<div class="world"><svg viewBox="<?= implode(' ', $view) ?>" role="group" aria-labelledby="map-h"><use href="<?= $this->url('map.svg?' . App::VERSION) ?>#land"/>
<?php foreach ($map->cities as $n => $city): ?>
<a href="<?= count($city['stations']) > 1 ? '#city-' . $n + 1 : $this->url($city['stations'][0]['path']) ?>"><title><?= self::e("{$name($city)}: {$names($city)}") ?></title><path d="M<?= "$city[x] $city[y]" ?>h.1"/></a>
<?php endforeach ?>
</svg>
<?php foreach ($map->cities as $n => $city): ?>
<?php if (count($city['stations']) > 1): ?>
<div id="city-<?= $n + 1 ?>" class="inner"><h3><?= self::e($name($city)) ?></h3><ul>
<?php foreach ($city['stations'] as $station): ?>
<li><?= $this->link($station['path'], $station['name'], $this->text->t('titles.radio')) ?></li>
<?php endforeach ?>
</ul><a class="btn minor" href="#map" title="<?= $this->t('radio_map.close_title') ?>"><?= $this->t('radio_map.close') ?></a></div>
<?php endif ?>
<?php endforeach ?>
</div>
<p class="note"><?= strtr($this->t('radio_map.credit'), [
    '{map}' => $this->external('https://www.naturalearthdata.com/', 'Natural Earth', $this->text->t('radio_map.map_title')),
    '{cities}' => $this->external('https://www.geonames.org/', 'GeoNames', $this->text->t('radio_map.cities_title')),
    '{license}' => $this->external('https://creativecommons.org/licenses/by/4.0/', 'CC BY 4.0', $this->text->t('radio_map.license_title')),
]) ?></p>
</section>
<?php },

    'genre' => function (array $page, array $block): void {
        $genre = $this->radioGenres()[$block['block']] ?? null;
        if ($genre === null) {
            return;
        }
        $isOf = static fn (array $s): bool => in_array(Text::fold($genre), array_map(Text::fold(...), Terms::values($s['genre'])), true);
        $path = $this->catalog->termNamed('genre', $genre)['path']; ?>
<section class="card" aria-labelledby="<?= $block['block'] ?>-h"><?= $this->head("{$block['block']}-h", $genre, $path === null ? null : [$path, $this->text->t('titles.genre')]) ?>
<?= $this->stationList($page, $block, $isOf) ?>
</section>
<?php },

    'stations' => function (array $page, array $block): void { ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>"><?= $this->stationList($page, $block) ?></section>
<?php },
];
