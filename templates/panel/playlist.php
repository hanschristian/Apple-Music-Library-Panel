<?php
/**
 * @var array<string, mixed> $playlist
 * @var array<string, mixed> $rules
 * @var array<string, list<string>> $terms by kind
 * @var array{songs: int, albums: int}|null $found songs that meet the rules
 * @var list<array<string, mixed>> $folders
 * @var list<string> $decades
 * @var bool $isNew
 * @var bool $isInMusic whether Music has it, and it is changed there too
 */
use MusicLibrary\Panel\Sections\Playlists;

$isWeb = $playlist['kind'] === 'web';
$folderNames = ['' => $this->text->t('panel.playlist.no_folder')] + array_column($folders, 'name', 'uid');
$options = static fn (array $values): array => array_combine($values, $values);
$sorts = [];
foreach (Playlists::SORTS as $sort) {
    $sorts[$sort] = $this->text->t("panel.sorts.$sort");
}
?>
<?php if ($isWeb): ?>
<section class="card" aria-labelledby="rules-h"><?= $form->head('rules', $playlist['path'] === null ? '' : $this->link($playlist['path'], $this->text->t('panel.view'), $this->text->t('panel.view_page'), ' class="pill"')) ?>
<?php if ($found !== null): ?>
<p><strong><?= $form->t('playlist.found', ['songs' => $this->text->n('units.song', $found['songs']), 'albums' => $this->text->n('units.album', $found['albums'])]) ?></strong></p>
<?php endif ?>
<?= $form->open($isNew ? 'create' : 'save', $isNew ? '' : 'data-autosave data-refresh') ?>
<div class="fields">
<?= $form->input('name', 'playlist.name', $playlist['name'], ['required' => true, 'maxlength' => 200]) ?>
<?= $form->select('parent_uid', 'playlist.folder', $folderNames, $playlist['parent_uid'] ?? '') ?>
</div>
<?= $form->area('description', 'playlist.description', $playlist['description'], ['maxlength' => 2000]) ?>
<?= $form->check('in_music', $form->t('playlist.in_music'), (bool) $playlist['in_music'], hint: $form->t($playlist['music_pid'] === null ? 'playlist.in_music_hint' : 'playlist.is_in_music')) ?>
<?php if (isset($rules['songs'])): ?>
<p class="hint"><?= $form->t('votes.playlist_from') ?> <a href="<?= $this->url('admin/votes/') ?>" title="<?= $form->t('nav_titles.votes') ?>"><?= $form->t('nav.votes') ?></a></p>
<?php else: ?>
<div class="fields">
<?php foreach ($terms as $kind => $names): ?>
<div data-group><input type="hidden" name="rules[<?= $kind ?>][]" value=""><?= $form->select("rules[$kind][]", "playlist.$kind", $options($names), $rules[$kind] ?? [], ['multiple' => true, 'size' => 7]) ?></div>
<?php endforeach ?>
</div>
<div class="fields">
<?= $form->select('rules[match]', 'playlist.match', ['any' => $this->text->t('panel.playlist.any'), 'all' => $this->text->t('panel.playlist.all')], $rules['match'] ?? 'any') ?>
<?= $form->input('rules[year_from]', 'playlist.year_from', $rules['year_from'] ?? null, ['type' => 'number', 'min' => 1, 'max' => 2999]) ?>
<?= $form->input('rules[year_to]', 'playlist.year_to', $rules['year_to'] ?? null, ['type' => 'number', 'min' => 1, 'max' => 2999]) ?>
<?= $form->select('rules[decade]', 'playlist.decade', ['' => $this->text->t('panel.playlist.any_decade')] + array_combine($decades, array_map($this->text->decade(...), $decades)), $rules['decade'] ?? '') ?>
<?= $form->input('rules[min_plays]', 'playlist.min_plays', $rules['min_plays'] ?? null, ['type' => 'number', 'min' => 1]) ?>
<?= $form->input('rules[added_after]', 'playlist.added_after', $rules['added_after'] ?? null, ['type' => 'date']) ?>
<?= $form->select('rules[sort]', 'playlist.sort', $sorts, $rules['sort'] ?? 'title') ?>
<?= $form->input('rules[limit]', 'playlist.limit', $rules['limit'] ?? null, ['type' => 'number', 'min' => 1, 'max' => 10000]) ?>
<?= $form->check('rules[loved]', $form->t('playlist.loved'), !empty($rules['loved'])) ?>
<?= $form->check('rules[reverse]', $form->t('playlist.reverse'), !empty($rules['reverse'])) ?>
</div>
<?php endif ?>
<?php if ($isNew): ?>
<p class="actions"><?= $form->button('create', 'primary') ?><?= $form->button('count', '', ' name="action" value="count" formnovalidate') ?></p></form>
<?php else: ?>
<?= $form->save() ?>
<?php endif ?>
</section>
<?php else: ?>
<section class="card" aria-labelledby="playlist-h"><?= $form->head($playlist['kind'] === 'folder' ? 'folder' : 'playlist', $playlist['path'] === null ? '' : $this->link($playlist['path'], $this->text->t('panel.view'), $this->text->t('panel.view_page'), ' class="pill"')) ?>
<?= $form->open('change', 'data-autosave') ?>
<?php if ($isInMusic): ?>
<div class="fields">
<?= $form->input('name', 'playlist.name', $playlist['name'], ['required' => true, 'maxlength' => 200]) ?>
<?= $form->select('parent_uid', $playlist['parent_uid'] === null ? 'playlist.folder' : 'playlist.folder_inside', $folderNames, $playlist['parent_uid'] ?? '') ?>
</div>
<?php endif ?>
<?= $form->area('description', $playlist['kind'] === 'folder' ? 'playlist.folder_description' : 'playlist.description', $playlist['own_description'] ?? $playlist['description'], ['maxlength' => 2000]) ?>
<?= $form->save() ?>
</section>
<?php endif ?>
<?php if (!$isNew): ?>
<section class="card" aria-labelledby="playlist_image-h"><?= $form->head('playlist_image') ?>
<div class="picture">
<?php if ($playlist['path'] !== null && ($image = $this->playlistImage($playlist)) !== null): ?>
<img src="<?= $this->url($image) ?>" alt="<?= $form->t('current_image') ?>" width="150" height="150">
<?php endif ?>
<?php if ($playlist['own_image'] !== null): ?>
<?= $form->open('image-remove', 'data-live') ?><?= $form->button('remove', 'small') ?></form>
<?php endif ?>
<?= $form->open('image', 'data-live') ?><?= $form->input('image', 'image_file', '', ['type' => 'file', 'accept' => 'image/*', 'required' => true]) ?><?= $form->button('upload', 'small') ?></form>
</div>
</section>
<?php if ($isWeb): ?>
<section class="card" aria-labelledby="delete_playlist-h"><?= $form->head('delete_playlist') ?>
<?= $form->open('delete') ?><p><?= $form->button('delete', 'danger') ?></p></form>
</section>
<?php endif ?>
<?php endif ?>
