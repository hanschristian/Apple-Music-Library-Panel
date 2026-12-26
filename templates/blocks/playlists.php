<?php
/** Blocks of the list of playlists. */
return [
    'header' => function (array $page): void {
        echo $this->partial('header', ['title' => $page['name'], 'facts' => $this->n('units.playlist', $page['total'])]);
    },

    'tree' => function (array $page): void {
        // Playlists of a folder, and of the folders inside it.
        $tree = function (string $folder) use (&$tree, $page): string {
            $html = '<ul class="tree">';
            foreach ($page['children'][$folder] ?? [] as $playlist) {
                $isFolder = $playlist['kind'] === 'folder';
                $title = $this->text->t($isFolder ? 'titles.folder' : 'titles.playlist');
                $link = $this->link($playlist['path'], $this->cut($playlist['name']), $title);
                $total = $isFolder
                    ? $this->n('units.playlist', count($page['children'][$playlist['uid']] ?? []))
                    : $this->number($playlist['items']);
                $html .= '<li>' . ($isFolder ? "<strong>$link</strong>" : $link) . " <span class=\"m\">$total</span>"
                    . ($isFolder ? $tree($playlist['uid']) : '');
            }
            return "$html</ul>";
        }; ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>"><?= $tree('') ?></section>
<?php },
];
