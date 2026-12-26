<?php
/**
 * Way from the home page to this one.
 *
 * @var list<string> $links HTML
 * @var string $here
 */
?>
<nav class="crumbs" aria-label="<?= $this->t('crumbs.label') ?>"><?= implode(' / ', [$this->link('', $this->text->t('crumbs.root'), $this->text->t('titles.home')), ...$links]) ?> / <span><?= self::e($this->cut($here)) ?></span></nav>
