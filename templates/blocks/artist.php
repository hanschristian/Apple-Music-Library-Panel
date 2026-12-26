<?php
/** Blocks of the page of an artist. $page['artist'] is CatalogStore::artist(). */
use MusicLibrary\Storage\Scope;

$photo = function (array $artist, string $class = ''): string {
    $photo = $this->images->photo($artist['path']);
    if ($photo !== null) {
        $alt = $this->t($artist['members'] ? 'alt.artist_mosaic' : 'alt.artist_photo', ['name' => $artist['name']]);
        return "<img class=\"cover$class\" src=\"{$this->url($photo['large'])}\" srcset=\"{$this->url($photo['small'])}"
            . " 300w, {$this->url($photo['large'])} 600w\" sizes=\"(max-width: 920px) 160px, 340px\" alt=\"$alt\""
            . ' width="600" height="600" fetchpriority="high">';
    }
    // Without a photo, the cover of the most recent album.
    $albums = [...$artist['own_albums'], ...$artist['appears_on']];
    usort($albums, static fn (array $a, array $b): int => [$b['year'], $b['added_at']] <=> [$a['year'], $a['added_at']]);
    foreach ($artist['is_various'] ? [] : $albums as $album) {
        if ($file = $this->images->largeCover($album['path'])) {
            $alt = $this->t('alt.cover_by', ['title' => $album['title'], 'artist' => $album['artist']]);
            return "<img class=\"cover$class\" src=\"{$this->url($file)}\" alt=\"$alt\" width=\"600\" height=\"600\""
                . ' fetchpriority="high">';
        }
    }
    return "<span class=\"cover nocover$class\"></span>";
};

return [
    'photo' => function (array $page) use ($photo): void { ?>
<section class="card art cvc" aria-label="<?= $this->t('alt.artist_photo', ['name' => $page['artist']['name']]) ?>"><?= $this->replaceable($photo($page['artist']), $this->images->isChosen($page['artist']['path'])) ?></section>
<?php },

    'listen' => function (array $page): void {
        if (!$page['artist']['is_various']) {
            echo $this->partial('listen', ['links' => MusicLibrary\Render\Services::artist($page['artist'])]);
        }
    },

    'about' => function (array $page): void {
        $artist = $page['artist'];
        $discogs = $artist['discogs'];
        $names = fn (array $list): string => implode(', ', array_map(
            fn (string $name): string => $this->link($this->catalog->artistPath($name), $name),
            $list
        ));
        $links = array_map(function (string $url): string {
            $text = (string) preg_replace('~^https?://(www\.)?~', '', $url);
            return $this->external($url, mb_strimwidth($text, 0, 40, '…'), $this->text->t('titles.external'));
        }, array_slice($discogs['links'] ?? [], 0, 8));
        $country = $artist['country'] === null ? []
            : [['kind' => 'country', 'name' => $artist['country'], 'path' => $artist['country_path']]];
        $facts = $this->fact('country', $this->terms($country), 'chips')
            . $this->fact('genres', $this->terms(array_slice($artist['genres'], 0, 12)), 'chips')
            . $this->fact('languages', $this->terms($artist['languages']), 'chips')
            . $this->fact('credited_artists', $this->artists($artist['members']))
            . $this->fact('joint_credits', $this->artists($artist['credited_in']))
            . $this->fact('real_name', self::e($discogs['realname'] ?? ''))
            . $this->fact('members', $names($discogs['members'] ?? []))
            . $this->fact('groups', $names($discogs['groups'] ?? []))
            . $this->fact('aliases', $names($discogs['aliases'] ?? []))
            . $this->fact('links', implode(' · ', $links));
        if ($facts !== ''): ?>
<section class="card" aria-labelledby="about-h"><h2 id="about-h" class="label"><?= $this->t('headings.about') ?></h2><dl class="meta"><?= $facts ?></dl></section>
<?php endif;
    },

    'header' => function (array $page) use ($photo): void {
        $artist = $page['artist']; ?>
<section class="card highlight head" aria-labelledby="artist-h">
<?php if ($this->layout->has('artist', 'photo')): ?>
<div class="cvn"><?= $this->replaceable($photo($artist, ' small'), $this->images->isChosen($artist['path'])) ?></div>
<?php endif ?>
<div class="htext"><p class="kicker"><?= $this->t('kind.artist') ?></p>
<h1 id="artist-h" class="cl2"><?= self::e($artist['name']) ?></h1>
<p class="m"><?= $this->facts(
    $artist['albums'] ? $this->n('units.album', $artist['albums']) : '',
    $this->n('units.song', $artist['songs']),
    $artist['plays'] ? $this->n('units.play', $artist['plays']) : '',
    $this->pageOf($page['pager'])
) ?></p>
<?php if ($page['pager']['number'] === 1 && ($artist['discogs']['profile'] ?? '')): ?>
<div class="profile"><?= $this->paragraphs($artist['discogs']['profile']) ?></div>
<?php endif ?>
</div></section>
<?php },

    'top_songs' => function (array $page, array $block): void {
        echo $this->tops('top_songs', Scope::artist($page['artist']['id']), $block, $page['artist']['name']);
    },

    'last_songs' => function (array $page, array $block): void {
        echo $this->tops('last_songs', Scope::artist($page['artist']['id']), $block, $page['artist']['name']);
    },

    'albums' => function (array $page): void {
        $albums = $page['artist']['own_albums'];
        $order = $this->layout->option('artist', 'album_order', 'year_asc');
        if ($order === 'year_desc') {
            $albums = array_reverse($albums);
        } elseif ($order === 'plays') {
            usort($albums, static fn (array $a, array $b): int => $b['plays'] <=> $a['plays']);
        }
        if ($albums): ?>
<section class="card" aria-labelledby="albums-h"><h2 id="albums-h"><?= $this->t('headings.albums') ?></h2>
<?= $this->partial('gallery', ['albums' => $albums, 'artist' => false]) ?>
</section>
<?php endif;
    },

    'appears_on' => function (array $page): void {
        if ($page['artist']['appears_on']): ?>
<section class="card" aria-labelledby="appears-h"><h2 id="appears-h"><?= $this->t('headings.appears_on') ?></h2>
<?= $this->partial('gallery', ['albums' => $page['artist']['appears_on']]) ?>
</section>
<?php endif;
    },

    'songs' => function (array $page): void {
        $artist = $page['artist'];
        $others = $artist['is_various'] || array_diff(array_column($page['songs'], 'artist'), [$artist['name']]);
        echo $this->songList($page, ['artist' => (bool) $others]);
    },
];
