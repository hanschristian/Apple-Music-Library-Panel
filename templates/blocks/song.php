<?php
/** Blocks of the page of a song. $page['song'] is CatalogStore::song(). */
$cover = function (array $song, string $class = ''): string {
    $file = $this->images->largeCover($song['album_path']);
    if ($file !== null && $this->editor !== null) {
        return "<img class=\"cover$class\" src=\"{$this->url($file)}\" alt=\"\" width=\"600\" height=\"600\">";
    }
    return $file === null ? "<span class=\"cover nocover$class\"></span>"
        : "<a href=\"{$this->url($song['album_path'])}\" title=\"" . self::e($song['album']) . "\"><img class=\"cover$class\""
            . " src=\"{$this->url($file)}\" alt=\"" . $this->t('alt.cover', ['title' => $song['album']])
            . '" width="600" height="600" fetchpriority="high"></a>';
};

return [
    'cover' => function (array $page) use ($cover): void { ?>
<section class="card art cvc" aria-label="<?= $this->t('alt.cover', ['title' => $page['song']['album']]) ?>"><?= $this->replaceable($cover($page['song']), $this->images->isChosen($page['song']['album_path'])) ?></section>
<?php },

    'vote' => function (array $page): void {
        if ($this->takes('votes')): ?>
<section class="card" aria-labelledby="vote-h"><h2 id="vote-h" class="label"><?= $this->link('votes/', $this->text->t('votes.title'), $this->text->t('nav_titles.votes')) ?></h2>
<form method="post" action="<?= $this->url('votes/') ?>"><p><?= $this->t('votes.ask') ?></p><?= $this->voteButton($page['song']) ?><p class="voted" role="status"></p></form></section>
<?php endif;
    },

    'details' => function (array $page): void {
        $song = $page['song'];
        $number = fn (?int $n, ?int $total, string $key): string => !$n ? '' : ($total
            ? $this->t($key, ['n' => $n, 'total' => $total])
            : (string) $n);
        $stars = intdiv($song['rating'] ?? 0, 20);
        $playlists = array_map(
            fn (array $p): string => $this->link($p['path'], $p['name'], $this->text->t('titles.playlist')),
            $song['playlists']
        );
        $date = fn (?int $time): string => $time ? self::e($this->text->date($time)) : ''; ?>
<section class="card" aria-labelledby="details-h"><h2 id="details-h" class="label"><?= $this->t('headings.details') ?></h2><dl class="meta">
<?= $this->fact('grouping', $this->terms($song['terms']['grouping']), 'chips') ?>
<?= $this->fact('year', trim($this->year($song['year']) . ' ' . $this->decade(MusicLibrary\Sync\LibraryBuilder::decade($song['year']))), 'chips') ?>
<?= $this->fact('original_year', $song['original_year'] === $song['year'] ? '' : $this->year($song['original_year'])) ?>
<?= $this->fact('track', $this->facts(
    $number($song['track'], $song['track_total'], 'track_of'),
    $song['disc_total'] > 1 ? $number($song['disc'], $song['disc_total'], 'disc_of') : ''
)) ?>
<?php foreach (['composer', 'lyricist', 'conductor', 'remixer'] as $field): ?>
<?= $song[$field] ? $this->fact($field, $this->people($song[$field])) : '' ?>
<?php endforeach ?>
<?php foreach (['work', 'bpm', 'musical_key', 'label', 'catalog_number', 'isrc', 'copyright'] as $field): ?>
<?= $this->fact($field, self::e($song[$field])) ?>
<?php endforeach ?>
<?= $this->fact('duration', $this->text->length($song['length'])) ?>
<?= $this->fact('file', $this->abbr($this->text->file($song))) ?>
<?= $this->fact('plays', $this->facts(
    $this->number($song['play_count']),
    $song['scrobbles'] ? $this->n('units.scrobble', $song['scrobbles']) : '',
    $song['skip_count'] ? $this->n('units.skip', $song['skip_count']) : ''
)) ?>
<?= $this->fact('last_played', $date($song['last_played_at'])) ?>
<?= $this->fact('added', $date($song['added_at'])) ?>
<?= $this->fact('loved', $song['loved'] ? '<span class="love" aria-hidden="true">♥</span> ' . $this->t('affirmative') : '') ?>
<?= $this->fact('rating', $stars ? '<span aria-hidden="true">' . str_repeat('★', $stars) . '</span><span class="vh">' . $this->t('rating_of', ['n' => $stars]) . '</span>' : '') ?>
<?= $this->fact('playlists', implode(', ', $playlists)) ?>
<?= $this->fact('comments', self::e($song['comments'])) ?>
</dl></section>
<?php },

    'header' => function (array $page) use ($cover): void {
        $song = $page['song'];
        $terms = $song['terms']; ?>
<section <?= $this->highlight() ?> aria-labelledby="song-h" data-song>
<?php if ($this->layout->has('song', 'cover')): ?>
<div class="cvn"><?= $this->replaceable($cover($song, ' small'), $this->images->isChosen($song['album_path'])) ?></div>
<?php endif ?>
<div class="htext"><p class="kicker"><?= $this->t('kind.song') ?></p>
<h1 id="song-h" class="cl2"><?= self::e($song['title']) ?><?= $song['loved'] ? $this->heart() : '' ?></h1>
<p class="by"><?= $this->facts($this->artist($song), $this->album($song)) ?></p>
<p class="chips"><?= $this->year($song['year']) ?> <?= $this->terms([...$terms['genre'], ...$terms['language'], ...$terms['country']]) ?></p>
<p class="m"><?= $this->facts($this->text->length($song['length']), $song['plays'] ? $this->n('units.play', $song['plays']) : '') ?></p></div></section>
<?php },

    // Who can listen to the songs of the Mac has that player, or YouTube's while the Mac is off.
    // Nothing is asked of YouTube until the player is opened. Its frame then needs the address of the website, which the pages do not give.
    'listen' => function (array $page): void {
        $song = $page['song'];
        $youtube = MusicLibrary\Render\Services::player($song);
        ob_start();
        if ($this->listening !== null && ($this->listening === 'on' || $youtube === null)) {
            echo $this->partial('queue', ['songs' => [$song], 'path' => $song['path']]);
        } elseif ($youtube !== null) { ?>
<details class="video"><summary class="btn primary" title="<?= $this->t('titles.play_song', ['title' => $song['title'], 'service' => $this->text->t('listen_services.youtube')]) ?>"><span aria-hidden="true">▶︎</span><?= $this->t('player.play') ?></summary>
<template><iframe src="<?= self::e($youtube) ?>" title="<?= $this->t('player.title', ['title' => $song['title']]) ?>" allow="autoplay; encrypted-media; fullscreen; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin"></iframe></template></details>
<?php }
        echo $this->partial('listen', [
            'player' => (string) ob_get_clean(), 'links' => MusicLibrary\Render\Services::song($song), 'isWide' => true,
        ]);
    },

    'lyrics' => function (array $page): void {
        $lyrics = trim($page['song']['lyrics'] ?? '');
        if ($lyrics !== ''): ?>
<section class="card" aria-labelledby="lyrics-h"><h2 id="lyrics-h"><?= $this->t('headings.lyrics') ?></h2>
<?= $lyrics === '[Instrumental]' ? '<p class="m">' . $this->t('instrumental') . '</p>' : '<div class="lyrics inner" tabindex="0" role="region" aria-labelledby="lyrics-h">' . $this->paragraphs($lyrics) . '</div>' ?>
</section>
<?php endif;
    },

    'related' => function (array $page, array $block): void {
        $songs = $this->related->find($page['song'], $block['limit'], $this->catalog);
        $why = fn (array $why): string => isset($why['reason']) ? $this->t("why.{$why['reason']}") : $this->facts(
            $this->terms($why['terms'], ' · '),
            $this->decade(MusicLibrary\Sync\LibraryBuilder::decade($why['year']))
        );
        if ($songs): ?>
<section class="card" aria-labelledby="related-h"><?= $this->head('related-h', $this->text->t('modules.related_songs.title'), '', 'related_songs') ?>
<ol class="rows">
<?php foreach ($songs as $song): ?>
<li><?= $this->cover($song['album_path']) ?><span class="main"><span class="t"><?= $this->song($song) ?></span><span class="s"><?= $this->artist($song) ?></span></span><span class="v why"><?= $why($song['why']) ?></span>
<?php endforeach ?>
</ol></section>
<?php endif;
    },

    'versions' => function (array $page): void {
        if ($page['song']['versions']): ?>
<section class="card" aria-labelledby="versions-h"><h2 id="versions-h"><?= $this->t('headings.other_versions') ?></h2>
<ol class="rows">
<?php foreach ($page['song']['versions'] as $song): ?>
<li><?= $this->cover($song['album_path']) ?><span class="main"><span class="t"><?= $this->song($song) ?></span><span class="s"><?= $this->facts($this->album($song), $this->year($song['year'])) ?></span></span><span class="v"><?= $this->text->length($song['length']) ?></span>
<?php endforeach ?>
</ol></section>
<?php endif;
    },
];
