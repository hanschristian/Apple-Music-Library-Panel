<?php
/**
 * Header of the simple pages.
 *
 * @var string $title
 * @var string $facts HTML
 * @var string $text HTML
 * @var string|null $lang language of the title, when it is not the one of the page
 */
?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><h1 id="page-h"<?= isset($lang) ? " lang=\"$lang\"" : '' ?>><?= self::e($title) ?></h1>
<?= ($facts ?? '') === '' ? '' : "<p class=\"m\">$facts</p>" ?><?= $text ?? '' ?>
</div></section>
