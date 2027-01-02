<?php
$old = $page['old'];
$artist = $old['artist'] === null ? null : $this->catalog->artistPath($old['artist']);
?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><p class="kicker"><?= $this->t("kind.{$page['kind']}") ?></p><h1 id="page-h" class="long-title"><?= self::e($old['title']) ?></h1>
<p class="notice"><?= $this->t('pages.archived.notice', ['kind' => $this->text->t("kind_lower.{$page['kind']}")]) ?></p>
<p class="actions"><?= $artist === null ? '' : $this->link($artist, $this->text->t('pages.archived.more_from') . ' ' . $old['artist'], $old['artist'], ' class="btn primary"') ?>
<?= $this->link('', $this->text->t('pages.archived.back'), $this->text->t('titles.home'), ' class="btn"') ?>
<?= $this->link('search/', $this->text->t('pages.not_found.search'), $this->text->t('nav_titles.search'), ' class="btn"') ?></p></div></section>
