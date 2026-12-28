<?php
/**
 * What can be added at the end of a column.
 *
 * @var MusicLibrary\Panel\Form $form
 * @var string $place row and column
 * @var array<string, string> $available names of the blocks that are not on the page
 * @var list<array{id: int, name: string}> $deleted texts
 */
use MusicLibrary\Panel\PageEditor;

$button = static fn (string $do, string $title, string $name): string => '<li><button class="pill" form="' . PageEditor::FORM
    . "\" name=\"do\" value=\"$do:$place\" title=\"$title\">$name</button>";
?>
<details class="edit-add own" name="edit-add"><summary class="btn small" title="<?= $form->t('edit.add_title') ?>">+ <?= $form->t('edit.add') ?></summary>
<ul class="pills">
<?= $button('add:text', $form->t('edit.add_text_title'), $form->t('edit.add_text')) ?>

<?php foreach ($available as $block => $name): ?>
<?= $button("add:$block", $form->t('block_buttons.add', ['name' => $name]), self::e($name)) ?>

<?php endforeach ?>
</ul>
<?php if ($deleted): ?>
<p class="label"><?= $form->t('edit.deleted') ?></p>
<ul class="pills">
<?php foreach ($deleted as $text): ?>
<?= $button("restore:{$text['id']}", $form->t('edit.restore', ['name' => $text['name']]), self::e($text['name'])) ?>

<?php endforeach ?>
</ul>
<?php endif ?>
</details>
