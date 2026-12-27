<?php
/**
 * Plays of each month of a year, in columns.
 *
 * @var array<string, int> $months such as 2026-12
 */
$most = max(1, ...array_values($months));
?>
<ol class="months">
<?php foreach ($months as $month => $plays): ?>
<?php $label = $this->n('units.scrobble', $plays) ?>
<li title="<?= $label ?>"><span class="col"><span style="height:<?= round(100 * $plays / $most, 1) ?>%"></span></span><span class="mon"><?= self::e($this->text->month($month, false)) ?></span><span class="vh"><?= $label ?></span>
<?php endforeach ?>
</ol>
