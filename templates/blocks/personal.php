<?php
/** Blocks of the personal page. */
return [
    'header' => function (): void {
        echo $this->partial('header', [
            'title' => $this->text->t('nav.personal'),
            'text' => ($this->custom('personal_intro') === '' ? '' : "<div class=\"lead\">{$this->customHtml('personal_intro')}</div>")
                . '<p>' . $this->pill('recent/', 'history', 'nav_titles.recent') . '</p>',
        ]);
    },

    'loved' => function (array $page, array $block): void {
        $songs = [];
        foreach ($this->insights->loved(limit: $block['limit']) as $row) {
            if ($row['song']) {
                $songs[] = ['value' => $row['song']['plays']] + $row['song'];
            }
        }
        $albums = $this->insights->lovedAlbums(6); ?>
<section class="card" aria-labelledby="loved-h"><?= $this->head('loved-h', $this->text->t('nav.loved'), $this->more('loved/', 'nav_titles.loved')) ?>
<?php if ($songs): ?>
<h3><?= $this->t('headings.songs') ?></h3>
<?= $this->partial('songs', ['songs' => $songs, 'kind' => 'plays']) ?>
<?php endif ?>
<?php if ($albums): ?>
<h3><?= $this->t('headings.albums') ?></h3>
<?= $this->partial('gallery', ['albums' => $albums]) ?>
<?php endif ?>
<?= $songs || $albums ? '' : '<p class="m">' . $this->t('loved.empty') . '</p>' ?>
</section>
<?php },
];
