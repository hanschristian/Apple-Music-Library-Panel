<?php /** @var list<array<string, mixed>> $playlists with depth */ ?>
<section class="card" aria-labelledby="playlists-h"><?= $form->head('playlists') ?>
<p><a class="btn primary" href="<?= $this->url('admin/playlists/?id=new') ?>" title="<?= $form->t('playlist.new_title') ?>"><?= $form->t('playlist.new') ?></a></p>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $form->t('image') ?></th><th scope="col"><?= $form->t('name_column') ?></th><th scope="col"><?= $form->t('kind_column') ?></th><th scope="col" class="n"><?= $this->t('table.songs') ?></th></tr></thead>
<tbody>
<?php foreach ($playlists as $playlist): ?>
<?php $isFolder = $playlist['kind'] === 'folder' ?>
<tr><td><?= $isFolder ? '' : $this->thumbnail($this->playlistImage($playlist)) ?></td>
<td class="depth-<?= min(4, $playlist['depth']) ?>"><?php if ($isFolder): ?><strong><?= self::e($playlist['name']) ?></strong><?php else: ?><a href="<?= $this->url('admin/playlists/?id=' . rawurlencode($playlist['uid'])) ?>" title="<?= $form->t('edit_title', ['name' => $playlist['name']]) ?>"><?= self::e($playlist['name']) ?></a><?php endif ?></td>
<td><?= $this->t(['folder' => 'kind.folder', 'smart' => 'kind.smart_playlist', 'web' => 'kind.web_playlist', 'manual' => 'kind.playlist'][$playlist['kind']]) ?></td>
<td class="n"><?= $isFolder ? '' : $this->number($playlist['items']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
</section>
