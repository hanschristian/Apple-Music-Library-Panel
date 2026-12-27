<?php
/**
 * @var list<array<string, mixed>> $songs that wait, with their votes in value
 * @var list<array<string, mixed>> $played after their votes, with the time in value
 * @var array{name: string, path: ?string}|null $playlist
 * @var int $most songs of the playlist
 */
?>
<section class="card" aria-labelledby="votes-h"><?= $form->head('votes') ?>
<?php if ($songs): ?>
<ul class="lines">
<?php foreach ($songs as $song): ?>
<li><strong><?= $this->n('units.vote', $song['value']) ?></strong> <span><?= $this->song($song) ?> · <?= $this->artist($song) ?></span><?= $form->open('forget', 'data-live') ?><?= $form->hidden('id', $song['uid']) ?><button class="btn small" title="<?= $form->t('votes.forget_title', ['title' => $song['title']]) ?>"><?= $form->t('buttons.remove') ?></button></form></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p><?= $form->t('votes.nothing') ?></p>
<?php endif ?>
</section>
<?php if ($songs || $playlist): ?>
<section class="card" aria-labelledby="voted_playlist-h"><?= $form->head('voted_playlist') ?>
<?php if ($playlist): ?>
<p><?= $form->t('votes.playlist_is') ?> <?= $this->link($playlist['path'], $playlist['name']) ?></p>
<?php endif ?>
<?= $form->open('voted_playlist', 'data-live', 'inline') ?><?= $form->input('name', 'votes.playlist_name', $playlist['name'] ?? $this->text->t('modules.votes.title'), ['maxlength' => 200, 'required' => true]) ?><?= $form->input('most', 'votes.playlist_most', 25, ['type' => 'number', 'min' => 1, 'max' => $most, 'required' => true]) ?><?= $form->button($playlist ? 'voted_update' : 'voted_create', 'primary') ?></form>
</section>
<?php endif ?>
<?php if ($played): ?>
<section class="card" aria-labelledby="voted_played-h"><?= $form->head('voted_played') ?>
<ul class="lines">
<?php foreach ($played as $song): ?>
<li><span><?= $this->song($song) ?> · <?= $this->artist($song) ?></span><small><?= $this->time($song['value']) ?></small></li>
<?php endforeach ?>
</ul></section>
<?php endif ?>
<section class="card" aria-labelledby="vote_settings-h"><?= $form->head('vote_settings') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?= $form->setting('votes.on') ?><?= $form->setting('reactions.on') ?>
<?= $form->save() ?>
</section>
