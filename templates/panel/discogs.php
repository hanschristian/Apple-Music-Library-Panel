<?php
/**
 * @var array<string, int> $counts
 * @var string $list
 * @var list<array<string, mixed>> $albums
 * @var array<string, mixed> $pager
 */
use MusicLibrary\Panel\Sections\Discogs;

$external = fn (string $kind, int $id): string => $this->external("https://www.discogs.com/$kind/$id", "$kind/$id", $this->text->t('panel.discogs.open'));
?>
<nav class="seg wrap" aria-label="<?= $form->t('lists_label') ?>">
<?php foreach (Discogs::LISTS as $name): ?>
<a href="<?= $this->url("admin/discogs/?list=$name") ?>" title="<?= $form->t("discogs.{$name}_title") ?>"<?= $name === $list ? ' aria-current="page"' : '' ?>><?= $form->t("discogs.$name") ?> · <?= $this->number($counts[$name]) ?></a>
<?php endforeach ?>
</nav>
<section class="card" aria-labelledby="discogs-h"><?= $form->head('discogs') ?>
<p><?= $form->t("discogs.{$list}_help") ?></p>
<p class="hint"><?= $this->n('panel.matched_alone', $counts['matched']) ?></p>
<?php if (!$albums): ?>
<p><?= $form->t('nothing') ?></p>
<?php endif ?>
<ul class="albums">
<?php foreach ($albums as $album): ?>
<li class="inner"><?= $this->cover($album['path']) ?>
<div><p class="name"><strong><?= $this->album($album) ?></strong><small><?= $this->facts($this->artist($album), $this->year($album['year']), $this->n('units.track', $album['songs'])) ?></small></p>
<?php if ($list === 'chosen'): ?>
<?= $form->open('undo', 'data-live', 'inline') ?><?= $form->hidden('album', $album['id']) ?>
<span><?= match (true) {
    !empty($album['discogs']['master_id']) => $external('master', $album['discogs']['master_id']),
    !empty($album['discogs']['release_id']) => $external('release', $album['discogs']['release_id']),
    default => $form->t('discogs.no_match'),
} ?></span><?= $form->button('undo', 'small') ?></form>
<?php else: ?>
<?= $form->open('choose', 'data-live') ?><?= $form->hidden('album', $album['id']) ?>
<?php foreach ($album['candidates'] as $i => $master): ?>
<label class="check"><input type="radio" name="master" value="<?= $master['id'] ?>"<?= $i === 0 ? ' checked' : '' ?>><span><?= $master['title'] === null ? '' : self::e("{$master['title']} · {$master['artist']}") . ($master['year'] ? " · {$master['year']}" : '') ?> <small><?= $external('master', $master['id']) ?></small></span></label>
<?php endforeach ?>
<?= $form->input('address', $list === 'none' ? 'discogs.address_none' : 'discogs.address', '', ['placeholder' => 'https://www.discogs.com/master/…']) ?>
<p class="actions"><?= $form->button('choose', 'small primary') ?><?= $list === 'review' ? $form->button('no_match', 'small', ' name="action" value="none"') : '' ?></p></form>
<?php endif ?>
</div></li>
<?php endforeach ?>
</ul>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
</section>
