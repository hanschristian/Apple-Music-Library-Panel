<?php
/**
 * Card with the most played songs, albums, artists and genres of one period.
 *
 * @var array<string, mixed> $page
 * @var array<string, mixed> $chart from InsightStore::chart()
 * @var string $period
 * @var string $title
 * @var bool $isShort the lists are short, so there is room for the four of them side by side
 * @var bool $isLinked the title goes to the page of the charts
 * @var string $view of the albums: see View::albumsAs()
 * @var list<string> $without lists that are not shown
 */
$lists = [
    'songs' => fn (array $rows): string => $this->partial('songs', ['songs' => $rows, 'kind' => 'plays', 'ranked' => true]),
    'albums' => fn (array $rows): string => $this->albumsAs($view, $rows, 'plays', true),
    'artists' => fn (array $rows): string => $this->crossForm($page, $this->partial('bars', [
        'rows' => $this->artistBars($rows, $page), 'kind' => 'plays', 'ranked' => true,
    ])),
    'genres' => fn (array $rows): string => $this->crossForm($page, $this->partial('bars', [
        'rows' => $this->termBars($rows, $page), 'kind' => 'plays', 'ranked' => true,
    ])),
];
$shown = array_filter(array_diff_key($lists, array_flip($without)), static fn (string $list): bool => (bool) $chart[$list], ARRAY_FILTER_USE_KEY);
?>
<section class="card" id="<?= $period ?>" aria-labelledby="h-<?= $period ?>"><div class="sechead"><h2 id="h-<?= $period ?>"><?= $isLinked ? $this->link("charts/#$period", $title, $this->text->t('titles.period_charts', ['period' => $this->text->t("periods.$period")])) : self::e($title) ?> <span class="note"><?= $this->n($period === 'all' ? 'units.play' : 'units.scrobble', $chart['total']) ?></span></h2><?= $this->help('charts') ?></div>
<?php if ($shown): ?>
<div class="<?= $isShort ? 'short-parts' : 'parts' ?>">
<?php foreach ($shown as $list => $html): ?>
<section><h3><?= $this->t("headings.$list") ?></h3>
<?= $html($chart[$list]) ?>
</section>
<?php endforeach ?>
</div>
<?php else: ?>
<p class="note"><?= $this->t('modules.charts.empty') ?></p>
<?php endif ?>
</section>
