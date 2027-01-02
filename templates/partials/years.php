<?php
/** @var array<int, int> $years songs by year */
?>
<ul class="pills years">
<?php foreach ($years as $year => $songs): ?>
<li><?= $this->year($year) ?> <span class="note number"><?= $this->number($songs) ?></span></li>
<?php endforeach ?>
</ul>
