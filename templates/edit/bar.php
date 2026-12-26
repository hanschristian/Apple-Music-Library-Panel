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
 * @var array<string, string> $available names of the blocks that are not on the page
 * @var list<array{id: int, name: string}> $deleted texts
 */
use MusicLibrary\Panel\PageEditor;

$add = fn (string $block, string $name): string => "<button class=\"pill\" form=\"" . PageEditor::FORM . "\" name=\"do\" value=\"add:$block\""
    . " title=\"{$form->t('block_buttons.add', ['name' => $name])}\">" . self::e($name) . '</button>';
?>
<aside class="own" aria-label="<?= $form->t('edit.bar') ?>">
<p id="message" role="status"<?= $message === null ? '' : ' class="' . ($message['error'] ? 'bad' : 'good') . '"' ?>><?= self::e($message['text'] ?? '') ?></p>
<div class="own-bar">
<?php if ($isEditing): ?>
<?= $editor->open('blocks', 'id="' . PageEditor::FORM . '" data-live') ?><button name="do" value="save" hidden><?= $form->t('buttons.save') ?></button></form>
<details class="own-add"><summary class="btn small" title="<?= $form->t('edit.add_title') ?>"><?= $form->t('edit.add') ?></summary><div>
<p><button class="btn small primary" form="<?= PageEditor::FORM ?>" name="do" value="add:text" title="<?= $form->t('edit.add_text_title') ?>"><?= $form->t('edit.add_text') ?></button></p>
<?php if ($available): ?>
<h2><?= $form->t('available') ?></h2>
<ul class="pills">
<?php foreach ($available as $block => $name): ?>
<li data-id="<?= $block ?>"><?= $add($block, $name) ?></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($deleted): ?>
<h2><?= $form->t('edit.deleted') ?></h2>
<ul class="pills">
<?php foreach ($deleted as $text): ?>
<li><button class="pill" form="<?= PageEditor::FORM ?>" name="do" value="restore:<?= $text['id'] ?>" title="<?= $form->t('edit.restore', ['name' => $text['name']]) ?>"><?= self::e($text['name']) ?></button></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</div></details>
<?= $background ?>
<a class="btn small primary" href="<?= $this->url($path) ?>" title="<?= $form->t('edit.done_title') ?>"><?= $form->t('edit.done') ?></a>
<?php else: ?>
<?php if ($canEdit): ?>
<a class="btn small primary" href="<?= $this->url($path) ?>?edit" title="<?= $form->t('edit.edit_title') ?>"><?= $form->t('edit.edit') ?></a>
<?php endif ?>
<?php if ($songs !== null): ?>
<a class="btn small" href="<?= self::e($this->url($songs)) ?>" title="<?= $form->t('nav_titles.songs') ?>"><?= $form->t('nav.songs') ?></a>
<?php endif ?>
<?= $background ?>
<a class="btn small" href="<?= $this->url('admin/') ?>" title="<?= $form->t('edit.panel_title') ?>"><?= $form->t('edit.panel') ?></a>
<?php endif ?>
</div>
</aside>
