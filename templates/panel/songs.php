<?php
/**
 * @var string $tab songs or changes
 * @var array<string, int> $counts orders that wait and that failed
 * @var bool $isOld the agent cannot take orders
 * @var array{state: string, detail: array<string, mixed>}|null $problem last run of the orders on the Mac
 */
use MusicLibrary\Panel\Sections\Songs;

$label = fn (string $field): string => $this->text->t(match (true) {
    $field === 'folder' => 'panel.playlist.folder',
    $this->text->has("fields.$field.label") => "fields.$field.label",
    default => "panel.songs.$field",
});
?>
<nav aria-label="<?= $form->t('lists_label') ?>"><ul class="seg long">
<li><a href="<?= $this->url('admin/songs/') ?>" title="<?= $form->t('nav_titles.songs') ?>"<?= $tab === 'songs' ? ' aria-current="page"' : '' ?>><?= $form->t('nav.songs') ?></a></li>
<li><a href="<?= $this->url('admin/songs/?tab=changes') ?>" title="<?= $form->t('songs.changes_title') ?>"<?= $tab === 'changes' ? ' aria-current="page"' : '' ?>><?= $form->t('songs.changes') ?><?= array_sum($counts) ? ' · ' . $this->number(array_sum($counts)) : '' ?></a></li>
</ul></nav>
<?php if ($isOld): ?>
<p class="card"><?= $form->t('songs.old_agent') ?> <a href="<?= $this->url('admin/agent/') ?>" title="<?= $form->t('nav_titles.agent') ?>"><?= $form->t('nav.agent') ?></a></p>
<?php elseif ($counts['waiting'] && ($problem['state'] ?? '') === 'failed'): ?>
<p class="card error"><?= $form->t($this->text->has("panel.songs.problems.{$problem['detail']['code']}") ? "songs.problems.{$problem['detail']['code']}" : 'songs.problems.unexpected', ['message' => (string) ($problem['detail']['message'] ?? $problem['detail']['code'])]) ?></p>
<?php endif ?>
<?php if ($tab === 'changes'): ?>
<?= $this->render('panel/song-changes', ['form' => $form, 'batches' => $batches, 'pager' => $pager, 'label' => $label, 'folders' => $folders]) ?>
<?php return; endif ?>
<section class="card" aria-labelledby="song_filter-h"><?= $form->head('song_filter') ?>
<p><?= $form->t('songs.about') ?></p>
<form method="get" class="inline">
<?php if (isset($filter['of'])): ?>
<input type="hidden" name="of" value="<?= self::e($filter['of']) ?>">
<?php endif ?>
<div class="field"><label for="song-q"><?= $form->t('songs.words') ?></label><input id="song-q" type="search" name="q" value="<?= self::e($filter['q'] ?? '') ?>" maxlength="100" aria-describedby="song-q-hint"><p class="hint" id="song-q-hint"><?= $form->t('songs.words_hint') ?></p></div>
<div class="field"><label for="song-missing"><?= $form->t('songs.missing') ?></label><select id="song-missing" name="missing" aria-describedby="song-missing-hint"><option value=""><?= $form->t('songs.any') ?></option>
<?php foreach (Songs::MISSING as $field): ?>
<option value="<?= $field ?>"<?= $field === ($filter['missing'] ?? '') ? ' selected' : '' ?>><?= self::e($label($field)) ?></option>
<?php endforeach ?>
</select><p class="hint" id="song-missing-hint"><?= $form->t('songs.missing_hint') ?></p></div>
<?= $form->button('filter') ?>

</form>
</section>
<section class="card" aria-labelledby="songs-h"><h2 id="songs-h"><?= $name === '' ? '' : self::e($name) . ' · ' ?><?= $this->n('units.song', $total) ?></h2>
<?php if ($name !== ''): ?>
<p><a class="pill" href="<?= $this->url('admin/songs/') ?>" title="<?= $form->t('songs.all_title') ?>"><?= $form->t('songs.all') ?></a></p>
<?php endif ?>
<?php if ($songs): ?>
<?php if ($canEditAll): ?>
<p><a class="btn" href="<?= $this->url('admin/songs/?' . http_build_query($filter + ['edit' => 'all'])) ?>" title="<?= $form->t('songs.edit_all_title') ?>"><?= $form->t('songs.edit_all', ['songs' => $this->text->n('units.song', $total)]) ?></a></p>
<?php endif ?>
<form method="get"><input type="hidden" name="edit" value="chosen">
<?php foreach ($filter as $key => $value): ?>
<input type="hidden" name="<?= $key ?>" value="<?= self::e($value) ?>">
<?php endforeach ?>
<div class="scroll"><table><caption class="spoken"><?= $form->t('nav.songs') ?></caption>
<thead><tr><th scope="col"><span class="spoken"><?= $form->t('songs.choose') ?></span></th><th scope="col"><?= $this->t('table.title') ?></th><th scope="col"><?= $this->t('table.artist') ?></th><th scope="col"><?= $this->t('table.album') ?></th><th scope="col"><?= $this->t('fields.genre.label') ?></th><th scope="col"><?= $this->t('fields.language.label') ?></th><th scope="col" class="number"><?= $this->t('table.year') ?></th></tr></thead>
<tbody>
<?php foreach ($songs as $song): ?>
<tr><td><input type="checkbox" name="songs[]" value="<?= $song['id'] ?>" aria-label="<?= $form->t('songs.choose_song', ['title' => $song['title']]) ?>"></td><th scope="row"><a href="<?= $this->url('admin/songs/?' . http_build_query($filter + ['edit' => 'chosen', 'songs' => [$song['id']]])) ?>" title="<?= $form->t('edit_title', ['name' => $song['title']]) ?>"><?= self::e($song['title']) ?></a><?= $song['state'] === null ? '' : ' <span class="detail">' . $form->t("songs.states.{$song['state']}") . '</span>' ?></th><td><?= self::e($song['artist']) ?></td><td><?= self::e($song['album']) ?></td><td><?= self::e($song['genre']) ?></td><td><?= self::e($song['language']) ?></td><td class="number"><?= $song['year'] ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<p><?= $form->button('edit_chosen', 'primary') ?></p>
</form>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
<?php else: ?>
<p><?= $form->t('nothing') ?></p>
<?php endif ?>
</section>
