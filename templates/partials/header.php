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
<section <?= $this->highlight() ?> aria-labelledby="page-h"><div class="htext"><h1 id="page-h"<?= isset($lang) ? " lang=\"$lang\"" : '' ?>><?= self::e($title) ?></h1>
<?= ($facts ?? '') === '' ? '' : "<p class=\"note\">$facts</p>" ?><?= $text ?? '' ?>
</div></section>
