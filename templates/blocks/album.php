<?php
/** Blocks of the page of an album. $page['album'] is CatalogStore::album(). */
$cover = function (array $album, string $class = ''): string {
    $file = $this->images->largeCover($album['path']);
    return $file === null ? "<span class=\"cover nocover$class\"></span>"
        : "<img class=\"cover$class\" src=\"{$this->image($file)}\" alt=\""
            . $this->t('alt.cover_by', ['title' => $album['title'], 'artist' => $album['artist']])
            . '" width="600" height="600" fetchpriority="high">';
};

return [
    'cover' => function (array $page) use ($cover): void { ?>
<section class="card art art-aside" aria-label="<?= $this->t('alt.cover', ['title' => $page['album']['title']]) ?>"><?= $this->replaceable($cover($page['album']), $this->images->isChosen($page['album']['path'])) ?></section>
<?php },

    // The same players as those of a song, with all the songs of the album.
    'listen' => function (array $page): void {
        $album = $page['album'];
        $addresses = $this->catalog->youtube($album['id'], true);
        $youtube = MusicLibrary\Render\Services::player($addresses);
        echo $this->partial('listen', [
            'links' => MusicLibrary\Render\Services::album($album),
            'player' => match (true) {
                $this->listening !== null && ($this->listening === 'on' || $youtube === null)
                    => $this->partial('queue', ['songs' => $album['tracks'], 'path' => $page['path']]),
                $youtube !== null => $this->partial('youtube', ['item' => $album, 'address' => $youtube, 'addresses' => $addresses]),
                default => '',
            },
        ]);
    },

    'release' => function (array $page): void {
        $album = $page['album'];
        $discogs = $album['discogs'];
        $country = $discogs['release_country'] ?? $album['release_country'];
        $styles = array_map(fn (string $s): array => $this->catalog->termNamed('genre', $s), $discogs['styles'] ?? []);
        $facts = $this->fact('label', self::e($discogs['label'] ?? $album['label']))
            . $this->fact('catalog_number', self::e($discogs['catalog_number'] ?? $album['catalog_number']))
            . $this->fact('release_country', $country ? $this->term($this->catalog->termNamed('country', $country)) : '')
            . $this->fact('format', $this->abbr($discogs['format'] ?? ''))
            . $this->fact('original_year', $album['original_year'] === $album['year'] ? '' : $this->year($album['original_year']))
            . $this->fact('styles', $this->terms($styles), 'chips')
            . $this->fact('copyright', self::e($album['copyright']));
        if ($facts !== ''): ?>
<section class="card" aria-labelledby="release-h"><h2 id="release-h" class="label"><?= $this->t('headings.release') ?></h2><dl class="meta"><?= $facts ?></dl></section>
<?php endif;
    },

    'credits' => function (array $page): void {
        if ($credits = $page['album']['discogs']['credits'] ?? []): ?>
<section class="card" aria-labelledby="credits-h"><h2 id="credits-h" class="label"><?= $this->t('headings.credits') ?></h2><dl class="meta">
<?php foreach ($credits as [$role, $names]): ?>
<dt title="<?= $this->t('fields.credit.help') ?>"><?= self::e($role) ?></dt><dd><?= self::e(implode(', ', $names)) ?></dd>
<?php endforeach ?>
</dl></section>
<?php endif;
    },

    'header' => function (array $page) use ($cover): void {
        $album = $page['album'];
        $country = $album['country'] === null ? []
            : [['kind' => 'country', 'name' => $album['country'], 'path' => $album['country_path']]];
        $discs = count(array_unique(array_map(static fn (array $s): int => $s['disc'] ?: 1, $album['tracks']))); ?>
<section <?= $this->highlight() ?> aria-labelledby="album-h">
<?php if ($this->layout->has('album', 'cover')): ?>
<div class="art-head"><?= $this->replaceable($cover($album, ' small'), $this->images->isChosen($album['path'])) ?></div>
<?php endif ?>
<div class="htext"><p class="kicker"><?= $this->t($album['compilation'] ? 'kind.compilation' : 'kind.album') ?></p>
<h1 id="album-h" class="long-title"><?= self::e($album['title']) ?></h1>
<p class="by"><?= $this->artist($album) ?></p>
<p class="chips"><?= $this->year($album['year']) ?> <?= $this->terms([...$album['genres'], ...$album['languages'], ...$country]) ?></p>
<p class="note"><?= $this->facts(
    $this->n('units.song', $album['songs']),
    $this->text->length($album['length']),
    $discs > 1 ? $this->n('units.disc', $discs) : '',
    $album['plays'] ? $this->n('units.play', $album['plays']) : '',
    $album['added_at'] ? $this->t('added_on', ['date' => $this->text->date($album['added_at'])]) : ''
) ?></p></div></section>
<?php },

    'tracklist' => function (array $page): void {
        $album = $page['album'];
        $is = array_fill_keys(array_diff(['artist', 'plays', 'time'], $page['without']), true);
        $artists = isset($is['artist']) && ($album['is_various'] || array_diff(array_column($album['tracks'], 'artist'), [$album['artist']]));
        $discs = [];
        foreach ($album['tracks'] as $song) {
            $discs[$song['disc'] ?: 1][] = $song;
        } ?>
<section class="card" aria-labelledby="tracks-h"><h2 id="tracks-h"><?= $this->t('headings.tracklist') ?></h2>
<?php foreach ($discs as $disc => $songs): ?>
<?= count($discs) > 1 ? '<h3>' . $this->t('table.disc', ['n' => $disc]) . '</h3>' : '' ?>
<ol class="tracks">
<?php foreach ($songs as $song): ?>
<li><span class="place number"><?= $song['track'] ?></span> <span class="main"><span class="title"><?= $this->playButton($song) . $this->song($song) ?></span><?= $artists ? ' <span class="detail">' . $this->artist($song) . '</span>' : '' ?></span><?php if (isset($is['plays'])): ?> <span class="value number" title="<?= $this->t('table.plays') ?>"><?= $song['plays'] ? $this->number($song['plays']) : '' ?></span><?php endif ?><?php if (isset($is['time'])): ?> <span class="value number" title="<?= $this->t('table.time') ?>"><?= $this->text->length($song['length']) ?></span><?php endif ?></li>
<?php endforeach ?>
</ol>
<?php endforeach ?>
</section>
<?php },

    'notes' => function (array $page): void {
        if ($notes = $page['album']['discogs']['notes'] ?? ''): ?>
<section class="card" aria-labelledby="notes-h"><h2 id="notes-h"><?= $this->t('headings.notes') ?></h2><div class="notes"><?= $this->paragraphs($notes) ?></div></section>
<?php endif;
    },

    'more_by' => function (array $page, array $block): void {
        if ($page['album']['more']): ?>
<section class="card" aria-labelledby="more-h"><h2 id="more-h"><?= $this->t('headings.more_by', ['name' => $page['album']['artist']]) ?></h2>
<?= $this->albumsAs($block['view'], array_slice($page['album']['more'], 0, $block['limit']), artist: false) ?>
</section>
<?php endif;
    },
];
