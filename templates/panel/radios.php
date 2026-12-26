<?php
/** @var list<array<string, mixed>> $stations */
$last = count($stations) - 1;
?>
<section class="card" aria-labelledby="radios-h"><?= $form->head('radios') ?>
<p><a class="btn primary" href="<?= $this->url('admin/radios/?id=new') ?>" title="<?= $form->t('radio.new_title') ?>"><?= $form->t('radio.new') ?></a></p>
<?= $form->open('order', 'data-live data-order id="order"') ?></form>
<ol class="blocks" data-column="" data-form="order">
<?php foreach ($stations as $i => $station): ?>
<li class="inner block<?= $station['enabled'] ? '' : ' off' ?>" data-id="<?= self::e($station['uid']) ?>">
<?= $this->thumbnail($this->stationLogo($station)) ?>
<span class="name"><a href="<?= $this->url('admin/radios/?id=' . rawurlencode($station['uid'])) ?>" title="<?= $form->t('edit_title', ['name' => $station['name']]) ?>"><?= self::e($station['name']) ?></a><small><?= $this->facts($form->t($station['imported'] === null || str_starts_with($station['uid'], 'web-') ? 'from_panel' : 'from_music'), self::e($station['genre']), str_starts_with($station['stream'], 'https://') ? '' : $form->t('radio.http')) ?></small></span>
<?= $form->open('save', 'data-autosave') ?><?= $form->hidden('id', $station['uid']) ?><?= $form->check('enabled', $form->t('radio.shown'), (bool) $station['enabled']) ?><button class="mini wide save" title="<?= $form->t('buttons.save_title') ?>"><?= $form->t('buttons.save') ?></button></form>
<span class="moves">
<?php foreach (['up' => ['↑', $i > 0], 'down' => ['↓', $i < $last]] as $do => [$sign, $isShown]): ?>
<?php if ($isShown): ?>
<button class="mini" form="order" name="do" value="<?= $do ?>:<?= self::e($station['uid']) ?>" title="<?= $form->t("block_buttons.$do", ['name' => $station['name']]) ?>" aria-label="<?= $form->t("block_buttons.$do", ['name' => $station['name']]) ?>"><?= $sign ?></button>
<?php endif ?>
<?php endforeach ?>
</span>
</li>
<?php endforeach ?>
</ol>
</section>
