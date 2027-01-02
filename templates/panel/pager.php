<?php
/** @var array{number: int, total: int, base: string} $pager base already has a query */
if ($pager['total'] < 2) {
    return;
}
$address = fn (int $number): string => $this->url("admin/{$pager['base']}&page=$number");
?>
<nav class="pages" aria-label="<?= $this->t('panel.pages_label') ?>"><ul>
<?php if ($pager['number'] > 1): ?>
<li><a class="btn minor" href="<?= $address($pager['number'] - 1) ?>" rel="prev" title="<?= $this->t('panel.previous_title') ?>"><?= $this->t('panel.previous') ?></a></li>
<?php endif ?>
<li aria-current="page"><?= $this->pageOf($pager) ?></li>
<?php if ($pager['number'] < $pager['total']): ?>
<li><a class="btn minor" href="<?= $address($pager['number'] + 1) ?>" rel="next" title="<?= $this->t('panel.next_title') ?>"><?= $this->t('panel.next') ?></a></li>
<?php endif ?>
</ul></nav>
