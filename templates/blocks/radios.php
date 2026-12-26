<?php
/** Blocks of the list of radio stations. */
return [
    'header' => function (array $page): void {
        echo $this->partial('header', [
            'title' => $page['name'], 'facts' => $this->n('units.radio_station', count($this->catalog->stations())),
        ]);
    },

    'stations' => function (array $page): void { ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>"><?= $this->partial('stations', ['stations' => $this->catalog->stations()]) ?></section>
<?php },
];
