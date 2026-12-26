<?php
/** Blocks of the lists of artists, albums, songs and genres. */
use MusicLibrary\Storage\Scope;

$blocks = [];
foreach (['top_albums', 'top_songs', 'last_albums', 'last_songs'] as $list) {
    $blocks[$list] = function (array $page, array $block) use ($list): void {
        echo $this->tops($list, Scope::all(), $block);
    };
}
$bars = function (string $list, string $kind, array $rows, array $block): void {
    if ($rows): ?>
<section class="card" aria-labelledby="<?= $list ?>"><?= $this->head($list, $this->text->t("blocks.$list", ['n' => $block['limit']]), '', $list) ?>
<?= $this->partial('bars', ['rows' => $rows, 'kind' => $kind, 'ranked' => $kind === 'plays']) ?>
</section>
<?php endif;
};
$blocks['top_artists'] = function (array $page, array $block) use ($bars): void {
    $bars('top_artists', 'plays', $this->artistBars($this->insights->topArtists($block['limit'])), $block);
};
$blocks['last_artists'] = function (array $page, array $block) use ($bars): void {
    $bars('last_artists', 'ago', $this->artistBars($this->insights->lastArtists($block['limit'])), $block);
};
$blocks['top_genres'] = function (array $page, array $block) use ($bars): void {
    $bars('top_genres', 'plays', $this->termBars($this->insights->topTerms('genre', $block['limit'])), $block);
};
$blocks['last_genres'] = function (array $page, array $block) use ($bars): void {
    $bars('last_genres', 'ago', $this->termBars($this->insights->lastTerms('genre', $block['limit'])), $block);
};

return $blocks + [
    'header' => function (array $page): void {
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(self::e($page['summary']), isset($page['pager']) ? $this->pageOf($page['pager']) : ''),
        ]);
    },

    'table' => function (array $page): void {
        if (!isset($page['artists'])) {
            echo $this->songList($page);
            return;
        } ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t('headings.all_artists') ?></h2>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $this->t('table.artist') ?></th><th scope="col"><?= $this->t('table.country') ?></th><th scope="col" class="n"><?= $this->t('table.albums') ?></th><th scope="col" class="n"><?= $this->t('table.songs') ?></th><th scope="col" class="n"><?= $this->t('table.plays') ?></th></tr></thead>
<tbody>
<?php foreach ($page['artists'] as $artist): ?>
<tr><td><?= $this->artist($artist) ?><td><?= $artist['path'] === null ? '' : $this->term($artist) ?><td class="n"><?= $artist['albums'] ?><td class="n"><?= $artist['songs'] ?><td class="n"><?= $artist['plays'] ? $this->number($artist['plays']) : '' ?>

<?php endforeach ?>
</tbody></table></div>
<?= $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
<?php },

    'gallery' => function (array $page): void { ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t('headings.all_albums') ?></h2>
<nav class="sort" aria-label="<?= $this->t('sort.label') ?>"><ul class="seg">
<?php foreach ($page['orders'] as $path => $order): ?>
<?php $name = $this->text->t("pages.album_orders.$order") ?>
<li><?= $this->link($path, $name, $this->text->t('sort.title', ['order' => $name]), $order === $page['order'] ? ' aria-current="page"' : '') ?>

<?php endforeach ?>
</ul></nav>
<?= $this->partial('gallery', ['albums' => $page['albums']]) ?>
<?= $this->partial('pager', ['pager' => $page['pager']]) ?>
</section>
<?php },

    'list' => function (array $page): void { ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t("index_titles.{$page['kind']}") ?></h2><ul class="cols">
<?php foreach ($page['terms'] as $term): ?>
<li><?= $this->term($term) ?> <span class="m n"><?= $this->number($term['songs']) ?></span>
<?php endforeach ?>
</ul></section>
<?php },
];
