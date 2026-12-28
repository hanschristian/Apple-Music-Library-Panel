<?php
/**
 * Most played songs of each period, in tabs.
 *
 * @var array<string, list<array<string, mixed>>> $periods from InsightStore::songsByPeriod()
 * @var string $title
 * @var bool $isWhole they are of the whole library
 */
if (!$periods) {
    return;
}
?>
<section class="card" aria-labelledby="top-songs"><?= $this->head('top-songs', $title, $isWhole ? $this->more('charts/', 'titles.more_charts') : null, 'charts') ?>
<div class="tabs">
<?php foreach (array_keys($periods) as $period): ?>
<input type="radio" name="period" id="tab-<?= $period ?>" class="vh"<?= $period === 'all' ? ' checked' : '' ?>>
<?php endforeach ?>
<div class="seg tablist">
<?php foreach (array_keys($periods) as $period): ?>
<label for="tab-<?= $period ?>" title="<?= $this->t("periods_help.$period") ?>"><?= $this->t("periods.$period") ?></label>
<?php endforeach ?>
</div>
<?php foreach ($periods as $period => $songs): ?>
<div class="panel panel-<?= $period ?>"><?= $songs
    ? $this->partial('songs', ['songs' => $songs, 'kind' => 'plays', 'ranked' => true])
    : '<p class="m">' . $this->t('modules.charts.empty') . '</p>' ?></div>
<?php endforeach ?>
</div></section>
