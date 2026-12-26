<?php
/** Blocks of the statistics: the header, and the first values of each chart. */
use MusicLibrary\Render\Statistics;

$blocks = [];
foreach (Statistics::CHARTS as $name) {
    $blocks[$name] = function (array $page, array $block) use ($name): void {
        $rows = Statistics::rows($name, $this);
        if ($rows):
            $title = $this->text->t("modules.stats.charts.$name.title");
            $more = $this->link(
                Statistics::path($name),
                $this->text->t('more.see_all_n', ['n' => $this->text->number(count($rows))]),
                $title,
                ' class="pill"'
            ); ?>
<section class="card" aria-labelledby="<?= $name ?>"><?= $this->head($name, $title, $more) ?>
<?= $this->partial('bars', ['rows' => array_slice($rows, 0, $block['limit']), 'kind' => 'number']) ?>
</section>
<?php endif;
    };
}

return $blocks + [
    'header' => function (array $page): void {
        $totals = $this->catalog->totals(); ?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><h1 id="page-h"><?= self::e($page['name']) ?></h1>
<p class="m"><?= $this->facts(
    $this->n('units.song', $totals['songs']),
    $this->n('units.album', $totals['albums']),
    $this->n('units.artist', $totals['artists'])
) ?></p></div><?= $this->help('stats') ?></section>
<?php },
];
