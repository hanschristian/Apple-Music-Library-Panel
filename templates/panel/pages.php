<?php
/**
 * @var array<int, array<string, mixed>> $pages
 * @var array<int, array<string, mixed>> $deleted
 */
?>
<section class="card" aria-labelledby="own_pages-h"><?= $form->head('own_pages') ?>
<?php if ($pages): ?>
<ul class="lines">
<?php foreach ($pages as $page): ?>
<li><a href="<?= $this->url($page['path']) ?>?edit" title="<?= $form->t('edit_title', ['name' => $page['title']]) ?>"><?= self::e($page['title']) ?></a> <span class="detail">/<?= self::e($page['path']) ?></span> <span class="chip<?= $page['published'] ? ' origin' : '' ?>"><?= $form->t($page['published'] ? 'own_page.is_published' : 'own_page.is_draft') ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?= $form->open('create', '', 'inline') ?><?= $form->input('title', 'own_page.new', '', ['maxlength' => 200, 'required' => true]) ?><?= $form->button('create', 'primary') ?></form>
</section>
<?php if ($deleted): ?>
<section class="card" aria-labelledby="deleted-h"><h2 id="deleted-h"><?= $form->t('own_page.deleted') ?></h2>
<ul class="lines">
<?php foreach ($deleted as $id => $page): ?>
<li><?= self::e($page['title']) ?> <span class="detail">/<?= self::e($page['path']) ?></span><?= $form->open('restore') ?><?= $form->hidden('id', $id) ?><button type="submit" class="btn minor" title="<?= $form->t('own_page.restore_title', ['name' => $page['title']]) ?>"><?= $form->t('own_page.restore') ?></button></form></li>
<?php endforeach ?>
</ul></section>
<?php endif ?>
