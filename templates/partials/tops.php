<?php
/**
 * Top or last albums or songs of a part of the library.
 *
 * @var string $list top_albums, top_songs, last_albums or last_songs
 * @var MusicLibrary\Storage\Scope $scope
 * @var int $limit
 * @var string $view of the albums: see View::albumsAs()
 * @var string $name of the part, or empty for the whole library
 */
$albums = str_ends_with($list, 'albums');
$kind = str_starts_with($list, 'top') ? 'plays' : 'ago';
$rows = match ($list) {
    'top_albums' => $this->insights->topAlbums($scope, $limit),
    'top_songs' => $this->insights->topSongs($scope, $limit),
    'last_albums' => $this->insights->lastAlbums($scope, $limit),
    'last_songs' => $this->insights->lastSongs($scope, $limit),
};
if (!$rows) {
    return;
}
$id = strtr($list, '_', '-');
$title = $this->text->t($name === '' ? "blocks.$list" : "blocks.{$list}_in", ['n' => $limit, 'name' => $name]);
?>
<section class="card" aria-labelledby="<?= $id ?>"><?= $this->head($id, $title, $name === '' && str_starts_with($list, 'top') ? $this->more('charts/', 'titles.more_charts') : null, $list) ?>
<?= $albums
    ? $this->albumsAs($view, $rows, $kind, $kind === 'plays')
    : $this->partial('songs', ['songs' => $rows, 'kind' => $kind, 'ranked' => $kind === 'plays']) ?>
</section>
