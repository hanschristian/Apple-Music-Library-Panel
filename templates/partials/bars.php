<?php
/**
 * Names with a value and, unless it is a date, a bar.
 *
 * @var list<array{0: string, 1: int, 2?: string}> $rows HTML of the name, value, and HTML before the value
 * @var string $kind plays, ago or number
 * @var bool $ranked
 */
$ranked ??= false;
$most = max(1, ...array_column($rows, 1));
?>
<ol class="bars">
<?php foreach ($rows as $i => $row): ?>
<?php [$name, $value] = $row ?>
<li><span class="bar-text"><?= $ranked ? '<span class="place number">' . $i + 1 . '</span>' : '' ?> <span class="title"><?= $name ?></span><?= $row[2] ?? '' ?><span class="value"><?= $kind === 'number' ? $this->number($value) : $this->value($value, $kind) ?></span></span>
<?php if ($kind !== 'ago'): ?>
<span class="bar" style="--part:<?= round(100 * $value / $most, 1) ?>%"></span>
<?php endif ?></li>
<?php endforeach ?>
</ol>
