<?php
/** Blocks of the page of a genre, grouping, language or country. $page['term'] is CatalogStore::term(). */
return [
    'header' => function (array $page): void {
        $term = $page['term'];
        $summary = $this->t('pages.term_summary', [
            'songs' => $this->text->n('units.song', $term['songs']),
            'albums' => $this->text->n('units.album', $page['album_total']),
            'artists' => $this->text->n('units.artist', count($page['artists'])),
        ]); ?>
<section <?= $this->highlight() ?> aria-labelledby="term-h"><div class="htext"><p class="kicker"><?= $this->t("kind.{$term['kind']}") ?></p>
<h1 id="term-h" class="long-title"><?= self::e($page['name']) ?></h1>
<p class="note"><?= $this->facts($summary, self::e($this->text->totalLength($term['length'])), $this->pageOf($page['pager'])) ?></p>
<?= $this->crossForm($page, ($page['decades'] ? '<p class="chips">' . implode(' ', array_map(
    fn (string $decade): string => $this->cross($page, ['kind' => 'decade', 'name' => $decade, 'path' => "date/$decade/"]),
    $page['decades']
)) . '</p>' : '') . "<button type=\"submit\" class=\"btn minor\" title=\"{$this->t('combine.from_title', ['name' => $page['name']])}\">{$this->t('combine.from')}</button>") ?>

</div></section>
<?php },

    'radios' => function (array $page, array $block): void {
        $isOf = fn (array $s): bool => in_array($page['term']['path'], array_column($this->stationGenres($s), 'path'), true);
        $stations = $page['term']['kind'] === 'genre' ? $this->stationList($page, $block, $isOf) : '';
        if ($stations): ?>
<section class="card" aria-labelledby="radios-h"><?= $this->head('radios-h', $this->text->t('blocks.genre_radios', ['name' => $page['name']]), $this->more('radio/', 'nav_titles.radios'), 'genre_radios') ?>
<?= $stations ?>
</section>
<?php endif;
    },

    'artists' => function (array $page): void {
        if ($page['artists']): ?>
<section class="card" aria-labelledby="artists-h"><h2 id="artists-h"><?= $this->t('headings.artists') ?></h2><ul class="cols">
<?php foreach ($page['artists'] as $artist): ?>
<li><?= $this->artist($artist) ?><?= $artist['albums'] ? " <span class=\"note\">{$this->n('units.album', $artist['albums'])}</span>" : '' ?></li>
<?php endforeach ?>
</ul></section>
<?php endif;
    },
];
