<?php
/** Blocks of the page of the credits of the images. */
use MusicLibrary\Render\Images;
use MusicLibrary\Render\Pages;

$photos = array_filter($this->catalog->photos(), fn (array $p): bool => !$this->images->isChosen($p['artist_path'])
    && $this->images->photo($p['artist_path']) !== null);
$images = array_filter(
    $this->own->allBackgrounds(),
    fn (array $i): bool => $i['author'] . $i['license'] . $i['source'] !== '' && $this->images->own($i['file']) !== null
);

return [
    'header' => function (array $page) use ($photos, $images): void {
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->n('units.photo', count($photos) + count($images)),
            'text' => '<p class="lead">' . $this->t('credits.intro') . '</p>',
        ]);
    },

    'photos' => function (array $page) use ($photos, $images): void {
        if ($photos): ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>"><div class="scroll"><table><caption class="spoken"><?= $this->t('credits.title') ?></caption>
<thead><tr><th scope="col"><?= $this->t('credits.photo') ?></th><th scope="col"><?= $this->t('credits.artist') ?></th><th scope="col"><?= $this->t('credits.author') ?></th><th scope="col"><?= $this->t('credits.license') ?></th><th scope="col"><?= $this->t('credits.source') ?></th></tr></thead>
<tbody>
<?php foreach ($photos as $photo): ?>
<?php $source = $this->text->t("credits.sources.{$photo['source']}") ?>
<?php $license = ($photo['license'] ?? '') ?: $this->text->t("credits.terms_{$photo['source']}") ?>
<tr><td><?= $this->thumbnail($this->images->photo($photo['artist_path'])['small']) ?></td><th scope="row"><?= $this->artist($photo) ?></th><td><?= self::e(($photo['author'] ?? '') ?: $this->text->t('credits.unknown')) ?></td><td><?= $this->external($photo['license_url'] ?? '', $license, $this->text->t('credits.license_title')) ?></td><td><?= $this->external($photo['page'] ?? '', $source, $this->text->t('credits.source_title', ['source' => $source])) ?></td></tr>
<?php endforeach ?>
</tbody></table></div></section>
<?php endif;
        $rows = '';
        foreach ($images as $image) {
            $target = (new Pages($this))->find($image['path']);
            if ($target === null || ($target['own']['published'] ?? true) == false) {
                continue;
            }
            $name = $target['name'] === '' ? $this->custom('title') : $target['name'];
            $site = self::siteName($image['source']);
            $rows .= '<tr><td>' . $this->thumbnail($this->images->own(Images::SMALL . $image['file'])) . '</td><th scope="row">' . $this->link($image['path'], $name)
                . '</th><td>' . self::e($image['author'] ?: $this->text->t('credits.unknown')) . '</td><td>' . self::e($image['license'])
                . '</td><td>' . $this->external($image['source'], $site, $this->text->t('credits.source_title', ['source' => $site])) . "</td></tr>\n";
        }
        if ($rows !== ''): ?>
<section class="card" aria-labelledby="page-images"><h2 id="page-images"><?= $this->t('credits.pages') ?></h2><div class="scroll"><table><caption class="spoken"><?= $this->t('credits.pages') ?></caption>
<thead><tr><th scope="col"><?= $this->t('credits.photo') ?></th><th scope="col"><?= $this->t('credits.page') ?></th><th scope="col"><?= $this->t('credits.author') ?></th><th scope="col"><?= $this->t('credits.license') ?></th><th scope="col"><?= $this->t('credits.source') ?></th></tr></thead>
<tbody>
<?= $rows ?>
</tbody></table></div></section>
<?php endif;
    },
];
