<?php /** @var list<array<string, mixed>> $listeners */ ?>
<section class="card" aria-labelledby="listen-h"><?= $form->head('listen') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?= $form->setting('listen.on') ?><?= $form->setting('listen.limit') ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="listeners-h"><?= $form->head('listeners') ?>
<?php foreach ($listeners as $listener): ?>
<div class="inline"><p><strong><?= self::e($listener['name']) ?></strong> <span class="detail"><?= $listener['seen_at'] ? $form->t('listeners.seen', ['date' => $this->text->date($listener['seen_at'])]) : $form->t('listeners.never') ?></span></p>
<?= $form->input("link-{$listener['id']}", 'listeners.link', $listener['link'], ['readonly' => true, 'title' => $this->text->t('panel.listeners.link_of', ['name' => $listener['name']])]) ?>
<?php foreach (['renew' => '', 'delete' => ' danger'] as $action => $class): ?>
<?= $form->open($action, 'data-live') ?><?= $form->hidden('id', $listener['id']) ?><?= $form->button($action, "minor$class") ?></form>
<?php endforeach ?>
</div>
<?php endforeach ?>
<?= $form->open('create', '', 'inline') ?><?= $form->input('name', 'listeners.new', '', ['maxlength' => 100, 'required' => true]) ?><?= $form->button('create', 'primary') ?></form>
</section>
