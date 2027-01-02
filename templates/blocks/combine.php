<?php
/** Blocks of the page of the combinations: see MusicLibrary\Storage\Combination. */
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\Scope;

return [
    'header' => function (array $page): void {
        $chosen = $page['combination']->chosen;
        $totals = $page['totals'];
        $library = $this->catalog->summary(Scope::all()); ?>
<section class="card highlight" aria-labelledby="combine-h"><?= $chosen ? "<p class=\"kicker\">{$this->t('combine.title')}</p>" : '' ?><h1 id="combine-h" class="long-title"><?= self::e($page['name']) ?></h1>
<?= $chosen ? '' : "<p class=\"lead\">{$this->t('combine.intro')}</p>" ?>
<?= $this->partial('combine', ['id' => 'combine', 'choices' => $page['choices'], 'chosen' => $page['combination']->slugs()]) ?>
<?php if ($totals && $totals['songs']): ?>
<dl class="figures">
<?php foreach (['songs', 'albums', 'artists', 'plays'] as $name): ?>
<div class="inner"><dt><?= $this->t($name === 'plays' ? 'fields.plays.label' : "figures.$name") ?></dt><dd><?= $this->number($totals[$name]) ?></dd></div>
<?php endforeach ?>
<div class="inner"><dt><?= $this->t('fields.duration.label') ?></dt><dd><?= self::e($this->text->totalLength($totals['length'])) ?></dd></div>
</dl>
<p class="more note"><?= $this->facts(
    $this->t('combine.share', [
        'songs' => $this->text->percent($totals['songs'], $library['songs']),
        'plays' => $this->text->percent($totals['plays'], $library['plays']),
    ]),
    $this->pageOf($page['pager'])
) ?></p>
<?php elseif ($totals): ?>
<p role="status"><?= $this->t('combine.none') ?></p>
<?php endif ?>
<?= $chosen ? '<p class="more">' . $this->link('combine/', $this->text->t('combine.clear'), $this->text->t('combine.clear_title'), ' class="pill"') . '</p>' : '' ?>
</section>
<?php },

    'breakdown' => function (array $page): void {
        $titles = ['genre' => 'genres', 'decade' => 'decades', 'country' => 'countries', 'language' => 'languages'];
        $charts = [];
        foreach (array_diff_key($page['choices'], $page['combination']->chosen) as $slot => $rows) {
            $kind = Combination::SLOTS[$slot];
            if (!isset($titles[$kind])) {
                continue;
            }
            if ($kind !== 'decade') {
                usort($rows, static fn (array $a, array $b): int => $b['songs'] <=> $a['songs']);
                $rows = array_slice($rows, 0, 10);
            }
            $charts[$kind] = array_map(fn (array $row): array => [$this->cross($page, $row), $row['songs']], $rows);
        }
        $charts = array_filter($charts);
        if ($charts): ?>
<div class="parts">
<?php foreach ($charts as $kind => $rows): ?>
<section class="card" aria-labelledby="by-<?= $kind ?>"><h2 id="by-<?= $kind ?>"><?= $this->t("modules.stats.charts.$titles[$kind].title") ?></h2>
<?= $this->partial('bars', ['rows' => $rows, 'kind' => 'number']) ?>
</section>
<?php endforeach ?>
</div>
<?php endif;
    },
];
