<?php
/**
 * Card with a list of albums, which can be sorted. The owner chooses whether it has covers or is a table.
 *
 * @var array<string, mixed> $page with albums, pager, sort, is_table, genres and without: see MusicLibrary\Render\Pages
 * @var string $title HTML
 * @var bool $isByOne all of them are by the artist that the page is about
 */
$list = $page['is_table']
    ? $this->partial('album-table', array_intersect_key($page, ['albums' => 0, 'genres' => 0, 'sort' => 0, 'without' => 0]))
    : $this->partial('gallery', ['albums' => $page['albums'], 'artist' => !$isByOne]);
$tools = $page['pager']['total'] > 1 || count($page['albums']) > 1 ? $this->sortBar($page['sort']) : '';
?>
<section class="card" aria-labelledby="albums-h"><h2 id="albums-h"><?= $title ?></h2>
<?= $this->sortable($page, $tools . $list) ?>
</section>
