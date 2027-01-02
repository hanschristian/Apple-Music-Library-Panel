<?php
/** Blocks of the page of one chart of the statistics, with all its values. */
use MusicLibrary\Render\Statistics;

return [
    'header' => function (array $page): void {
        echo $this->partial('header', ['title' => $page['name'], 'facts' => self::e($page['description'])]);
    },

    'values' => function (array $page): void {
        $rows = Statistics::rows($page['chart'], $this); ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>">
<?= $rows ? $this->partial('bars', ['rows' => $rows, 'kind' => 'number']) : '<p class="note">' . $this->t('modules.stats.empty') . '</p>' ?>
</section>
<?php },
];
