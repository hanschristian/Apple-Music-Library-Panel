<?php
/** Blocks of the page of a genre, grouping, language or country. $page['term'] is CatalogStore::term(). */
return [
    'header' => function (array $page): void {
        $term = $page['term'];
        $summary = $this->t('pages.term_summary', [
            'songs' => $this->text->n('units.song', $term['songs']),
            'albums' => $this->text->n('units.album', count($page['albums'])),
            'artists' => $this->text->n('units.artist', count($page['artists'])),
        ]); ?>
<section <?= $this->highlight() ?> aria-labelledby="term-h"><div class="htext"><p class="kicker"><?= $this->t("kind.{$term['kind']}") ?></p>
<h1 id="term-h" class="cl2"><?= self::e($page['name']) ?></h1>
<p class="m"><?= $this->facts($summary, self::e($this->text->totalLength($term['length'])), $this->pageOf($page['pager'])) ?></p>
<?php if ($page['decades']): ?>
<p class="chips"><?= implode(' ', array_map($this->decade(...), $page['decades'])) ?></p>
<?php endif ?>
<?php if ($term['kind'] !== 'grouping'): ?>
<form action="<?= $this->url('combine/') ?>"><button class="btn small" name="<?= $term['kind'] ?>" value="<?= self::e(basename($term['path'])) ?>" title="<?= $this->t('combine.from_title', ['name' => $page['name']]) ?>"><?= $this->t('combine.from') ?></button></form>
<?php endif ?>
</div></section>
<?php },

    'radios' => function (array $page): void {
        $stations = $page['term']['kind'] !== 'genre' ? [] : array_values(array_filter(
            $this->catalog->stations(),
            fn (array $s): bool => in_array($page['term']['path'], array_column($this->stationGenres($s), 'path'), true)
        ));
        if ($stations): ?>
<section class="card" aria-labelledby="radios-h"><?= $this->head('radios-h', $this->text->t('blocks.genre_radios', ['name' => $page['name']]), $this->pill('radio/', 'radios', 'nav_titles.radios'), 'genre_radios') ?>
<?= $this->partial('stations', ['stations' => $stations]) ?>
</section>
<?php endif;
    },

    'artists' => function (array $page): void {
        if ($page['artists']): ?>
<section class="card" aria-labelledby="artists-h"><h2 id="artists-h"><?= $this->t('headings.artists') ?></h2><ul class="cols">
<?php foreach ($page['artists'] as $artist): ?>
<li><?= $this->artist($artist) ?><?= $artist['albums'] ? " <span class=\"m\">{$this->n('units.album', $artist['albums'])}</span>" : '' ?>

<?php endforeach ?>
</ul></section>
<?php endif;
    },

    'albums' => function (array $page): void {
        if ($page['albums']): ?>
<section class="card" aria-labelledby="albums-h"><h2 id="albums-h"><?= $this->t('headings.albums') ?></h2>
<?= $this->partial('gallery', ['albums' => $page['albums']]) ?>
</section>
<?php endif;
    },

    'songs' => function (array $page): void {
        echo $this->songList($page);
    },
];
