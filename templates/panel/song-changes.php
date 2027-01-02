<?php
/**
 * @var list<array<string, mixed>> $batches
 * @var array<string, mixed> $pager
 * @var callable(string): string $label name of a field
 * @var array<string, string> $folders names by ID
 */
$value = function (string $field, mixed $value) use ($form, $folders): string {
    return match (true) {
        $field === 'folder' => $value === null ? $form->t('playlist.no_folder') : self::e($folders[$value] ?? $value),
        $value === null || $value === '' => '<em>' . $form->t('songs.nothing') . '</em>',
        $value === true => $this->t('affirmative'),
        $value === false => $form->t('songs.no'),
        $field === 'rating' => $this->t('rating_of', ['n' => intdiv((int) $value, 20)]),
        default => self::e(mb_strimwidth((string) $value, 0, 120, '…')),
    };
};
?>
<?php if (!$batches): ?>
<p class="card"><?= $form->t('songs.no_changes') ?></p>
<?php endif ?>
<?php foreach ($batches as $batch): ?>
<?php $first = $batch['orders'][0] ?>
<section class="card" aria-labelledby="batch-<?= $batch['id'] ?>"><h2 id="batch-<?= $batch['id'] ?>"><?= match ($batch['kind']) {
    'song' => $form->t('songs.corrected', ['songs' => $this->text->n('units.song', $batch['total'])]),
    'station' => $batch['total'] > 1
        ? $form->t('songs.stations', ['stations' => $this->text->n('units.radio_station', $batch['total'])])
        : $form->t('songs.station', ['name' => (string) $first['title']]),
    'list' => $form->t("songs.$batch[kind]", ['name' => (string) $first['title']]),
    'station-new' => $form->t('songs.station_new', ['name' => (string) ($first['title'] ?? $first['new']['name'])]),
    'playlist-removal' => $form->t('songs.playlist_removal', ['name' => $first['new']['name']]),
    default => $form->t("songs.$batch[kind]", ['name' => $first['new']['name']]),
} ?></h2>
<p><?php foreach (['waiting', 'failed', 'done', 'cancelled'] as $state): ?><?php if ($batch[$state]): ?><strong><?= $form->t("songs.states.$state") ?><?= $batch['total'] > 1 ? ': ' . $this->number($batch[$state]) : '' ?></strong> <?php endif ?><?php endforeach ?><?= $batch['undone'] ? $form->t('songs.undone') . ' ' : '' ?><span class="detail"><?= $this->time($batch['at']) ?></span></p>
<?php if ($isCorrection = in_array($batch['kind'], ['song', 'list', 'station'], true)): ?>
<details<?= $batch['failed'] ? ' open' : '' ?>><summary title="<?= $form->t('songs.see_title') ?>"><?= $form->t('songs.see') ?></summary>
<div class="scroll"><table><caption class="spoken"><?= $form->t('songs.see') ?></caption>
<thead><tr><th scope="col"><?= $this->t('table.title') ?></th><th scope="col"><?= $form->t('songs.field') ?></th><th scope="col"><?= $form->t('songs.before') ?></th><th scope="col"><?= $form->t('songs.after') ?></th></tr></thead>
<tbody>
<?php foreach ($batch['orders'] as $order): ?>
<?php foreach (array_keys($order['new']) as $i => $field): ?>
<tr><?php if ($i === 0): ?><th scope="row" rowspan="<?= count($order['new']) ?>"><?= $this->link($order['path'], (string) $order['title'], $this->text->t('panel.view_page')) ?><?php if ($order['problem']): ?><p class="error"><?= $form->t($this->text->has("panel.songs.problems.{$order['problem']['code']}") ? "songs.problems.{$order['problem']['code']}" : 'songs.problems.unexpected', ['message' => $order['problem']['message']]) ?></p><?php endif ?></th><?php endif ?><td><?= self::e($label($field)) ?></td><td><?= $batch['kind'] === 'station' && !array_key_exists($field, $order['old']) ? $form->t('songs.same') : $value($field, $order['old'][$field] ?? null) ?></td><td><?= $value($field, $order['new'][$field]) ?></td></tr>
<?php endforeach ?>
<?php endforeach ?>
</tbody></table></div>
<?php if ($batch['total'] > count($batch['orders'])): ?>
<p class="hint"><?= $form->t('songs.first_ones', ['n' => $this->text->number(count($batch['orders'])), 'total' => $this->text->number($batch['total'])]) ?></p>
<?php endif ?>
</details>
<?php elseif ($batch['kind'] === 'playlist'): ?>
<p><?= $this->n('units.song', count($first['new']['songs'])) ?></p>
<?php endif ?>
<?php if (!$isCorrection && $first['problem']): ?>
<p class="error"><?= $form->t($this->text->has("panel.songs.problems.{$first['problem']['code']}") ? "songs.problems.{$first['problem']['code']}" : 'songs.problems.unexpected', ['message' => $first['problem']['message']]) ?></p>
<?php endif ?>
<div class="inline">
<?php if ($batch['failed']): ?>
<?= $form->open('retry', 'data-live') ?><?= $form->hidden('batch', $batch['id']) ?><?= $form->button('retry', 'minor') ?></form>
<?php endif ?>
<?php if ($batch['canUndo']): ?>
<?= $form->open('undo', 'data-live') ?><?= $form->hidden('batch', $batch['id']) ?><?= $form->button('undo_order', 'minor') ?></form>
<?php endif ?>
</div>
</section>
<?php endforeach ?>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
