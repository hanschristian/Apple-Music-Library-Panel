<?php
/**
 * Links to the other pages of a list.
 *
 * @var array{number: int, total: int, previous: ?string, next: ?string, base: string, query: string} $pager
 *     The search has link too, a function that writes the address of each page.
 */
if ($pager['total'] < 2) {
    return;
}
$path = $pager['link'] ?? static fn (int $n): string => $pager['base'] . ($n === 1 ? '' : "page/$n/") . $pager['query'];
$near = array_filter(
    range(1, $pager['total']),
    static fn (int $n): bool => $n === 1 || $n === $pager['total'] || abs($n - $pager['number']) < 3
);
$before = 0;
?>
<nav class="pager" aria-label="<?= $this->t('pager.label') ?>"><ul>
<?php if ($pager['previous'] !== null): ?>
<li><?= $this->link($pager['previous'], $this->text->t('pager.previous'), $this->text->t('pager.previous_title'), ' rel="prev"') ?></li>
<?php endif ?>
<?php foreach ($near as $n): ?>
<?= $n - $before > 1 ? '<li><span>…</span></li>' : '' ?><li><?= $this->link($path($n), (string) $n, $this->text->t('pager.page_title', ['n' => $n]), $n === $pager['number'] ? ' aria-current="page"' : '') ?></li>
<?php $before = $n ?>
<?php endforeach ?>
<?php if ($pager['next'] !== null): ?>
<li><?= $this->link($pager['next'], $this->text->t('pager.next'), $this->text->t('pager.next_title'), ' rel="next"') ?></li>
<?php endif ?>
</ul></nav>
