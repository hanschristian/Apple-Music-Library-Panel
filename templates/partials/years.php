<?php
/** @var array<int, int> $years songs by year */
?>
<ul class="pills years">
<?php foreach ($years as $year => $songs): ?>
<li><?= $this->year($year) ?> <span class="m n"><?= $this->number($songs) ?></span>
<?php endforeach ?>
</ul>
