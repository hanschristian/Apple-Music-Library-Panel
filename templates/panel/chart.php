<?php
/**
 * Lines of the visits. The numbers are also in a table, and in the title of each day.
 *
 * @var array<string, array{pageviews: int, visitors: int, sessions: int}> $series
 * @var callable(string): string $label of a day or month
 */
[$width, $height, $left, $bottom, $top] = [760, 240, 48, 26, 10];
$most = max(1, ...array_values(array_map(max(...), $series)));
$step = 10 ** floor(log10($most));
$step = max(1, $most / $step > 5 ? $step * 2 : ($most / $step > 2 ? $step : $step / 2));
$limit = ceil($most / $step) * $step;
$days = array_keys($series);
$x = static fn (int $i): float => round($left + $i * ($width - $left - 8) / max(1, count($days) - 1), 1);
$y = static fn (float $value): float => round($height - $bottom - $value * ($height - $bottom - $top) / $limit, 1);
$every = max(1, (int) ceil(count($days) / 7));
$band = ($width - $left - 8) / max(1, count($days) - 1);
$names = ['pageviews', 'visitors', 'sessions'];
?>
<figure class="chart">
<figcaption><ul><?php foreach ($names as $name): ?><li class="<?= $name ?>"><svg width="28" height="10" viewBox="0 0 28 10" aria-hidden="true"><path class="line" d="M0 5H28"/></svg> <?= $this->t("panel.visits.$name") ?></li><?php endforeach ?></ul></figcaption>
<svg viewBox="0 0 <?= $width ?> <?= $height ?>" role="img" aria-label="<?= $this->t('panel.chart_label') ?>">
<?php for ($value = 0; $value <= $limit; $value += $step): ?>
<path class="grid" d="M<?= $left ?> <?= $y($value) ?>H<?= $width - 8 ?>"/><text x="<?= $left - 8 ?>" y="<?= $y($value) + 4 ?>" text-anchor="end"><?= $this->number((int) $value) ?></text>
<?php endfor ?>
<?php foreach ($days as $i => $day): ?>
<?php if ($i % $every === 0): ?>
<text x="<?= $x($i) ?>" y="<?= $height - 6 ?>" text-anchor="<?= $i === 0 ? 'start' : ($i === count($days) - 1 ? 'end' : 'middle') ?>"><?= self::e(strlen($day) === 7 ? $label($day) : ltrim(substr($day, 8), '0') . '/' . ltrim(substr($day, 5, 2), '0')) ?></text>
<?php endif ?>
<?php endforeach ?>
<?php foreach ($names as $name): ?>
<path class="line <?= $name ?>" d="<?php foreach ($days as $i => $day): ?><?= $i ? 'L' : 'M' ?><?= $x($i) ?> <?= $y($series[$day][$name]) ?><?php endforeach ?>"/>
<?php endforeach ?>
<?php foreach ($days as $i => $day): ?>
<g class="day"><rect x="<?= round($x($i) - $band / 2, 1) ?>" y="<?= $top ?>" width="<?= round($band, 1) ?>" height="<?= $height - $bottom - $top ?>"/><?php foreach ($names as $name): ?><circle class="<?= $name ?>" cx="<?= $x($i) ?>" cy="<?= $y($series[$day][$name]) ?>" r="4"/><?php endforeach ?><title><?= self::e($label($day)) ?><?php foreach ($names as $name): ?>

<?= $this->t("panel.visits.$name") ?>: <?= $this->number($series[$day][$name]) ?><?php endforeach ?></title></g>
<?php endforeach ?>
</svg>
</figure>
