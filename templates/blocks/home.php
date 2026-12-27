<?php
/**
 * Blocks of the home page. The other pages can have most of them too: on a page about some songs, which is
 * $page['scope'], they are only about those songs.
 */
use MusicLibrary\Storage\Scope;
use MusicLibrary\Storage\YearStore;

/** @param string $more link to the page about the whole library */
$card = function (array $page, string $id, string $module, string $more, string $content): void { ?>
<section class="card" aria-labelledby="<?= $id ?>"><?= $this->head($id, $this->titleOf($page, $this->text->t("modules.$module.title")), isset($page['scope']) ? '' : $more, $module) ?>
<?= $content ?>
</section>
<?php };

return [
    'header' => function (): void {
        $figures = ['songs' => 'songs/', 'albums' => 'albums/', 'artists' => 'artists/', 'genres' => 'genres/'];
        $totals = $this->catalog->totals(); ?>
<section <?= $this->highlight('hero') ?> aria-labelledby="home-h"><div class="htext"><h1 id="home-h"><?= self::e($this->custom('title')) ?></h1>
<?= $this->custom('tagline') === '' ? '' : '<p class="tagline">' . self::e($this->custom('tagline')) . '</p>' ?>
<?= $this->custom('home_text') === '' ? '' : "<div class=\"lead\">{$this->customHtml('home_text')}</div>" ?>
</div><dl class="figures">
<?php foreach ($figures as $name => $path): ?>
<div class="inner"><dt title="<?= $this->t("figures.{$name}_help") ?>"><?= $this->t("figures.$name") ?></dt><dd><?= $this->link($path, $this->text->number($totals[$name]), $this->text->t("nav_titles.$name")) ?></dd></div>
<?php endforeach ?>
</dl></section>
<?php },

    'recent_added' => function (array $page, array $block) use ($card): void {
        if ($albums = $this->insights->recentlyAdded($block['limit'], $page['scope'] ?? null)) {
            $more = $this->pill('albums/', 'recent', 'titles.more_recent');
            $card($page, 'recent-added', 'recent_added', $more, $this->partial('gallery', ['albums' => $albums]));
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
        echo $this->recentlyPlayed($page, $block);
    },

    'top_albums' => function (array $page, array $block) use ($card): void {
        if ($albums = $this->insights->topAlbums(Scope::all(), $block['limit'])) {
            $more = $this->pill('charts/', 'charts_short', 'titles.more_charts');
            $card($page, 'top-albums', 'top_albums', $more, $this->partial('albums', ['albums' => $albums, 'kind' => 'plays']));
        }
    },

    'top_artists' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->artistBars(isset($page['scope'])
            ? $this->insights->topArtistsOf($page['scope'], $block['limit'])
            : $this->insights->topArtists($block['limit']))) {
            $more = $this->pill('artists/', 'all', 'nav_titles.artists');
            $card($page, 'top-artists', 'top_artists', $more, $this->partial('bars', [
                'rows' => $rows, 'kind' => 'plays', 'ranked' => true,
            ]));
        }
    },

    'top_genres' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->termBars($this->insights->topTerms('genre', $block['limit'], $page['scope'] ?? null, $page['term']['id'] ?? 0))) {
            $more = $this->pill('genres/', 'all', 'nav_titles.genres');
            $card($page, 'top-genres', 'top_genres', $more, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays']));
        }
    },

    'top_countries' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->termBars($this->insights->topTerms('country', $block['limit'], $page['scope'] ?? null))) {
            $more = $this->pill('country/', 'all', 'nav_titles.countries');
            $card($page, 'top-countries', 'top_countries', $more, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays']));
        }
    },

    'listening_year' => function (array $page): void {
        ['year' => $year, 'months' => $months] = $this->insights->listeningYear($page['scope'] ?? null);
        $total = array_sum($months);
        if ($total === 0) {
            return;
        } ?>
<section class="card" aria-labelledby="listening-year"><?= $this->head('listening-year', $this->titleOf($page, $this->text->t('modules.listening_year.title_year', ['year' => $year])), isset($page['scope']) ? '' : $this->pill('stats/', 'stats', 'nav_titles.stats'), 'listening_year') ?>
<p class="m"><?= $this->t('modules.listening_year.total', ['scrobbles' => $this->text->n('units.scrobble', $total)]) ?></p>
<?= $this->partial('months', ['months' => $months]) ?>
</section>
<?php },

    'on_this_day' => function (array $page, array $block) use ($card): void {
        if ($songs = $this->insights->onThisDay($block['limit'], $page['scope'] ?? null)) {
            $intro = $this->t('modules.on_this_day.intro', ['date' => $this->text->dayMonth(time())]);
            $card($page, 'on-this-day', 'on_this_day', '', "<p class=\"m\">$intro</p>"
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

    'decades' => function (array $page): void {
        if ($decades = isset($page['scope']) ? $this->catalog->decadesOf($page['scope']) : $this->catalog->decades()): ?>
<section class="card" aria-labelledby="decades"><?= $this->head('decades', $this->titleOf($page, $this->text->t('headings.by_decade')), isset($page['scope']) ? '' : $this->pill('date/', 'all', 'nav_titles.dates')) ?>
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
        $songs = isset($page['scope']) ? $this->insights->lovedSongs($page['scope'], $block['limit']) : [];
        foreach (isset($page['scope']) ? [] : $this->insights->loved(limit: $block['limit']) as $row) {
            if ($row['song']) {
                $songs[] = ['value' => $row['song']['plays']] + $row['song'];
            }
        }
        if ($songs) {
            $more = $this->pill('loved/', 'loved', 'nav_titles.loved');
            $card($page, 'loved-recent', 'loved_recent', $more, $this->partial('songs', ['songs' => $songs, 'kind' => 'plays']));
        }
    },

    'random_album' => function (array $page) use ($card): void {
        $album = $this->insights->randomAlbum($page['scope'] ?? null);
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
        $card($page, 'random-album', 'random_album', '', (string) ob_get_clean());
    },

    'plays_year' => function (array $page): void {
        if ($years = $this->years->totals($page['scope'] ?? null)): ?>
<section class="card" aria-labelledby="plays-year"><h2 id="plays-year" title="<?= $this->t('modules.stats.charts.listen_year.help') ?>"><?= self::e($this->titleOf($page, $this->text->t('modules.stats.charts.listen_year.title'))) ?></h2>
<?= $this->partial('bars', [
    'rows' => array_map(fn (int $year, int $plays): array => [$this->history($year), $plays], array_keys($years), $years),
    'kind' => 'number',
]) ?>
</section>
<?php endif;
    },

    'half_heard' => function (array $page, array $block): void {
        echo $this->discovery('half_heard', $page, $block);
    },

    'never_heard' => function (array $page, array $block): void {
        echo $this->discovery('never_heard', $page, $block);
    },

    'quiet_artists' => function (array $page, array $block): void {
        echo $this->discovery('quiet_artists', $page, $block);
    },

    'genres_by_year' => function (array $page, array $block) use ($card): void {
        $scope = $page['scope'] ?? null;
        $genres = $this->years->genres($scope);
        $totals = $this->years->known($scope);
        $names = array_column($this->catalog->terms('genre'), null, 'id');
        // On the page of a genre, all the plays are of that genre.
        unset($names[$page['term']['id'] ?? 0]);
        $genres = array_map(static fn (array $year): array => array_intersect_key($year, $names), $genres);
        $rows = [];
        foreach (YearStore::largest($genres, $totals, $block['limit']) as $id) {
            $rows[] = [$this->term($names[$id]), array_map(
                static fn (int $year): float => ($genres[$year][$id] ?? 0) / $totals[$year],
                array_keys($totals)
            )];
        }
        if ($rows && count($totals) > 1) {
            $more = $page['type'] === 'history' ? '' : $this->pill('history/', 'history_years', 'nav_titles.history');
            $card($page, 'genres-by-year', 'genres_by_year', $more, "<p class=\"m\">{$this->t('modules.genres_by_year.intro')}</p>"
                . $this->partial('by-year', ['years' => array_keys($totals), 'rows' => $rows, 'heading' => 'table.genre', 'kind' => 'part']));
        }
    },

    'artists_by_year' => function (array $page, array $block) use ($card): void {
        $scope = $page['scope'] ?? null;
        $artists = $this->years->artists($scope);
        $places = array_map(
            static fn (array $year): array => array_combine(array_keys($year), range(1, count($year))),
            $artists
        );
        $rows = [];
        foreach (YearStore::largest($artists, $this->years->totals($scope), $block['limit']) as $key) {
            $rows[] = [$this->artist($this->years->artist($key)), array_map(
                static fn (array $year): ?int => $year[$key] ?? null,
                array_values($places)
            )];
        }
        if ($rows && count($artists) > 1) {
            $more = $page['type'] === 'history' ? '' : $this->pill('history/', 'history_years', 'nav_titles.history');
            $card($page, 'artists-by-year', 'artists_by_year', $more, "<p class=\"m\">{$this->t('modules.artists_by_year.intro')}</p>"
                . $this->partial('by-year', ['years' => array_keys($artists), 'rows' => $rows, 'heading' => 'table.artist', 'kind' => 'place']));
        }
    },

    'votes' => function (array $page, array $block): void {
        $songs = $this->votes->waiting($this->catalog, $block['limit']);
        if ($songs || $this->takes('votes')): ?>
<section class="card" aria-labelledby="votes-h"><?= $this->head('votes-h', $this->text->t('modules.votes.title'), $this->pill('votes/', 'vote', 'nav_titles.votes'), 'votes') ?>
<?= $songs ? $this->partial('votes', ['songs' => $songs, 'isRanked' => true]) : '<p class="m">' . $this->t('votes.none') . '</p>' ?>
</section>
<?php endif;
    },

    'last_played' => function (array $page): void {
        if ($song = $this->insights->lastPlayed(self::scope($page))): ?>
<section class="card np" aria-labelledby="last-played"><?= $this->thumbnail($this->images->cover($song['album_path'])) ?>
<div class="main"><h2 class="kicker" id="last-played"><?= $this->t('nowplaying.last') ?></h2>
<p class="t"><?= $this->song($song) ?></p>
<p class="s"><?= $this->facts($this->artist($song), $this->album($song)) ?></p>
<p class="np-when m"><?= $this->time($song['value'], true) ?></p></div></section>
<?php endif;
    },
];
