<?php
/** Blocks of the lists of artists, albums, songs and genres. */
$blocks = [];
$bars = function (string $list, array $rows, array $block): void {
    if ($rows): ?>
<section class="card" aria-labelledby="<?= $list ?>"><?= $this->head($list, $this->text->t("blocks.$list", ['n' => $block['limit']]), null, $list) ?>
<?= $this->partial('bars', ['rows' => $rows, 'kind' => 'plays', 'ranked' => true]) ?>
</section>
<?php endif;
};
$blocks['top_artists'] = function (array $page, array $block) use ($bars): void {
    $bars('top_artists', $this->artistBars($this->insights->topArtists($block['limit'])), $block);
};
$blocks['top_genres'] = function (array $page, array $block) use ($bars): void {
    $bars('top_genres', $this->termBars($this->insights->topTerms('genre', $block['limit'])), $block);
};

return $blocks + [
    'mix' => function (array $page): void { ?>
<section class="card" aria-labelledby="mix-h"><h2 id="mix-h"><?= $this->t('panel.blocks.mix') ?></h2>
<p class="note"><?= $this->t('combine.mix_intro') ?></p>
<?= $this->partial('combine', ['id' => 'mix', 'choices' => $page['choices'], 'chosen' => $page['mix']->slugs()]) ?>
</section>
<?php },

    'header' => function (array $page): void {
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(self::e($page['summary']), isset($page['pager']) ? $this->pageOf($page['pager']) : ''),
        ]);
    },

    'table' => function (array $page): void {
        $columns = array_diff_key(['country' => '', 'albums' => 'number', 'songs' => 'number', 'plays' => 'number'], array_flip($page['without']));
        $cell = fn (string $column, array $artist): string => match ($column) {
            'country' => $artist['path'] === null ? '' : $this->term($artist),
            'plays' => $artist['plays'] ? $this->number($artist['plays']) : '',
            default => (string) $artist[$column],
        }; ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t('headings.all_artists') ?></h2>
<?php ob_start() ?>
<div class="scroll"><table><caption class="spoken"><?= $this->t('headings.artists') ?></caption>
<thead><tr><?php foreach (['artist' => ''] + $columns as $name => $class): ?><?= $this->column($name, "table.$name", $page['sort'], $class) ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($page['artists'] as $artist): ?>
<tr><th scope="row"><?= $this->artist($artist) ?></th><?php foreach ($columns as $name => $class): ?><td<?= $class === '' ? '' : " class=\"$class\"" ?>><?= $cell($name, $artist) ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
<?php $table = (string) ob_get_clean() ?>
<?= $this->sortable($page, ($page['pager']['total'] > 1 || count($page['artists']) > 1 ? $this->sortBar($page['sort']) : '') . $table) ?>
</section>
<?php },

    'list' => function (array $page): void {
        $isByPlays = $page['sort']['order']->column === 'plays'; ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t("index_titles.{$page['kind']}") ?></h2>
<?php ob_start() ?>
<ul class="cols">
<?php foreach ($page['terms'] as $term): ?>
<li><?= $this->term($term) ?> <span class="note number"><?= $isByPlays ? $this->n('units.play', $term['plays']) : $this->number($term['songs']) ?></span></li>
<?php endforeach ?>
</ul>
<?php $list = (string) ob_get_clean() ?>
<?= $this->sortable($page, (count($page['terms']) > 1 ? $this->sortBar($page['sort']) : '') . $list) ?>
</section>
<?php },
];
