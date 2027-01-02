<?php
/**
 * Way from the home page to this one.
 *
 * @var list<string> $links HTML
 * @var string $here
 */
?>
<nav class="crumbs" aria-label="<?= $this->t('crumbs.label') ?>"><ol><li><?= implode('</li><li>', [$this->link('', $this->text->t('crumbs.root'), $this->text->t('titles.home')), ...$links]) ?></li><li aria-current="page"><?= self::e($this->cut($here)) ?></li></ol></nav>
