<?php
/** Blocks of the page of a decade. */
$tops = [];
foreach (['top_albums', 'top_songs', 'last_albums', 'last_songs'] as $list) {
    $tops[$list] = function (array $page, array $block) use ($list): void {
        echo $this->tops($list, $page['scope'], $block, $page['name']);
    };
}

return $tops + [
    'header' => function (array $page): void { ?>
<section class="card highlight head" aria-labelledby="decade-h"><div class="htext"><p class="kicker"><?= $this->t('kind.decade') ?></p>
<h1 id="decade-h"><?= self::e($page['name']) ?></h1>
<p class="m"><?= $this->facts(
    $this->t('pages.decade_span', ['start' => $page['start'], 'end' => $page['start'] + 9]),
    $this->n('units.song', $page['totals']['songs']),
    self::e($this->text->totalLength($page['totals']['length'])),
    $this->pageOf($page['pager'])
) ?></p>
<form action="<?= $this->url('combine/') ?>"><button class="btn small" name="decade" value="<?= $page['start'] - 1 ?>s" title="<?= $this->t('combine.from_title', ['name' => $page['name']]) ?>"><?= $this->t('combine.from') ?></button></form>
</div></section>
<?php },

    'years' => function (array $page): void { ?>
<section class="card" aria-labelledby="years-h"><h2 id="years-h"><?= $this->t('headings.years') ?></h2>
<?= $this->partial('years', ['years' => $page['years']]) ?>
</section>
<?php },

    'songs' => function (array $page): void {
        echo $this->songList($page);
    },
];
