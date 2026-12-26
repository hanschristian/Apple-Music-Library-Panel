<?php
/** Blocks of the page that combines a genre, a decade, a country and a language. */
use MusicLibrary\Storage\Combination;
use MusicLibrary\Storage\Scope;

/** What can be chosen of each kind, with the same columns for terms and decades. */
$options = function (array $page, string $kind): array {
    $chosen = $page['combination']->chosen[$kind] ?? null;
    $options = [];
    foreach ($page['choices'][$kind] as $decade => $item) {
        $options[] = $kind === 'decade'
            ? ['slug' => $decade, 'name' => $this->text->decade($decade), 'songs' => $item]
            : ['slug' => basename($item['path']), 'name' => $this->text->term($kind, $item['name']), 'songs' => $item['songs']];
    }
    if ($chosen && !in_array($chosen['slug'], array_column($options, 'slug'), true)) {
        $name = $kind === 'decade' ? $this->text->decade($chosen['name']) : $this->text->term($kind, $chosen['name']);
        $options[] = ['slug' => $chosen['slug'], 'name' => $name, 'songs' => 0];
    }
    return $kind === 'decade' ? $options : $this->text->sorted($options, 'name');
};
return [
    'header' => function (array $page) use ($options): void {
        $chosen = $page['combination']->chosen;
        $totals = $page['totals'];
        $library = $this->catalog->summary(Scope::all()); ?>
<section class="card highlight" aria-labelledby="combine-h"><?= $chosen ? "<p class=\"kicker\">{$this->t('combine.title')}</p>" : '' ?><h1 id="combine-h" class="cl2"><?= self::e($page['name']) ?></h1>
<?= $chosen ? '' : "<p class=\"lead\">{$this->t('combine.intro')}</p>" ?>
<form class="combine" id="combine" action="<?= $this->url('combine/') ?>">
<?php foreach (Combination::KINDS as $kind): ?>
<label><?= $this->t("kind.$kind") ?>

<select name="<?= $kind ?>"><option value=""><?= $this->t("combine.any.$kind") ?></option>
<?php foreach ($options($page, $kind) as $option): ?>
<option value="<?= self::e($option['slug']) ?>"<?= $option['slug'] === ($chosen[$kind]['slug'] ?? null) ? ' selected' : '' ?>><?= self::e($option['name']) ?> (<?= $this->number($option['songs']) ?>)</option>
<?php endforeach ?>
</select></label>
<?php endforeach ?>
<button class="btn primary" title="<?= $this->t('combine.button_title') ?>"><?= $this->t('combine.button') ?></button>
</form>
<?php if ($totals && $totals['songs']): ?>
<dl class="figures">
<?php foreach (['songs', 'albums', 'artists', 'plays'] as $name): ?>
<div class="inner"><dt><?= $this->t($name === 'plays' ? 'fields.plays.label' : "figures.$name") ?></dt><dd><?= $this->number($totals[$name]) ?></dd></div>
<?php endforeach ?>
<div class="inner"><dt><?= $this->t('fields.duration.label') ?></dt><dd><?= self::e($this->text->totalLength($totals['length'])) ?></dd></div>
</dl>
<p class="more m"><?= $this->facts(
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

    'breakdown' => function (array $page) use ($options): void {
        $titles = ['genre' => 'genres', 'decade' => 'decades', 'country' => 'countries', 'language' => 'languages'];
        $charts = [];
        foreach (array_diff(Combination::KINDS, array_keys($page['combination']->chosen)) as $kind) {
            $rows = $options($page, $kind);
            if ($kind !== 'decade') {
                usort($rows, static fn (array $a, array $b): int => $b['songs'] <=> $a['songs']);
                $rows = array_slice($rows, 0, 10);
            }
            $charts[$kind] = array_map(fn (array $row): array => [
                "<button form=\"combine\" name=\"add\" value=\"$kind:" . self::e($row['slug']) . '" title="'
                    . $this->t('combine.add_title', ['name' => $row['name']]) . '">' . self::e($row['name']) . '</button>',
                $row['songs'],
            ], $rows);
        }
        $charts = array_filter($charts);
        if ($charts): ?>
<div class="duo">
<?php foreach ($charts as $kind => $rows): ?>
<section class="card" aria-labelledby="by-<?= $kind ?>"><h2 id="by-<?= $kind ?>"><?= $this->t("modules.stats.charts.$titles[$kind].title") ?></h2>
<?= $this->partial('bars', ['rows' => $rows, 'kind' => 'number']) ?>
</section>
<?php endforeach ?>
</div>
<?php endif;
    },

    'songs' => function (array $page): void {
        if (($page['totals']['songs'] ?? 0) > 0) {
            echo $this->songList($page);
        }
    },
];
