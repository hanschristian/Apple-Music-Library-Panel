<?php
/** Blocks of the charts. The ones of each period are in every page: see View::chart(). */
return [
    'header' => function (): void {
        $end = $this->insights->history()['last'];
        $periods = array_intersect_key(MusicLibrary\Render\Layout::CHARTS, array_flip($this->layout->names('charts'))); ?>
<section <?= $this->highlight() ?> aria-labelledby="charts-h"><div class="htext"><h1 id="charts-h"><?= $this->t('nav.charts') ?></h1>
<?php if ($end !== null): ?>
<p class="note"><?= $this->t('modules.charts.as_of', ['date' => $this->text->date($end)]) ?></p>
<?php endif ?>
<?php if ($end !== null && $periods): ?>
<ul class="pills">
<?php foreach ($periods as $period): ?>
<li><a href="#<?= $period ?>" title="<?= $this->t("periods_help.$period") ?>"><?= $this->t("periods.$period") ?></a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</div></section>
<?php },
];
