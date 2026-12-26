<?php /** @var array{right: list<array<string, mixed>>} $columns */ ?>
<section class="card" aria-labelledby="home-h"><?= $form->head('home') ?>
<?= $form->open('blocks', 'data-autosave data-live data-order') ?><button name="do" value="save" hidden><?= $form->t('buttons.save') ?></button>
<?= $this->render('panel/blocks', ['blocks' => $columns['right'], 'page' => 'home', 'column' => null, 'form' => $form]) ?>
<?= $form->save() ?>
<?= $form->open('reset', 'data-live') ?><p><?= $form->button('reset', 'small') ?></p></form>
</section>
