<?php
/** Blocks of the home page. */
use MusicLibrary\Storage\Scope;

$card = function (string $id, string $module, string $more, string $content): void { ?>
<section class="card" aria-labelledby="<?= $id ?>"><?= $this->head($id, $this->text->t("modules.$module.title"), $more, $module) ?>
<?= $content ?>
</section>
<?php };

return [
    'header' => function (): void {
        $figures = ['songs' => 'songs/', 'albums' => 'albums/', 'artists' => 'artists/', 'genres' => 'genres/'];
        $totals = $this->catalog->totals(); ?>
<section class="card highlight hero" aria-labelledby="home-h"><div class="htext"><h1 id="home-h"><?= self::e($this->custom('title')) ?></h1>
<?= $this->custom('tagline') === '' ? '' : '<p class="tagline">' . self::e($this->custom('tagline')) . '</p>' ?>
<?= $this->custom('home_text') === '' ? '' : "<div class=\"lead\">{$this->customHtml('home_text')}</div>" ?>
</div><dl class="figures">
<?php foreach ($figures as $name => $path): ?>
<div class="inner"><dt title="<?= $this->t("figures.{$name}_help") ?>"><?= $this->t("figures.$name") ?></dt><dd><?= $this->link($path, $this->text->number($totals[$name]), $this->text->t("nav_titles.$name")) ?></dd></div>
<?php endforeach ?>
</dl></section>
<?php },

    'recent_added' => function (array $page, array $block) use ($card): void {
        if ($albums = $this->insights->recentlyAdded($block['limit'])) {
            $more = $this->pill('albums/', 'recent', 'titles.more_recent');
            $card('recent-added', 'recent_added', $more, $this->partial('gallery', ['albums' => $albums]));
        }
    },

    'top_songs' => function (array $page, array $block): void {
        $periods = $this->insights->charts($block['limit'])['periods'] ?? [];
        if ($periods): ?>
<section class="card" aria-labelledby="top-songs"><?= $this->head('top-songs', $this->text->t('modules.charts.home_title'), $this->pill('charts/', 'charts', 'titles.more_charts'), 'charts') ?>
<div class="tabs">
<?php foreach (array_keys($periods) as $period): ?>
<input type="radio" name="period" id="tab-<?= $period ?>" class="vh"<?= $period === 'all' ? ' checked' : '' ?>>
<?php endforeach ?>
<div class="seg tablist">
<?php foreach (array_keys($periods) as $period): ?>
<label for="tab-<?= $period ?>" title="<?= $this->t("periods_help.$period") ?>"><?= $this->t("periods.$period") ?></label>
<?php endforeach ?>
</div>
<?php foreach ($periods as $period => $chart): ?>
<div class="panel panel-<?= $period ?>"><?= $chart['songs']
    ? $this->partial('songs', ['songs' => $chart['songs'], 'kind' => 'plays', 'ranked' => true])
    : '<p class="m">' . $this->t('modules.charts.empty') . '</p>' ?></div>
<?php endforeach ?>
</div></section>
<?php endif;
    },

    'recent_played' => function (array $page, array $block): void {
        echo $this->recentlyPlayed($block);
    },

    'top_albums' => function (array $page, array $block) use ($card): void {
        if ($albums = $this->insights->topAlbums(Scope::all(), $block['limit'])) {
            $more = $this->pill('charts/', 'charts_short', 'titles.more_charts');
            $card('top-albums', 'top_albums', $more, $this->partial('albums', ['albums' => $albums, 'kind' => 'plays']));
        }
    },

    'top_artists' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->artistBars($this->insights->topArtists($block['limit']))) {
            $more = $this->pill('artists/', 'all', 'nav_titles.artists');
            $card('top-artists', 'top_artists', $more, $this->partial('bars', [
                'rows' => $rows, 'kind' => 'plays', 'ranked' => true,
            ]));
        }
    },

    'top_genres' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->termBars($this->insights->topTerms('genre', $block['limit']))) {
            $more = $this->pill('genres/', 'all', 'nav_titles.genres');
            $card('top-genres', 'top_genres', $more, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays']));
        }
    },

    'top_countries' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->termBars($this->insights->topTerms('country', $block['limit']))) {
            $more = $this->pill('country/', 'all', 'nav_titles.countries');
            $card('top-countries', 'top_countries', $more, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays']));
        }
    },

    'listening_year' => function (): void {
        ['year' => $year, 'months' => $months] = $this->insights->listeningYear();
        $total = array_sum($months);
        if ($total === 0) {
            return;
        } ?>
<section class="card" aria-labelledby="year-h"><?= $this->head('year-h', $this->text->t('modules.listening_year.title_year', ['year' => $year]), $this->pill('stats/', 'stats', 'nav_titles.stats'), 'listening_year') ?>
<p class="m"><?= $this->t('modules.listening_year.total', ['scrobbles' => $this->text->n('units.scrobble', $total)]) ?></p>
<ol class="months">
<?php foreach ($months as $month => $plays): ?>
<?php $label = $this->n('units.scrobble', $plays) ?>
<li title="<?= $label ?>"><span class="col"><span style="height:<?= round(100 * $plays / max($months), 1) ?>%"></span></span><span class="mon"><?= self::e($this->text->month($month, false)) ?></span><span class="vh"><?= $label ?></span>
<?php endforeach ?>
</ol></section>
<?php },

    'on_this_day' => function (array $page, array $block) use ($card): void {
        if ($songs = $this->insights->onThisDay($block['limit'])) {
            $intro = $this->t('modules.on_this_day.intro', ['date' => $this->text->dayMonth(time())]);
            $card('on-this-day', 'on_this_day', '', "<p class=\"m\">$intro</p>"
                . $this->partial('songs', ['songs' => $songs, 'kind' => 'year']));
        }
    },

    'rediscover' => function (array $page, array $block): void {
        if ($albums = $this->insights->rediscover($block['limit'])): ?>
<section class="card highlight" aria-labelledby="rediscover"><?= $this->head('rediscover', $this->text->t('modules.rediscover.title'), '', 'rediscover') ?>
<p class="m"><?= $this->t('modules.rediscover.intro') ?></p>
<?= $this->partial('gallery', ['albums' => $albums]) ?>
</section>
<?php endif;
    },

    'decades' => function (): void {
        if ($decades = $this->catalog->decades()): ?>
<section class="card" aria-labelledby="decades"><?= $this->head('decades', $this->text->t('headings.by_decade'), $this->pill('date/', 'all', 'nav_titles.dates')) ?>
<ul class="pills">
<?php foreach (array_keys($decades) as $decade): ?>
<li><?= $this->decade($decade) ?>

<?php endforeach ?>
</ul></section>
<?php endif;
    },

    'radios' => function (array $page, array $block): void {
        if ($stations = $this->catalog->stations()):
            $all = $this->text->t('more.all_n', ['n' => count($stations)]);
            $more = $this->link('radio/', $all, $this->text->t('nav_titles.radios'), ' class="pill"'); ?>
<section class="card" aria-labelledby="radios"><?= $this->head('radios', $this->text->t('nav.radios'), $more, 'radios') ?>
<?= $this->partial('stations', ['stations' => array_slice($stations, 0, $block['limit'])]) ?>
</section>
<?php endif;
    },

    'loved_recent' => function (array $page, array $block) use ($card): void {
        $songs = [];
        foreach ($this->insights->loved(limit: $block['limit']) as $row) {
            if ($row['song']) {
                $songs[] = ['value' => $row['song']['plays']] + $row['song'];
            }
        }
        if ($songs) {
            $more = $this->pill('loved/', 'loved', 'nav_titles.loved');
            $card('loved-recent', 'loved_recent', $more, $this->partial('songs', ['songs' => $songs, 'kind' => 'plays']));
        }
    },

    'random_album' => function () use ($card): void {
        $album = $this->insights->randomAlbum();
        $cover = $album ? $this->images->largeCover($album['path']) : null;
        if ($cover === null) {
            return;
        }
        $terms = $this->catalog->albumGenres($album['id'], 3);
        ob_start(); ?>
<div class="pick"><a href="<?= $this->url($album['path']) ?>" title="<?= self::e($album['title']) ?>"><img class="cov" src="<?= $this->url($cover) ?>" alt="<?= $this->t('alt.cover', ['title' => $album['title']]) ?>" width="300" height="300" loading="lazy" decoding="async"></a>
<div><p class="t cl2"><?= $this->album($album) ?></p><p class="s"><?= $this->facts($this->artist($album), $this->year($album['year'])) ?></p>
<p class="chips"><?= $this->terms($terms) ?></p></div></div>
<?php
        $card('random-album', 'random_album', '', (string) ob_get_clean());
    },
];
