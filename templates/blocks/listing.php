<?php
/** Blocks of the lists of artists, albums, songs and genres. */
$blocks = [];
$bars = function (string $list, string $kind, array $rows, array $block): void {
    if ($rows): ?>
<section class="card" aria-labelledby="<?= $list ?>"><?= $this->head($list, $this->text->t("blocks.$list", ['n' => $block['limit']]), null, $list) ?>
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
        }
        $columns = array_diff_key(['country' => '', 'albums' => 'n', 'songs' => 'n', 'plays' => 'n'], array_flip($page['without']));
        $cell = fn (string $column, array $artist): string => match ($column) {
            'country' => $artist['path'] === null ? '' : $this->term($artist),
            'plays' => $artist['plays'] ? $this->number($artist['plays']) : '',
            default => (string) $artist[$column],
        }; ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t('headings.all_artists') ?></h2>
<?php ob_start() ?>
<div class="scroll"><table>
<thead><tr><?php foreach (['artist' => ''] + $columns as $name => $class): ?><?= $this->column($name, "table.$name", $page['sort'], $class) ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($page['artists'] as $artist): ?>
<tr><td><?= $this->artist($artist) ?><?php foreach ($columns as $name => $class): ?><td<?= $class === '' ? '' : " class=\"$class\"" ?>><?= $cell($name, $artist) ?><?php endforeach ?>


<?php endforeach ?>
</tbody></table></div>
<?= $this->sortable($page, (string) ob_get_clean()) ?>
</section>
<?php },

    'gallery' => function (array $page): void { ?>
<section class="card" aria-labelledby="all-h"><h2 id="all-h"><?= $this->t($page['heading']) ?></h2>
<?php
        $order = $page['sort']['order'];
        $buttons = '';
        foreach (array_keys($page['sort']['columns']) as $name) {
            $state = $name === $order->column ? " aria-pressed=\"true\" data-order=\"{$order->direction()}\"" : '';
            $buttons .= $this->sortButton($name, "sort.$name", $page['sort'], $state);
        }
        // The order stays when the covers become a table, and the table when the order changes.
        $asked = $page['sort']['asked'];
        $query = implode('&', array_filter([$page['is_table'] ? '' : 'view=list', $asked === null ? '' : "sort=$asked"]));
        $view = $page['is_table'] ? 'covers' : 'list';
        echo $this->sortable(
            $page,
            ($page['is_table'] ? '<input type="hidden" name="view" value="list">' : '')
            . "<div class=\"sort\"><div class=\"seg\" role=\"group\" aria-label=\"{$this->t('sort.label')}\">$buttons</div>"
            . $this->link(
                $page['pager']['base'] . ($query === '' ? '' : "?$query"),
                $this->text->t("album_views.$view"),
                $this->text->t("album_views.{$view}_title"),
                ' class="btn small"'
            ) . '</div>'
            . $this->partial($page['is_table'] ? 'album-table' : 'gallery', array_intersect_key($page, ['albums' => 0, 'genres' => 0, 'sort' => 0, 'without' => 0]))
        ) ?>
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
