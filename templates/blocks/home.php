<?php
/**
 * Blocks of the home page. The other pages can have most of them too: on a page about some songs, which is
 * $page['scope'], they are only about those songs.
 */
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\Scope;
use MusicLibrary\Storage\YearStore;

/** @param array{string, string}|null $more page about the whole library, from View::more() */
$card = function (array $page, string $id, string $module, ?array $more, string $content): void { ?>
<section class="card" aria-labelledby="<?= $id ?>"><?= $this->head($id, $this->titleOf($page, $this->text->t("modules.$module.title")), isset($page['scope']) ? null : $more, $module) ?>
<?= $content ?>
</section>
<?php };

/** Artists or genres by their last play. */
$last = function (array $page, string $list, array $rows, array $block): void {
    if ($rows): ?>
<section class="card" aria-labelledby="<?= $list ?>"><?= $this->head($list, $this->titleOf($page, $this->text->t("blocks.$list", ['n' => $block['limit']])), null, $list) ?>
<?= $this->crossForm($page, $this->partial('bars', ['rows' => $rows, 'kind' => 'ago', 'ranked' => false])) ?>
</section>
<?php endif;
};

/**
 * Table with the place of each artist or album among the most played ones of every year.
 *
 * @param array<int, array<int|string, int>> $plays of each one by year, the most played first
 * @param callable(list<int|string>): list<string> $names HTML of their names
 */
