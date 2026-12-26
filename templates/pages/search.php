<?php
/** Groups of results in the order of SearchStore::KINDS. */
$found = $page['found'];
$total = array_sum(array_column($found, 'total'));
$query = $page['query'];
?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><h1 id="page-h"><?= $this->t('search.title') ?></h1>
<form class="search big" role="search" action="<?= $this->url('search/') ?>"><label for="sq" class="vh"><?= $this->t('search.label') ?></label><input id="sq" type="search" name="q" value="<?= self::e($query) ?>" placeholder="<?= $this->t('search.placeholder') ?>" maxlength="100" autocomplete="off"><button type="submit" class="btn primary" title="<?= $this->t('search.button_title') ?>"><?= $this->t('search.button') ?></button></form>
<?php if ($query === ''): ?>
<p class="m"><?= $this->t('search.hint') ?> <?= $this->t('search.privacy') ?></p>
<?php elseif ($total): ?>
<p class="m" role="status"><?= $this->t('search.results_for', ['results' => $this->text->n('units.result', $total), 'q' => $query]) ?></p>
<?php endif ?>
</div></section>
<?php if ($query === ''): ?>
<section class="card" data-recent hidden aria-labelledby="recent-h"><h2 id="recent-h" class="label"><?= $this->t('search.recent') ?></h2><ul class="pills"></ul><p class="more"><button type="button" class="btn small" title="<?= $this->t('search.clear_title') ?>"><?= $this->t('search.clear') ?></button></p></section>
<?php elseif (!$total): ?>
<section class="card"><h2><?= $this->t('search.none', ['q' => $query]) ?></h2><p><?= $this->t('search.none_hint') ?></p></section>
<?php endif ?>
<?php foreach ($found as $kind => ['total' => $count, 'items' => $items]): ?>
<section class="card" aria-labelledby="r-<?= $kind ?>"><div class="sechead"><h2 id="r-<?= $kind ?>"><?= $this->t("search.kinds.$kind") ?></h2><span class="m"><?= $this->number($count) ?><?= $count > count($items) ? $this->t('search.showing', ['n' => count($items)]) : '' ?></span></div>
<?php if ($kind === 'album'): ?>
<?= $this->partial('gallery', ['albums' => $items]) ?>
<?php elseif ($kind === 'song'): ?>
<ol class="rows">
<?php foreach ($items as $song): ?>
<li><?= $this->cover($song['album_path']) ?><span class="main"><span class="t"><?= $this->song($song) ?></span><span class="s"><?= $this->facts($this->artist($song), $this->album($song), $this->year($song['year'])) ?></span></span><span class="v"><?= $song['plays'] ? $this->n('units.play', $song['plays']) : '' ?></span>
<?php endforeach ?>
</ol>
<?php else: ?>
<ul class="cols">
<?php foreach ($items as $item): ?>
<li><?= match ($kind) {
    'artist' => $this->artist($item) . ' <span class="m">' . $this->facts($this->n('units.album', $item['albums']), $item['path'] === null ? '' : $this->term($item)) . '</span>',
    'playlist' => $this->link($item['path'], $item['name'], $this->text->t('titles.playlist')) . " <span class=\"m\">{$this->n('units.song', $item['songs'])}</span>",
    default => $this->term($item) . " <span class=\"m\">{$this->n('units.song', $item['songs'])}</span>",
} ?>

<?php endforeach ?>
</ul>
<?php endif ?>
</section>
<?php endforeach ?>
