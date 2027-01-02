<?php
/**
 * @var string $period
 * @var array<string, int>|null $totals null when there is no database of visits
 * @var array<string, array<string, int>> $series by day or month
 * @var bool $byMonth
 * @var array<string, array{rows: list<array{name: string, total: int}>, total: int}> $lists
 * @var int|null $lastDay
 * @var int|null $lastReading
 * @var list<array{page: string, source: ?string, country: ?string}>|null $now visitors, or null when the access log cannot be read
 * @var list<string> $bots that can be blocked
 */
use MusicLibrary\Analytics\Now;
use MusicLibrary\Analytics\Reports;
use MusicLibrary\I18n\Languages;

$label = function (string $name) use ($byMonth): string {
    return $byMonth ? $this->text->month($name) : $this->text->date((int) strtotime("$name 12:00"));
};
$text = function (string $list, string $name) use ($form): string {
    $plain = match (true) {
        $list === 'countries' => $name === '' ? $this->text->t('panel.unknown')
            : (Locale::getDisplayRegion("und-$name", $this->text->locale) ?: $name),
        $list === 'languages' => Languages::ALL[$name] ?? $name,
        $list === 'devices' && $this->text->has("panel.devices.$name") => $this->text->t("panel.devices.$name"),
        $list === 'channels' => $this->text->t("panel.channels.$name"),
        default => $name,
    };
    // The address of the panel is not sent to the other website.
    if ($list === 'referrers' && preg_match('~^[\w-]+(\.[\w-]+)*\.[a-z]{2,}(/|$)~u', $name)) {
        return '<a href="https://' . self::e($name) . '" rel="noopener noreferrer" title="' . $form->t('view_source') . '">'
            . self::e(rawurldecode($name)) . '</a>';
    }
    return in_array($list, ['pages', 'entry', 'exit'], true) && str_starts_with($name, '/')
        ? '<a href="' . self::e($name) . '" title="' . $form->t('view_page') . '">' . self::e(rawurldecode($name)) . '</a>'
        : self::e($plain);
};
?>
<section class="card" id="now" aria-labelledby="now-h"><?= $form->head('now', $now === null ? '' : '<a class="pill" href="' . $this->url("admin/analytics/?period=$period#now") . '" title="' . $form->t('update_now_title') . '">' . $form->t('update_now') . '</a>') ?>
<?php if ($now === null): ?>
<p><?= $form->t('now_no_log') ?></p>
<?php else: ?>
<ul class="tiles"><li class="inner"><span><?= $form->t('now_visitors', ['minutes' => Now::MINUTES]) ?></span> <strong><?= $this->number(count($now)) ?></strong></li></ul>
<?php if ($now): ?>
<div class="scroll"><table><caption class="spoken"><?= $form->t('cards.now.title') ?></caption><thead><tr><th scope="col"><?= $form->t('now_page') ?></th><th scope="col"><?= $form->t('now_source') ?></th><th scope="col"><?= $form->t('now_country') ?></th></tr></thead><tbody>
<?php foreach ($now as $visitor): ?>
<tr><th scope="row"><?= $text('pages', $visitor['page']) ?></th><td><?= $visitor['source'] === null ? $text('channels', 'direct') : $text('referrers', $visitor['source']) ?></td><td><?= $text('countries', (string) $visitor['country']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<?php endif ?>
</section>
<nav aria-label="<?= $form->t('period') ?>"><ul class="seg long">
<?php foreach (array_keys(Reports::PERIODS) as $name): ?>
<li><a href="<?= $this->url("admin/analytics/?period=$name") ?>" title="<?= $form->t('period_title', ['name' => $this->text->t("panel.periods.$name")]) ?>"<?= $name === $period ? ' aria-current="page"' : '' ?>><?= $form->t("periods.$name") ?></a></li>
<?php endforeach ?>
</ul></nav>
<section class="card" aria-labelledby="visits-h"><?= $form->head('visits', $totals === null ? '' : '<a class="pill" href="' . $this->url("admin/analytics/?period=$period&file=csv") . '" title="' . $form->t('csv_title') . '" download>' . $this->abbr($this->text->t('panel.csv')) . '</a>') ?>
<?php if ($totals === null || $lastDay === null): ?>
<p><?= $form->t('no_visits') ?></p>
<?php else: ?>
<ul class="tiles">
<?php foreach ($totals as $name => $total): ?>
<li class="inner"><span title="<?= $form->t("visits.{$name}_help") ?>"><?= $form->t("visits.$name") ?></span> <strong><?= $this->number($total) ?></strong></li>
<?php endforeach ?>
<li class="inner"><span title="<?= $form->t('visits.per_session_help') ?>"><?= $form->t('visits.per_session') ?></span> <strong><?= self::e($this->text->number($totals['sessions'] ? $totals['pageviews'] / $totals['sessions'] : 0, 1)) ?></strong></li>
</ul>
<?php if (count($series) > 1): ?>
<?= $this->render('panel/chart', ['series' => $series, 'label' => $label]) ?>
<?php endif ?>
<details><summary title="<?= $form->t('as_table_title') ?>"><?= $form->t('as_table') ?></summary>
<div class="scroll"><table><caption class="spoken"><?= $form->t('cards.visits.title') ?></caption><thead><tr><th scope="col"><?= $form->t('date') ?></th><?php foreach (['pageviews', 'visitors', 'sessions'] as $name): ?><th scope="col" class="number"><?= $form->t("visits.$name") ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach (array_reverse($series) as $name => $values): ?>
<tr><th scope="row"><?= self::e($label($name)) ?></th><?php foreach ($values as $value): ?><td class="number"><?= $this->number($value) ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div></details>
<p class="hint"><?= $form->t('visits_until', ['date' => $this->text->date((int) strtotime("$lastDay 12:00"))]) ?></p>
<?php endif ?>
</section>
<?php if ($lists): ?>
<div class="lists">
<?php foreach ($lists as $list => $top): ?>
<section class="card" aria-labelledby="list-<?= $list ?>"><h2 id="list-<?= $list ?>"><?= $form->t("visit_lists.$list") ?></h2>
<?php if ($top['rows']): ?>
<?= $this->partial('bars', ['rows' => array_map(static fn (array $row): array => [$text($list, (string) $row['name']), (int) $row['total']], $top['rows']), 'kind' => 'number']) ?>
<?php else: ?>
<p class="hint"><?= $form->t('nothing_in_period') ?></p>
<?php endif ?>
</section>
<?php endforeach ?>
</div>
<?php endif ?>
<section class="card" aria-labelledby="blocked_bots-h"><?= $form->head('blocked_bots') ?>
<?= $form->open('settings', 'data-autosave data-refresh') ?><?= $form->checks(
    's[site.blocked_bots]',
    'settings.site.blocked_bots',
    array_combine($bots, $bots),
    $this->settings['site.blocked_bots'] ?? [],
    $form->input('s[site.blocked_bots][]', 'settings.site.other_bots', '', ['maxlength' => 200])
) ?><?= $form->save() ?>

</section>
<section class="card" aria-labelledby="visit_settings-h"><?= $form->head('visit_settings') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?><?= $form->setting('analytics.retention_months') ?><?= $form->save() ?>

<p class="hint"><?= $lastReading === null ? $form->t('visits_never_read') : $form->t('visits_read', ['date' => $this->text->dateTime($lastReading)]) ?></p>
<p class="hint"><?= $this->external('https://db-ip.com', $this->text->t('panel.visits_countries'), $this->text->t('panel.visits_countries_title')) ?></p>
</section>
