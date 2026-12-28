<?php
/**
 * Card with a list of albums, which can be sorted and shown as covers or as a table.
 *
 * @var array<string, mixed> $page with albums, pager, sort, is_table, view, genres and without: see MusicLibrary\Render\Pages
 * @var string $title HTML
 * @var bool $isByOne all of them are by the artist that the page is about
 */
$list = $page['is_table']
    ? $this->partial('album-table', array_intersect_key($page, ['albums' => 0, 'genres' => 0, 'sort' => 0, 'without' => 0]))
    : $this->partial('gallery', ['albums' => $page['albums'], 'artist' => !$isByOne]);
$tools = '';
if ($page['pager']['total'] > 1 || count($page['albums']) > 1) {
    // The order stays when the covers become a table, and the table when the order changes.
    $asked = $page['sort']['asked'];
    $query = implode('&', array_filter([
        isset($page['combination']) ? $page['combination']->query() : '',
        $page['is_table'] ? '' : "{$page['view']}=list",
        $asked === null ? '' : "{$page['sort']['name']}=$asked",
    ]));
    $to = $page['is_table'] ? 'covers' : 'list';
    $tools = ($page['is_table'] ? "<input type=\"hidden\" name=\"{$page['view']}\" value=\"list\">" : '')
        . $this->sortBar($page['sort'], $this->link(
            $page['pager']['base'] . ($query === '' ? '' : "?$query") . (isset($page['pager']['name']) ? "#{$page['pager']['name']}-list" : ''),
            $this->text->t("album_views.$to"),
            $this->text->t("album_views.{$to}_title"),
            ' class="btn small"'
        ));
}
?>
<section class="card" aria-labelledby="albums-h"><h2 id="albums-h"><?= $title ?></h2>
<?= $this->sortable($page, $tools . $list) ?>
</section>