$places = function (array $page, array $block, string $list, string $heading, array $plays, callable $names) use ($card): void {
    $ids = YearStore::largest($plays, $this->years->totals($page['scope'] ?? null), $block['limit']);
    if (!$ids || count($plays) < 2) {
        return;
    }
    $places = array_map(static fn (array $year): array => array_combine(array_keys($year), range(1, count($year))), $plays);
    $rows = array_map(static fn (int|string $id, string $name): array => [$name, array_map(
        static fn (array $year): ?int => $year[$id] ?? null,
        array_values($places)
    )], $ids, $names($ids));
    $more = $page['type'] === 'stats' ? null : $this->more('stats/', 'nav_titles.stats');
    $card($page, strtr($list, '_', '-'), $list, $more, "<p class=\"note\">{$this->t("modules.$list.intro")}</p>"
        . $this->crossForm($page, $this->partial('by-year', [
            'page' => $page, 'years' => array_keys($plays), 'rows' => $rows, 'heading' => $heading, 'kind' => 'place',
            'caption' => $this->text->t("modules.$list.title"),
        ])));
};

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
            $more = $this->more('albums/', 'titles.more_recent');
            $albums = array_map(static fn (array $a): array => $a + ['value' => $a['added_at']], $albums);
            $card($page, 'recent-added', 'recent_added', $more, $this->albumsAs($block['view'], $albums, $block['view'] === 'list' ? 'ago' : null));
        }
    },

    'recent_played' => function (array $page, array $block): void {
        echo $this->recentlyPlayed($page, $block);
    },

    'top_artists' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->artistBars(isset($page['scope'])
            ? $this->insights->topArtistsOf($page['scope'], $block['limit'])
            : $this->insights->topArtists($block['limit']), $page)) {
            $more = $this->more('artists/', 'nav_titles.artists');
            $card($page, 'top-artists', 'top_artists', $more, $this->crossForm($page, $this->partial('bars', [
                'rows' => $rows, 'kind' => 'plays', 'ranked' => true,
            ])));
        }
    },

    'last_artists' => function (array $page, array $block) use ($last): void {
        $last($page, 'last_artists', $this->artistBars($this->insights->lastArtists($block['limit'], $page['scope'] ?? null), $page), $block);
    },

    'last_genres' => function (array $page, array $block) use ($last): void {
        $last($page, 'last_genres', $this->termBars($this->insights->lastTerms('genre', $block['limit'], $page['scope'] ?? null, self::shared($page)), $page), $block);
    },

    'top_genres' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->termBars($this->insights->topTerms('genre', $block['limit'], $page['scope'] ?? null, self::shared($page)), $page)) {
            $more = $this->more('genres/', 'nav_titles.genres');
            $card($page, 'top-genres', 'top_genres', $more, $this->crossForm($page, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays'])));
        }
    },

    'top_countries' => function (array $page, array $block) use ($card): void {
        if ($rows = $this->termBars($this->insights->topTerms('country', $block['limit'], $page['scope'] ?? null), $page)) {
            $more = $this->more('country/', 'nav_titles.countries');
            $card($page, 'top-countries', 'top_countries', $more, $this->crossForm($page, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays'])));
        }
    },

    'listening_year' => function (array $page): void {
        ['year' => $year, 'months' => $months] = $this->insights->listeningYear($page['scope'] ?? null);
        $total = array_sum($months);
        if ($total === 0) {
            return;
        } ?>
<section class="card" aria-labelledby="listening-year"><?= $this->head('listening-year', $this->titleOf($page, $this->text->t('modules.listening_year.title_year', ['year' => $year])), isset($page['scope']) ? null : $this->more('stats/', 'nav_titles.stats'), 'listening_year') ?>
<p class="note"><?= $this->t('modules.listening_year.total', ['scrobbles' => $this->text->n('units.scrobble', $total)]) ?></p>
<?= $this->partial('months', ['months' => $months]) ?>
</section>
<?php },

    'on_this_day' => function (array $page, array $block) use ($card): void {
        if ($songs = $this->insights->onThisDay($block['limit'], $page['scope'] ?? null)) {
            $intro = $this->t('modules.on_this_day.intro', ['date' => $this->text->dayMonth(time())]);
            $card($page, 'on-this-day', 'on_this_day', null, "<p class=\"note\">$intro</p>"
                . $this->partial('songs', ['songs' => $songs, 'kind' => 'year']));
        }
    },

    'rediscover' => function (array $page, array $block): void {
        if ($albums = $this->insights->rediscover($block['limit'], $page['scope'] ?? null)): ?>
<section class="card highlight" aria-labelledby="rediscover"><?= $this->head('rediscover', $this->titleOf($page, $this->text->t('modules.rediscover.title')), null, 'rediscover') ?>
<p class="note"><?= $this->t('modules.rediscover.intro') ?></p>
<?= $this->albumsAs($block['view'], $albums) ?>
</section>
<?php endif;
    },

    'decades' => function (array $page): void {
        if ($decades = isset($page['scope']) ? $this->catalog->decadesOf($page['scope']) : $this->catalog->decades()): ?>
<section class="card" aria-labelledby="decades"><?= $this->head('decades', $this->titleOf($page, $this->text->t('headings.by_decade')), isset($page['scope']) ? null : $this->more('date/', 'nav_titles.dates')) ?>
<?php ob_start() ?>
<ul class="pills">
<?php foreach (array_keys($decades) as $decade): ?>
<li><?= $this->cross($page, ['kind' => 'decade', 'name' => $decade, 'path' => "date/$decade/"]) ?></li>
<?php endforeach ?>
</ul>
<?= $this->crossForm($page, (string) ob_get_clean()) ?>
</section>
<?php endif;
    },

    'radios' => function (array $page, array $block): void {
        if ($stations = $this->stationList($page, $block)): ?>
<section class="card" aria-labelledby="radios"><?= $this->head('radios', $this->text->t('nav.radios'), $this->more('radio/', 'nav_titles.radios'), 'radios') ?>
<?= $stations ?>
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
            $more = $this->more('loved/', 'nav_titles.loved');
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
<div class="pick"><a href="<?= $this->url($album['path']) ?>" title="<?= self::e($album['title']) ?>"><img class="thumbnail" src="<?= $this->image($cover) ?>" alt="<?= $this->t('alt.cover', ['title' => $album['title']]) ?>" width="300" height="300" loading="lazy" decoding="async"></a>
<div><p class="title long-title"><?= $this->album($album) ?></p><p class="detail"><?= $this->facts($this->artist($album), $this->year($album['year'])) ?></p>
<p class="chips"><?= $this->terms($terms) ?></p></div></div>
<?php
        $card($page, 'random-album', 'random_album', null, (string) ob_get_clean());
    },

    'plays_year' => function (array $page): void {
        $years = $this->years->totals($page['scope'] ?? null);
        // When only the plays of a year count, there is nothing to compare.
        if ($years && !isset($page['scope']->span)): ?>
<section class="card" aria-labelledby="plays-year"><h2 id="plays-year" title="<?= $this->t('modules.stats.charts.listen_year.help') ?>"><?= self::e($this->titleOf($page, $this->text->t('modules.stats.charts.listen_year.title'))) ?></h2>
<?= $this->crossForm($page, $this->partial('bars', [
    'rows' => array_map(fn (int $year, int $plays): array => [$this->crossHeard($page, $year), $plays], array_keys($years), $years),
    'kind' => 'number',
])) ?>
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
        $names = array_diff_key($names, array_flip(self::shared($page)));
        $genres = array_map(static fn (array $year): array => array_intersect_key($year, $names), $genres);
        $rows = [];
        foreach (YearStore::largest($genres, $totals, $block['limit']) as $id) {
            $rows[] = [$this->cross($page, $names[$id]), array_map(
                static fn (int $year): float => ($genres[$year][$id] ?? 0) / $totals[$year],
                array_keys($totals)
            )];
        }
        if ($rows && count($totals) > 1) {
            $more = $page['type'] === 'stats' ? null : $this->more('stats/', 'nav_titles.stats');
            $card($page, 'genres-by-year', 'genres_by_year', $more, "<p class=\"note\">{$this->t('modules.genres_by_year.intro')}</p>"
                . $this->crossForm($page, $this->partial('by-year', ['page' => $page, 'years' => array_keys($totals), 'rows' => $rows, 'heading' => 'table.genre', 'kind' => 'part',
                    'caption' => $this->text->t('modules.genres_by_year.title')])));
        }
    },

    'artists_by_year' => function (array $page, array $block) use ($places): void {
        $artists = $this->years->artists($page['scope'] ?? null);
        $places($page, $block, 'artists_by_year', 'table.artist', $artists, fn (array $keys): array => array_map(
            fn (int|string $key): string => $this->crossArtist($page, $this->years->artist($key)),
            $keys
        ));
    },

    'albums_by_year' => function (array $page, array $block) use ($places): void {
        $plays = $this->years->albums($page['scope'] ?? null);
        $places($page, $block, 'albums_by_year', 'table.album', $plays, function (array $ids): array {
            $albums = $this->catalog->albumsById($ids);
            return array_map(fn (int $id): string => isset($albums[$id])
                ? "{$this->album($albums[$id])} <span class=\"note\">{$this->artist($albums[$id])}</span>" : '', $ids);
        });
    },

    'year_list' => function (): void {
        $totals = $this->years->totals();
        if (!$totals) {
            return;
        }
        $artists = $this->years->artists();
        $genres = $this->years->genres();
        $terms = array_column($this->catalog->terms('genre'), null, 'id');
        $names = fn (array $page, array $keys): string => implode(', ', array_map(
            fn (int|string $key): string => $this->crossArtist($page, $this->years->artist($key)),
            array_slice($keys, 0, 3)
        )); ?>
<section class="card" aria-labelledby="year-list"><?= $this->head('year-list', $this->text->t('modules.year_list.title')) ?>
<ol class="yearly">
<?php foreach (array_reverse($totals, true) as $year => $plays): ?>
<?php $heard = ['crossing' => Combination::from(['heard' => (string) $year], $this->catalog, $this->years)] ?>
<li class="inner"><h3><?= $this->history($year) ?> <span class="note"><?= $this->n('units.play', $plays) ?></span></h3>
<?php ob_start() ?>
<dl class="meta">
<?= $this->fact('year_artists', $names($heard, array_keys($artists[$year] ?? []))) ?>

<?= $this->fact('year_genres', implode(', ', array_map(fn (int $id): string => $this->cross($heard, $terms[$id]), array_slice(array_keys($genres[$year] ?? []), 0, 3)))) ?>

<?= $this->fact('year_new', $names($heard, array_keys($this->years->firstHeard($year)))) ?>

</dl>
<?= $this->crossForm($heard, (string) ob_get_clean()) ?></li>
<?php endforeach ?>
</ol></section>
<?php },

    'votes' => function (array $page, array $block): void {
        $songs = $this->votes->waiting($this->catalog, $block['limit']);
        if ($songs || $this->takes('votes')): ?>
<section class="card" aria-labelledby="votes-h"><?= $this->head('votes-h', $this->text->t('modules.votes.title'), $this->more('votes/', 'nav_titles.votes'), 'votes') ?>
<?= $songs ? $this->partial('votes', ['songs' => $songs, 'isRanked' => true]) : '<p class="note">' . $this->t('votes.none') . '</p>' ?>
</section>
<?php endif;
    },

    'last_played' => function (array $page): void {
        if ($song = $this->insights->lastPlayed(self::scope($page))): ?>
<section class="card np" aria-labelledby="last-played"><?= $this->playable($song, 0) ?>
<div class="main"><h2 class="kicker" id="last-played"><?= $this->t('nowplaying.last') ?></h2>
<p class="title"><?= $this->song($song) ?></p>
<p class="detail"><?= $this->facts($this->artist($song), $this->album($song)) ?></p>
<p class="np-when note"><?= $this->time($song['value'], true) ?></p></div></section>
<?php endif;
    },
];
