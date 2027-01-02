<?php
/** The search and its results. $page is the one of SearchPage. */
use MusicLibrary\Render\SearchPage;

$query = $page['query'];
$names = $this->namesOf($page['combination']->chosen);
$tab = fn (string $kind, string $name, string $title, int $total): string => '<li>' . $this->link(
    SearchPage::address($query, $kind),
    "$name ({$this->text->number($total)})",
    $title,
    $kind === $page['kind'] ? ' aria-current="page"' : ''
) . "</li>\n";
?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><h1 id="page-h"><?= $this->t('search.title') ?></h1>
<search><form class="search main-search" action="<?= $this->url('search/') ?>"><label for="sq"><?= $this->t('search.title') ?></label><input id="sq" type="search" name="q" value="<?= self::e($query) ?>" placeholder="<?= $this->t('search.placeholder') ?>" maxlength="100" autocomplete="off"><button type="submit" class="btn primary" title="<?= $this->t('search.button_title') ?>"><?= $this->t('search.button') ?></button></form></search>
<?php if ($query === ''): ?>
<p class="note"><?= $this->t('search.hint') ?> <?= $this->t('search.tip') ?> <?= $this->t('search.privacy') ?></p>
<?php elseif ($page['total']): ?>
<p class="note" role="status"><?= $page['corrected'] !== null
    ? $this->t('search.corrected', ['q' => $query, 'other' => $page['corrected']])
    : ($page['partial'] ? $this->t('search.partial') : $this->t('search.results_for', ['results' => $this->text->n('units.result', $page['total']), 'q' => $query])) ?></p>
<?php endif ?>
<?php if ($names !== ''): ?>
<p class="actions"><?= $this->link('combine/?' . $page['combination']->query(), $this->text->t('search.combine', ['names' => $names]), $this->text->t('search.combine_title'), ' class="btn minor"') ?></p>
<?php endif ?>
</div></section>
<?php if ($query === ''): ?>
<section class="card" data-recent hidden aria-labelledby="recent-h"><h2 id="recent-h" class="label"><?= $this->t('search.recent') ?></h2><ul class="pills"></ul><p class="more"><button type="button" class="btn minor" title="<?= $this->t('search.clear_title') ?>"><?= $this->t('search.clear') ?></button></p></section>
<?php elseif (!$page['total']): ?>
<section class="card" aria-labelledby="none-h"><h2 id="none-h"><?= $this->t('search.none', ['q' => $query]) ?></h2><p><?= $this->t('search.none_hint') ?></p></section>
<?php elseif (count($page['totals']) > 1): ?>
<nav aria-label="<?= $this->t('search.filter') ?>"><ul class="seg long">
<?= $tab('', $this->text->t('search.everything'), $this->text->t('search.everything_title'), $page['total']) ?>
<?php foreach ($page['totals'] as $kind => $total): ?>
<?php $name = $this->text->t("search.kinds.$kind") ?>
<?= $tab($kind, $name, $this->text->t('search.only_title', ['kind' => $name]), $total) ?>
<?php endforeach ?>
</ul></nav>
<?php endif ?>
<?php if ($page['best']): ?>
<section class="card" aria-labelledby="best-h"><h2 id="best-h"><?= $this->t('search.best') ?></h2>
<?= $this->partial('results', ['rows' => $page['best'], 'mixed' => true]) ?>
</section>
<?php endif ?>
<?php foreach ($page['groups'] as $kind => $rows): ?>
<?php
    $total = $page['totals'][$kind];
    $name = $this->text->t("search.kinds.$kind");
    $isAll = $page['kind'] === '';
?>
<section class="card" aria-labelledby="r-<?= $kind ?>"><div class="sechead"><h2 id="r-<?= $kind ?>"><?= $isAll && $total > count($rows)
    ? $this->link(SearchPage::address($query, $kind), $name, $this->text->t('search.only_title', ['kind' => $name]))
    : self::e($name) ?></h2><span class="note"><?= $this->number($total) ?></span></div>
<?= $kind === 'album' && $isAll
    ? $this->partial('gallery', ['albums' => array_column($rows, 'item')])
    : $this->partial('results', ['rows' => $rows, 'mixed' => false]) ?>
<?= $isAll ? '' : $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
<?php endforeach ?>
