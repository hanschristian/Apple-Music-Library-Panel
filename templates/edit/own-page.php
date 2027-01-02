<?php
/**
 * Address of a page of the owner, whether visitors see it, and the button to delete it.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var array<string, mixed> $own
 */
?>
<section class="card own" aria-labelledby="own-page-h"><h2 id="own-page-h"><?= $form->t('own_page.title') ?></h2>
<?= $editor->open('page-options') ?>
<div class="fields"><?= $form->input('path', 'own_page.path', rtrim($own['path'], '/'), ['maxlength' => 100, 'required' => true]) ?><?= $form->check('published', $form->t('own_page.published'), $own['published'], hint: $form->t('own_page.published_hint')) ?></div>
<p><?= $form->button('save', 'minor primary') ?></p></form>
<?= $editor->open('page-delete') ?><p class="hint"><?= $form->t('own_page.delete_hint') ?></p><p><?= $form->button('delete', 'minor') ?></p></form>
</section>
