<?php
/** Blocks of the list of playlists. */
return [
    'header' => function (array $page): void {
        echo $this->partial('header', ['title' => $page['name'], 'facts' => $this->n('units.playlist', $page['total'])]);
    },

    // A card for each folder with playlists, and one for the playlists without a folder.
    'tree' => function (array $page): void {
        foreach ($page['folders'] ?? (new MusicLibrary\Render\Pages($this))->playlistFolders()[0] as $i => $folder):
            $title = $folder['name'] ?? $this->text->t('headings.other_playlists');
            $more = isset($folder['path']) ? [$folder['path'], $this->text->t('titles.folder')] : null; ?>
<section class="card" aria-labelledby="folder-<?= $i ?>"><?= $this->head("folder-$i", $title, $more) ?>
<?= $this->partial('playlists', ['playlists' => $folder['playlists']]) ?>
</section>
<?php endforeach;
    },
];
