<?php
/**
 * Table with a column for each year. The colour of a cell says how strong it is in its row, or its place.
 *
 * @var array<string, mixed> $page that the years are crossed with: see View::cross()
 * @var list<int> $years
 * @var list<array{0: string, 1: list<int|float|null>}> $rows HTML of the name, and value of each year
 * @var string $caption of the table
 * @var string $heading of the names
 * @var string $kind part, from 0 to 1, or place, from 1 on. After the place 100 it is left out
 */
$last = 100;
?>
<div class="scroll"><table class="heat"><caption class="spoken"><?= self::e($caption) ?></caption>
<thead><tr><th scope="col"><?= $this->t($heading) ?></th><?php foreach ($years as $year): ?><th scope="col" class="number"><?= $this->crossHeard($page, $year) ?></th><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($rows as [$name, $values]): ?>
<?php $most = max($values) ?>
<tr><th scope="row"><?= $name ?></th><?php foreach ($values as $value): ?><?php
    if (!$value || ($kind === 'place' && $value > $last)) {
        echo '<td></td>';
        continue;
    }
    $strength = $kind === 'place' ? 1 - log($value) / log($last + 1) : $value / $most;
    $text = $kind === 'place' ? $this->number($value) : self::e($value < .01 ? '<1' : $this->text->number(round(100 * $value)));
?><td class="number" style="--v:<?= round(40 * $strength) ?>%"><?= $text ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
