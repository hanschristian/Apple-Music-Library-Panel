<?php
/**
 * The bar of the owner, on every page of the website.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var string $path
 * @var array{text: string, error: bool}|null $message
 * @var bool $canEdit the page is made of blocks
 * @var bool $isEditing
 * @var string|null $songs address where the songs of the page are corrected
 * @var string $background HTML of templates/edit/background.php
 */
use MusicLibrary\Panel\PageEditor;
?>
<aside class="own" aria-label="<?= $form->t('edit.bar') ?>">
<p id="message" class="message<?= $message === null ? '' : ($message['error'] ? ' bad' : ' good') ?>" role="status"><?= self::e($message['text'] ?? '') ?></p>
<div class="own-bar">
<?php if ($isEditing): ?>
<?= $editor->open('blocks', 'id="' . PageEditor::FORM . '" data-live') ?><button type="submit" name="do" value="save" title="<?= $form->t('buttons.save_title') ?>" hidden><?= $form->t('buttons.save') ?></button></form>
<?= $background ?>
<a class="btn minor primary" href="<?= $this->url($path) ?>" title="<?= $form->t('edit.done_title') ?>"><?= $form->t('edit.done') ?></a>
<?php else: ?>
<?php if ($canEdit): ?>
<a class="btn minor primary" href="<?= $this->url($path) ?>?edit" title="<?= $form->t('edit.edit_title') ?>"><?= $form->t('edit.edit') ?></a>
<?php endif ?>
<?php if ($songs !== null): ?>
<a class="btn minor" href="<?= $this->url($songs) ?>" title="<?= $form->t('nav_titles.songs') ?>"><?= $form->t('nav.songs') ?></a>
<?php endif ?>
<?= $background ?>
<a class="btn minor" href="<?= $this->url('admin/') ?>" title="<?= $form->t('edit.panel_title') ?>"><?= $form->t('edit.panel') ?></a>
<?php endif ?>
</div>
</aside>
