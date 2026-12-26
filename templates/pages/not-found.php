<?= $this->partial('header', [
    'title' => $page['name'],
    'text' => '<p>' . $this->t('pages.not_found.text') . '</p><p class="actions">'
        . $this->link('search/', $this->text->t('pages.not_found.search'), $this->text->t('nav_titles.search'), ' class="btn primary"')
        . ' ' . $this->link('artists/', $this->text->t('pages.not_found.artists'), $this->text->t('nav_titles.artists'), ' class="btn"')
        . '</p>',
]) ?>
