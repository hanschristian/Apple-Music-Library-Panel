<?php
/**
 * Header of the simple pages.
 *
 * @var string $title
 * @var string $facts HTML
 * @var string $text HTML
 */
?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><h1 id="page-h"><?= self::e($title) ?></h1>
<?= ($facts ?? '') === '' ? '' : "<p class=\"m\">$facts</p>" ?><?= $text ?? '' ?>
</div></section>
