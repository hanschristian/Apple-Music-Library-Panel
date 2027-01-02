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
<fieldset class="seg"><legend class="spoken"><?= $this->t('panel.period') ?></legend>
<?php foreach (array_keys($periods) as $period): ?>
<label title="<?= $this->t("periods_help.$period") ?>"><input type="radio" name="period" value="<?= $period ?>" class="spoken"<?= $period === 'all' ? ' checked' : '' ?>><?= $this->t("periods.$period") ?></label>
<?php endforeach ?>
</fieldset>
<?php foreach ($periods as $period => $songs): ?>
<section data-period="<?= $period ?>"><h3 class="spoken"><?= $this->t("periods.$period") ?></h3><?= $songs
    ? $this->partial('songs', ['songs' => $songs, 'kind' => 'plays', 'ranked' => true])
    : '<p class="note">' . $this->t('modules.charts.empty') . '</p>' ?></section>
<?php endforeach ?>
</div></section>
