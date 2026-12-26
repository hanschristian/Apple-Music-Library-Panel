<?php
/**
 * Most played artists, albums, songs and genres of one period.
 *
 * @var array<string, mixed> $chart
 * @var string $class
 * @var string $names section of the texts with the headings
 * @var list<string> $order of the lists
 */
$lists = [
    'songs' => fn (array $rows): string => $this->partial('songs', ['songs' => $rows, 'kind' => 'plays', 'ranked' => true]),
    'albums' => fn (array $rows): string => $this->partial('albums', ['albums' => $rows, 'kind' => 'plays']),
    'artists' => fn (array $rows): string => $this->partial('bars', [
        'rows' => $this->artistBars($rows), 'kind' => 'plays', 'ranked' => true,
    ]),
    'genres' => fn (array $rows): string => $this->partial('bars', [
        'rows' => $this->termBars($rows), 'kind' => 'plays', 'ranked' => true,
    ]),
];
if (!$chart['songs']) {
    echo '<p class="m">' . $this->t('modules.charts.empty') . '</p>';
    return;
}
?>
<div class="<?= $class ?>">
<?php foreach (array_filter($order, static fn (string $list): bool => (bool) $chart[$list]) as $list): ?>
<section><h3><?= $this->t("$names.$list") ?></h3>
<?= $lists[$list]($chart[$list]) ?>
</section>
<?php endforeach ?>
</div>
