<?php
/**
 * A text written by the owner.
 *
 * @var int $id
 * @var string $title
 * @var string $html
 */
?>
<?php if ($title === ''): ?>
<div class="card prose"><?= $html ?></div>
<?php else: ?>
<section class="card prose" aria-labelledby="text-<?= $id ?>"><h2 id="text-<?= $id ?>"><?= self::e($title) ?></h2><?= $html ?></section>
<?php endif ?>
