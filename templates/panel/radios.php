<?php
/** @var list<array<string, mixed>> $stations with their place on the map */
use MusicLibrary\Sync\Terms;

?>
<section class="card" aria-labelledby="radios-h"><?= $form->head('radios') ?>
<p><a class="btn primary" href="<?= $this->url('admin/radios/?id=new') ?>" title="<?= $form->t('radio.new_title') ?>"><?= $form->t('radio.new') ?></a></p>
<?= $form->open('copy', 'data-live') ?><p><?= $form->button('stations_copy', 'minor') ?></p><p class="hint"><?= $form->t('radio.copy_hint') ?></p></form>
<ul class="blocks">
<?php foreach ($stations as $station): ?>
<li class="inner block<?= $station['enabled'] ? '' : ' off' ?>">
<?= $this->thumbnail($this->stationLogo($station)) ?>
<span class="name"><a href="<?= $this->url('admin/radios/?id=' . rawurlencode($station['uid'])) ?>" title="<?= $form->t('edit_title', ['name' => $station['name']]) ?>"><?= self::e($station['name']) ?></a> <span class="detail"><?= $this->facts($form->t($station['imported'] === null || str_starts_with($station['uid'], 'web-') ? 'from_panel' : 'from_music'), self::e(implode(', ', Terms::values($station['genre']))), $station['place']['state'] === 'found' ? self::e($station['place']['names'][0]) : $form->t("radio.off_map.{$station['place']['state']}"), str_starts_with($station['stream'], 'https://') ? '' : $form->t('radio.http')) ?></span></span>
<?= $form->open('save', 'data-autosave') ?><?= $form->hidden('id', $station['uid']) ?><?= $form->check('enabled', $form->t('radio.shown'), (bool) $station['enabled']) ?><button type="submit" class="mini wide save" title="<?= $form->t('buttons.save_title') ?>"><?= $form->t('buttons.save') ?></button></form>
</li>
<?php endforeach ?>
</ul>
</section>
