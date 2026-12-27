<?php
/** Header of the discoveries. Its lists are blocks of any page: see home.php. */
return [
    'header' => function (array $page): void {
        echo $this->partial('header', ['title' => $page['name'], 'text' => "<p class=\"lead\">{$this->t('discover.intro')}</p>"]);
    },
];
