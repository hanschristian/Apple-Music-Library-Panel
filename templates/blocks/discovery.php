<?php
/** Blocks of the page of one list of the discoveries, with all its items, as they are in discover/. */
return [
    'header' => function (array $page): void {
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(
                $this->n($page['list'] === 'quiet_artists' ? 'units.artist' : 'units.album', $page['total']),
                $this->pageOf($page['pager'])
            ),
            'text' => "<p class=\"note\">{$this->t("modules.{$page['list']}.help")}</p>",
        ]);
    },

    'list' => function (array $page): void { ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>">
<?= $page['items'] ? $this->discovered($page['list'], $page['items'], $this->layout->block('discover', $page['list'])['view'] ?? 'list') : '<p class="note">' . $this->t('discover.empty') . '</p>' ?>
<?= $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
<?php },
];
