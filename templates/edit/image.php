<?php
/**
 * An image that the owner can replace. The field of the file covers the image, so pressing it chooses
 * another one, and a file can be dropped on it.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var string $html
 * @var bool $isChosen it is already one of the owner
 */
?>
<div class="own"><?= $editor->open('image', '', 'edit-image') ?><label><?= $html ?><span><?= $form->t('edit.replace') ?></span><input type="file" name="image" accept="image/*" required title="<?= $form->t('edit.replace_title') ?>"></label><p class="save"><?= $form->button('upload', 'minor') ?></p></form>
<?php if ($isChosen): ?>
<?= $editor->open('image-remove', 'data-live') ?><p class="hint"><button type="submit" class="linkbtn" title="<?= $form->t('edit.original_title') ?>"><?= $form->t('edit.original') ?></button></p></form>
<?php endif ?>
</div>
