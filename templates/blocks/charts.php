<?php
/** Blocks of the charts. */
return [
    'header' => function (): void {
        $charts = $this->insights->charts(25); ?>
<section <?= $this->highlight() ?> aria-labelledby="charts-h"><div class="htext"><h1 id="charts-h"><?= $this->t('nav.charts') ?></h1>
<?php if ($charts): ?>
<p class="m"><?= $this->t('modules.charts.as_of', ['date' => $this->text->date($charts['end'])]) ?></p>
<ul class="pills">
<?php foreach (array_keys($charts['periods']) as $period): ?>
<li><a href="#<?= $period ?>" title="<?= $this->t("periods_help.$period") ?>"><?= $this->t("periods.$period") ?></a>
<?php endforeach ?>
</ul>
<?php endif ?>
</div></section>
<?php },

    'periods' => function (array $page, array $block): void {
        foreach ($this->insights->charts($block['limit'])['periods'] ?? [] as $period => $chart): ?>
<section class="card" id="<?= $period ?>" aria-labelledby="h-<?= $period ?>"><div class="sechead"><h2 id="h-<?= $period ?>"><?= $this->t("periods.$period") ?> <span class="m"><?= $this->n($period === 'all' ? 'units.play' : 'units.scrobble', $chart['total']) ?></span></h2><?= $this->help('charts') ?></div>
<?= $this->partial('chart', [
    'chart' => $chart, 'class' => 'duo', 'names' => 'headings', 'order' => ['songs', 'albums', 'artists', 'genres'],
]) ?>
</section>
<?php endforeach;
    },

    'recent_played' => function (array $page, array $block): void {
        echo $this->recentlyPlayed($page, $block);
    },
];
