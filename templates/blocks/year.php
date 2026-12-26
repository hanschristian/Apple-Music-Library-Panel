<?php
/** Blocks of the page of a year. */
$tops = [];
foreach (['top_albums', 'top_songs', 'last_albums', 'last_songs'] as $list) {
    $tops[$list] = function (array $page, array $block) use ($list): void {
        echo $this->tops($list, $page['scope'], $block, $page['name']);
    };
}

return $tops + [
    'header' => function (array $page): void { ?>
<section class="card highlight head" aria-labelledby="year-h"><div class="htext"><p class="kicker"><?= $this->facts($this->t('kind.year'), $this->decade($page['decade'])) ?></p>
<h1 id="year-h"><?= $page['name'] ?></h1>
<p class="m"><?= $this->facts(
    $this->n('units.song', $page['totals']['songs']),
    $this->n('units.album', count($page['albums'])),
    self::e($this->text->totalLength($page['totals']['length'])),
    $this->pageOf($page['pager'])
) ?></p></div></section>
<?php },

    'albums' => function (array $page): void { ?>
<section class="card" aria-labelledby="albums-h"><h2 id="albums-h"><?= $this->t('headings.albums') ?></h2>
<?= $this->partial('gallery', ['albums' => $page['albums']]) ?>
</section>
<?php },

    'songs' => function (array $page): void {
        echo $this->songList($page, ['year' => false]);
    },
];
