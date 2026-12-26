<?php
/** Blocks of the page of the credits of the photos. */
$photos = array_filter($this->catalog->photos(), fn (array $p): bool => !$this->images->isChosen($p['artist_path'])
    && $this->images->photo($p['artist_path']) !== null);

return [
    'header' => function (array $page) use ($photos): void {
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->n('units.photo', count($photos)),
            'text' => '<p class="lead">' . $this->t('credits.intro') . '</p>',
        ]);
    },

    'photos' => function (array $page) use ($photos): void {
        if ($photos): ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>"><div class="scroll"><table>
<thead><tr><th scope="col"><?= $this->t('credits.photo') ?></th><th scope="col"><?= $this->t('credits.artist') ?></th><th scope="col"><?= $this->t('credits.author') ?></th><th scope="col"><?= $this->t('credits.license') ?></th><th scope="col"><?= $this->t('credits.source') ?></th></tr></thead>
<tbody>
<?php foreach ($photos as $photo): ?>
<?php $source = $this->text->t("credits.sources.{$photo['source']}") ?>
<?php $license = ($photo['license'] ?? '') ?: $this->text->t("credits.terms_{$photo['source']}") ?>
<tr><td><?= $this->thumbnail($this->images->photo($photo['artist_path'])['small']) ?><td><?= $this->artist($photo) ?><td><?= self::e(($photo['author'] ?? '') ?: $this->text->t('credits.unknown')) ?><td><?= $this->external($photo['license_url'] ?? '', $license, $this->text->t('credits.license_title')) ?><td><?= $this->external($photo['page'] ?? '', $source, $this->text->t('credits.source_title', ['source' => $source])) ?>

<?php endforeach ?>
</tbody></table></div></section>
<?php endif;
    },
];
