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

    'list' => function (array $page): void {
        $value = fn (array $term): string => match (true) {
            $page['sort']['order']->column === 'plays' => $this->n('units.play', $term['plays']),
            $page['kind'] === 'country' => $this->n('units.artist', $term['artists']),
            default => $this->number($term['songs']),
        }; ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t("index_titles.{$page['kind']}") ?></h2>
<?php ob_start() ?>
<ul class="cols">
<?php foreach ($page['terms'] as $term): ?>
<li><?= $this->term($term) ?> <span class="note number"><?= $value($term) ?></span></li>
<?php endforeach ?>
</ul>
<?php $list = (string) ob_get_clean() ?>
<?= $this->sortable($page, (count($page['terms']) > 1 ? $this->sortBar($page['sort']) : '') . $list) ?>
</section>
<?php },
];
