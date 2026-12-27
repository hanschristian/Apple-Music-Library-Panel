<?php
/** Blocks of the musical history. Its tables by year are blocks of any page: see home.php. */
return [
    'header' => function (array $page): void {
        $totals = $this->years->totals();
        echo $this->partial('header', [
            'title' => $page['name'],
            'facts' => $totals ? $this->facts($this->n('units.play', array_sum($totals)), $this->n('units.year', count($totals))) : '',
            'text' => '<p class="lead">' . $this->t($totals ? 'history.intro' : 'recent.empty') . '</p>',
        ]);
    },

    'year_list' => function (): void {
        $totals = $this->years->totals();
        if (!$totals) {
            return;
        }
        $artists = $this->years->artists();
        $genres = $this->years->genres();
        $terms = array_column($this->catalog->terms('genre'), null, 'id');
        $names = fn (array $keys): string => $this->artists(array_map($this->years->artist(...), array_slice($keys, 0, 3))); ?>
<section class="card" aria-labelledby="year-list"><?= $this->head('year-list', $this->text->t('modules.year_list.title')) ?>
<ol class="yearly">
<?php foreach (array_reverse($totals, true) as $year => $plays): ?>
<li class="inner"><h3><?= $this->history($year) ?> <span class="m"><?= $this->n('units.play', $plays) ?></span></h3>
<dl class="meta">
<?= $this->fact('year_artists', $names(array_keys($artists[$year] ?? []))) ?>

<?= $this->fact('year_genres', $this->terms(array_map(static fn (int $id): array => $terms[$id], array_slice(array_keys($genres[$year] ?? []), 0, 3)), ', ')) ?>

<?= $this->fact('year_new', $names(array_keys($this->years->firstHeard($year)))) ?>

</dl>
<?php endforeach ?>
</ol></section>
<?php },
];
