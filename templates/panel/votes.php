<?php
/**
 * @var list<array<string, mixed>> $songs that wait, with their votes in value
 * @var list<array<string, mixed>> $played after their votes, with the time in value
 */
?>
<section class="card" aria-labelledby="votes-h"><?= $form->head('votes') ?>
<?php if ($songs): ?>
<ul class="lines">
<?php foreach ($songs as $song): ?>
<li><strong><?= $this->n('units.vote', $song['value']) ?></strong> <span><?= $this->song($song) ?> · <?= $this->artist($song) ?></span><?= $form->open('forget', 'data-live') ?><?= $form->hidden('id', $song['uid']) ?><button type="submit" class="btn minor" title="<?= $form->t('votes.forget_title', ['title' => $song['title']]) ?>"><?= $form->t('buttons.remove') ?></button></form></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p><?= $form->t('votes.nothing') ?></p>
<?php endif ?>
</section>
<?php if ($played): ?>
<section class="card" aria-labelledby="voted_played-h"><?= $form->head('voted_played') ?>
<ul class="lines">
<?php foreach ($played as $song): ?>
<li><span><?= $this->song($song) ?> · <?= $this->artist($song) ?></span> <span class="detail"><?= $this->time($song['value']) ?></span></li>
<?php endforeach ?>
</ul></section>
<?php endif ?>
<section class="card" aria-labelledby="vote_settings-h"><?= $form->head('vote_settings') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?= $form->setting('votes.on') ?>
<?= $form->save() ?>
</section>
