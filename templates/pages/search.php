<?php
/** The search and its results. $page is the one of SearchPage. */
use MusicLibrary\Render\SearchPage;

$query = $page['query'];
$chosen = $page['combination']->chosen;
$names = array_map(
    fn (array $item, string $kind): string => $kind === 'decade'
        ? $this->text->decade($item['name'])
        : $this->text->term($kind, $item['name']),
    $chosen,
    array_keys($chosen)
);
$tab = fn (string $kind, string $name, string $title, int $total): string => '<li>' . $this->link(
    SearchPage::address($query, $kind),
    "$name ({$this->text->number($total)})",
    $title,
    $kind === $page['kind'] ? ' aria-current="page"' : ''
) . "\n";
?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><h1 id="page-h"><?= $this->t('search.title') ?></h1>
<form class="search big" role="search" action="<?= $this->url('search/') ?>"><label for="sq" class="vh"><?= $this->t('search.label') ?></label><input id="sq" type="search" name="q" value="<?= self::e($query) ?>" placeholder="<?= $this->t('search.placeholder') ?>" maxlength="100" autocomplete="off"><button type="submit" class="btn primary" title="<?= $this->t('search.button_title') ?>"><?= $this->t('search.button') ?></button></form>
<?php if ($query === ''): ?>
<p class="m"><?= $this->t('search.hint') ?> <?= $this->t('search.tip') ?> <?= $this->t('search.privacy') ?></p>
<?php elseif ($page['total']): ?>
<p class="m" role="status"><?= $page['corrected'] !== null
    ? $this->t('search.corrected', ['q' => $query, 'other' => $page['corrected']])
    : ($page['partial'] ? $this->t('search.partial') : $this->t('search.results_for', ['results' => $this->text->n('units.result', $page['total']), 'q' => $query])) ?></p>
<?php endif ?>
<?php if ($names): ?>
<p class="actions"><?= $this->link('combine/?' . $page['combination']->query(), $this->text->t('search.combine', ['names' => implode(' + ', $names)]), $this->text->t('search.combine_title'), ' class="btn small"') ?></p>
<?php endif ?>
</div></section>
<?php if ($query === ''): ?>
<section class="card" data-recent hidden aria-labelledby="recent-h"><h2 id="recent-h" class="label"><?= $this->t('search.recent') ?></h2><ul class="pills"></ul><p class="more"><button type="button" class="btn small" title="<?= $this->t('search.clear_title') ?>"><?= $this->t('search.clear') ?></button></p></section>
<?php elseif (!$page['total']): ?>
<section class="card"><h2><?= $this->t('search.none', ['q' => $query]) ?></h2><p><?= $this->t('search.none_hint') ?></p></section>
<?php elseif (count($page['totals']) > 1): ?>
<nav aria-label="<?= $this->t('search.filter') ?>"><ul class="seg wrap">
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
<section class="card" aria-labelledby="r-<?= $kind ?>"><div class="sechead"><h2 id="r-<?= $kind ?>"><?= self::e($name) ?></h2><?= $isAll && $total > count($rows)
    ? $this->link(SearchPage::address($query, $kind), $this->text->t('search.more', ['n' => $this->text->number($total)]), $this->text->t('search.only_title', ['kind' => $name]), ' class="pill"')
    : "<span class=\"m\">{$this->number($total)}</span>" ?></div>
<?= $kind === 'album' && $isAll
    ? $this->partial('gallery', ['albums' => array_column($rows, 'item')])
    : $this->partial('results', ['rows' => $rows, 'mixed' => false]) ?>
<?= $isAll ? '' : $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
<?php endforeach ?>
