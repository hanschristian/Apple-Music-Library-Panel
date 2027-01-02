<?php
/** Blocks of the page of a year. */
return [
    'header' => function (array $page): void { ?>
<section <?= $this->highlight() ?> aria-labelledby="year-h"><div class="htext"><p class="kicker"><?= $this->facts($this->t('kind.year'), $this->decade($page['decade'])) ?></p>
<h1 id="year-h"><?= $page['name'] ?></h1>
<p class="note"><?= $this->facts(
    $this->n('units.song', $page['totals']['songs']),
    $this->n('units.album', $page['album_total']),
    self::e($this->text->totalLength($page['totals']['length'])),
    $this->pageOf($page['pager'])
) ?></p></div></section>
<?php },
];
