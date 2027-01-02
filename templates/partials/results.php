<?php
/**
 * Results of the search, with the text where the words are.
 *
 * @var list<array{kind: string, item: array<string, mixed>, excerpt: string}> $rows
 * @var bool $mixed they are of several kinds, so each one says its own
 */
?>
<ol class="rows results">
<?php foreach ($rows as ['kind' => $kind, 'item' => $item, 'excerpt' => $excerpt]): ?>
<?php
    $songs = isset($item['songs']) ? $this->n('units.song', $item['songs']) : '';
    [$image, $name, $about] = match ($kind) {
        'song' => [$this->playable($item), $this->song($item), [$this->artist($item), $this->album($item), $this->year($item['year'])]],
        'album' => [$this->playable($item), $this->album($item), [$this->artist($item), $this->year($item['year'])]],
        'artist' => [
            $this->thumbnail($this->images->photo($item['artist_path'])['small'] ?? null), $this->artist($item),
            [$item['albums'] ? $this->n('units.album', $item['albums']) : '', $item['path'] === null ? '' : $this->term($item)],
        ],
        'playlist' => [$this->thumbnail($this->playlistImage($item)), $this->link($item['path'], $item['name'], $this->text->t('titles.playlist')), [$songs]],
        'radio' => [$this->thumbnail($this->stationLogo($item)), $this->link($item['path'], $item['name'], $this->text->t('titles.radio')), []],
        'page' => [$this->thumbnail(null), $item['path'] === null
            ? $this->link($this->ownPages()[$item['id']]['path'], $this->ownPages()[$item['id']]['title'])
            : $this->link($item['path'], $this->pageName($item['path'])), []],
        'year' => [$this->thumbnail(null), $this->year($item['date']), [$songs]],
        'decade' => [$this->thumbnail(null), $this->decade("{$item['date']}s"), [$songs]],
        default => [$this->thumbnail(null), $this->term($item), [$songs]],
    };
?>
<li><?= $image ?> <span class="main"><span class="title"><?= $name ?></span> <span class="detail"><?= $this->facts($mixed ? $this->t("kind.$kind") : '', ...$about) ?></span><?= $excerpt === '' ? '' : " <span class=\"excerpt\">$excerpt</span>" ?></span><?= $kind === 'song' && $item['plays'] ? " <span class=\"value\">{$this->n('units.play', $item['plays'])}</span>" : '' ?></li>
<?php endforeach ?>
</ol>
