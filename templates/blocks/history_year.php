<?php
/** Blocks of what was played in one year. */

/** @param string $html of the list, or empty when there is nothing */
$card = function (array $page, string $name, string $html): void {
    if ($html !== ''): ?>
<section class="card" aria-labelledby="<?= strtr($name, '_', '-') ?>"><?= $this->head(strtr($name, '_', '-'), $this->text->t("modules.$name.title"), null, $name) ?>
<?= $html ?>
</section>
<?php endif;
};

/**
 * Most played of a year, each one with its place in the year before.
 *
 * @param array<int, array<int|string, int>> $counts by year
 * @param callable(int|string): string $name HTML
 */
$ranking = function (array $page, array $counts, int $limit, callable $name): string {
    $before = $counts[$page['year'] - 1] ?? [];
    $places = $before ? array_combine(array_keys($before), range(1, count($before))) : [];
    $rows = [];
    foreach (array_slice($counts[$page['year']] ?? [], 0, $limit, true) as $id => $plays) {
        $rows[] = [$name($id), $plays, $before ? $this->change(count($rows) + 1, $places[$id] ?? null, $page['year'] - 1) : ''];
    }
    return $rows ? $this->crossForm($page, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays', 'ranked' => true])) : '';
};

$top = function (array $page, int $limit): array {
    [$start, $end] = $this->years->years()[$page['year']];
    return $this->insights->chart($start, $limit, $end);
};

return [
    'header' => function (array $page): void {
        $before = $this->years->totals()[$page['year'] - 1] ?? 0;
        $links = '';
        foreach (array_keys($this->years->totals()) as $year) {
            $links .= '<li>' . $this->link(
                "history/$year/",
                (string) $year,
                $this->text->t('titles.history_year', ['year' => $year]),
                $year === $page['year'] ? ' aria-current="page"' : ''
            ) . '</li>';
        }
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $this->facts(
                $this->n('units.play', $page['plays']),
                $before ? $this->t('history.change', [
                    'change' => ($page['plays'] < $before ? '−' : '+') . $this->text->percent(abs($page['plays'] - $before), $before),
                    'year' => $page['year'] - 1,
                ]) : '',
                $this->n('units.artist', count($this->years->artists()[$page['year']] ?? []))
            ),
            'text' => "<nav class=\"pager\" aria-label=\"{$this->t('history.years')}\"><ul>$links</ul></nav>",
        ]);
    },

    'months' => function (array $page) use ($card): void {
        $months = $this->insights->listeningYear(null, $page['year'])['months'];
        $card($page, 'months', $this->partial('months', ['months' => $months]));
    },

    'year_artists' => function (array $page, array $block) use ($card, $ranking): void {
        $name = fn (int|string $key): string => $this->crossArtist($page, $this->years->artist($key));
        $card($page, 'year_artists', $ranking($page, $this->years->artists(), $block['limit'], $name));
    },

    'year_genres' => function (array $page, array $block) use ($card, $ranking): void {
        $terms = array_column($this->catalog->terms('genre'), null, 'id');
        $name = fn (int $id): string => $this->cross($page, $terms[$id]);
        $card($page, 'year_genres', $ranking($page, $this->years->genres(), $block['limit'], $name));
    },

    'year_albums' => function (array $page, array $block) use ($card, $top): void {
        $albums = $top($page, $block['limit'])['albums'];
        $card($page, 'year_albums', $albums ? $this->albumsAs($block['view'], $albums, 'plays', true) : '');
    },

    'year_songs' => function (array $page, array $block) use ($card, $top): void {
        $songs = $top($page, $block['limit'])['songs'];
        $card($page, 'year_songs', $songs ? $this->partial('songs', ['songs' => $songs, 'kind' => 'plays', 'ranked' => true]) : '');
    },

    'first_heard' => function (array $page, array $block) use ($card): void {
        $rows = [];
        foreach (array_slice($this->years->firstHeard($page['year']), 0, $block['limit'], true) as $key => $plays) {
            $rows[] = [$this->crossArtist($page, $this->years->artist($key)), $plays];
        }
        $card($page, 'first_heard', $rows ? $this->crossForm($page, $this->partial('bars', ['rows' => $rows, 'kind' => 'plays'])) : '');
    },
];
