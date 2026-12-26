<?php
/** Blocks of a page that the owner writes. $page['own'] is one of View::ownPages(). */
return [
    'header' => function (array $page): void {
        echo $this->editor?->ownTitle($page['own']) ?? $this->partial('header', ['title' => $page['name'], 'lang' => $page['own']['lang']]);
    },

    'content' => function (array $page): void {
        $own = $page['own'];
        if ($this->editor !== null) {
            echo $this->editor->ownContent($own);
        } elseif ($own['html'] !== '') {
            echo '<div class="card prose"' . ($own['lang'] === null ? '' : " lang=\"{$own['lang']}\"") . ">{$own['html']}</div>";
        }
    },
];
