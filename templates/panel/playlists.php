<?php
/**
 * @var list<array<string, mixed>> $playlists with depth
 * @var array<array<string, mixed>> $folders
 * @var array<string, int> $counts orders for the Mac that wait or have failed
 */
?>
<section class="card" aria-labelledby="playlists-h"><?= $form->head('playlists') ?>
<p><a class="btn primary" href="<?= $this->url('admin/playlists/?id=new') ?>" title="<?= $form->t('playlist.new_title') ?>"><?= $form->t('playlist.new') ?></a></p>
<?php if ($counts['waiting'] || $counts['failed']): ?>
<p class="hint"><a href="<?= $this->url('admin/songs/?tab=changes') ?>" title="<?= $form->t('nav_titles.songs') ?>"><?= $form->t('playlist.changes') ?></a></p>
<?php endif ?>
<div class="scroll"><table><caption class="spoken"><?= $form->t('cards.playlists.title') ?></caption>
<thead><tr><th scope="col"><?= $form->t('image') ?></th><th scope="col"><?= $form->t('name_column') ?></th><th scope="col"><?= $form->t('kind_column') ?></th><th scope="col" class="number"><?= $this->t('table.songs') ?></th></tr></thead>
<tbody>
<?php foreach ($playlists as $playlist): ?>
<?php $isFolder = $playlist['kind'] === 'folder' ?>
<tr><td><?= $this->thumbnail($this->playlistImage($playlist)) ?></td>
<th scope="row" class="depth-<?= min(4, $playlist['depth']) ?>"><?= $isFolder ? '<strong>' : '' ?><a href="<?= $this->url('admin/playlists/?id=' . rawurlencode($playlist['uid'])) ?>" title="<?= $form->t('edit_title', ['name' => $playlist['name']]) ?>"><?= self::e($playlist['name']) ?></a><?= $isFolder ? '</strong>' : '' ?></th>
<td><?= $this->t(['folder' => 'kind.folder', 'smart' => 'kind.smart_playlist', 'web' => 'kind.web_playlist', 'manual' => 'kind.playlist'][$playlist['kind']]) ?></td>
<td class="number"><?= $isFolder ? '' : $this->number($playlist['items']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
</section>
<section class="card" aria-labelledby="new_folder-h"><?= $form->head('new_folder') ?>
<?= $form->open('folder', class: 'inline') ?><?= $form->input('name', 'playlist.name', '', ['required' => true, 'maxlength' => 200]) ?><?= $form->select('parent_uid', 'playlist.folder', ['' => $this->text->t('panel.playlist.no_folder')] + array_column($folders, 'name', 'uid'), '') ?><?= $form->button('create', 'minor') ?></form>
</section>
