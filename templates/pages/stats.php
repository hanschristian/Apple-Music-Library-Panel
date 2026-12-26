<?php
$totals = $this->catalog->totals();
$terms = fn (string $kind, int $limit): array => array_map(
    fn (array $t): array => [$this->term($t), $t['songs']],
    array_slice($this->catalog->terms($kind, 'songs DESC'), 0, $limit)
);
$rows = static fn (array $values, callable $name): array => array_map(
    static fn (string|int $key, int $value): array => [$name((string) $key), $value],
    array_keys($values),
    $values
);
$months = array_slice($this->insights->added('%Y-%m'), -($this->settings['stats.months'] ?? 24), null, true);
$charts = [
    'genres' => $terms('genre', $this->settings['stats.genres'] ?? 20),
    'decades' => $rows(array_map(array_sum(...), $this->catalog->decades()), $this->decade(...)),
    'languages' => $terms('language', PHP_INT_MAX),
    'countries' => $terms('country', PHP_INT_MAX),
    'added_year' => $rows($this->insights->added('%Y'), self::e(...)),
    'added_month' => $rows($months, fn (string $month): string => self::e($this->text->month($month))),
    'listen_year' => $rows($this->insights->playsByYear(), self::e(...)),
];
?>
<section class="card highlight head" aria-labelledby="page-h"><div class="htext"><h1 id="page-h"><?= self::e($page['name']) ?></h1>
<p class="m"><?= $this->facts(
    $this->n('units.song', $totals['songs']),
    $this->n('units.album', $totals['albums']),
    $this->n('units.artist', $totals['artists'])
) ?></p></div><?= $this->help('stats') ?></section>
<div class="duo">
<?php foreach (array_filter($charts) as $name => $chart): ?>
<section class="card" aria-labelledby="<?= $name ?>"><h2 id="<?= $name ?>" title="<?= $this->t("modules.stats.charts.$name.help") ?>"><?= $this->t("modules.stats.charts.$name.title") ?></h2>
<?= $this->partial('bars', ['rows' => $chart, 'kind' => 'number']) ?>
</section>
<?php endforeach ?>
</div>
