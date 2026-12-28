<?php
/** Blocks of the page of the votes. */
return [
    'header' => function (array $page): void {
        ob_start(); ?>
<p class="lead"><?= $this->t('votes.intro') ?></p>
<?php if ($page['result'] !== null): ?>
<p class="notice" id="voted" role="status"><?= $this->t("votes.results.{$page['result']}") ?></p>
<?php endif ?>
<?php if ($this->takes('votes')): ?>
<form class="search big" role="search" action="<?= $this->url('votes/') ?>"><label for="vq" class="vh"><?= $this->t('votes.search_label') ?></label><input id="vq" type="search" name="q" value="<?= self::e($page['asked']) ?>" placeholder="<?= $this->t('votes.search_label') ?>" maxlength="100" autocomplete="off" required><button class="btn primary" title="<?= $this->t('votes.search_title') ?>"><?= $this->t('search.button') ?></button></form>
<?php endif ?>
<?php if ($this->takes('recommend')): ?>
<p><?= $this->link('recommend/', $this->text->t('votes.other'), $this->text->t('nav_titles.recommend')) ?></p>
<?php endif ?>
<?php
        echo $this->partial('header', ['title' => $page['name'], 'text' => (string) ob_get_clean()]);
        if ($page['asked'] !== ''): ?>
<section class="card" aria-labelledby="found-h"><h2 id="found-h"><?= $this->t('search.title_query', ['q' => $page['asked']]) ?></h2>
<?= $page['found']
    ? $this->partial('votes', ['songs' => $page['found'], 'isRanked' => false, 'asked' => $page['asked']])
    : '<p>' . $this->t('votes.not_found') . '</p>' ?>
</section>
<?php endif;
    },

    'ranking' => function (array $page, array $block): void {
        $songs = $this->votes->waiting($this->catalog, $block['limit']); ?>
<section class="card" aria-labelledby="ranking-h"><?= $this->head('ranking-h', $this->text->t('modules.votes.title'), null, 'votes') ?>
<?= $songs ? $this->partial('votes', ['songs' => $songs, 'isRanked' => true]) : '<p class="m">' . $this->t('votes.none') . '</p>' ?>
</section>
<?php },

    'listened' => function (array $page, array $block): void {
        if ($songs = $this->votes->played($this->catalog, $block['limit'])): ?>
<section class="card" aria-labelledby="listened-h"><?= $this->head('listened-h', $this->text->t('modules.voted_listened.title'), null, 'voted_listened') ?>
<?= $this->partial('songs', ['songs' => $songs, 'kind' => 'ago']) ?>
</section>
<?php endif;
    },
];
