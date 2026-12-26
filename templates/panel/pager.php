<?php
/** @var array{number: int, total: int, base: string} $pager base already has a query */
if ($pager['total'] < 2) {
    return;
}
$address = fn (int $number): string => $this->url("admin/{$pager['base']}&page=$number");
?>
<nav class="pages" aria-label="<?= $this->t('panel.pages_label') ?>">
<?php if ($pager['number'] > 1): ?>
<a class="btn small" href="<?= $address($pager['number'] - 1) ?>" rel="prev" title="<?= $this->t('panel.previous_title') ?>"><?= $this->t('panel.previous') ?></a>
<?php endif ?>
<span><?= $this->pageOf($pager) ?></span>
<?php if ($pager['number'] < $pager['total']): ?>
<a class="btn small" href="<?= $address($pager['number'] + 1) ?>" rel="next" title="<?= $this->t('panel.next_title') ?>"><?= $this->t('panel.next') ?></a>
<?php endif ?>
</nav>
