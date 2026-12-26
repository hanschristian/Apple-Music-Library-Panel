<?php
/**
 * A block of a page that is being changed.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var array<string, mixed> $block block, and limit or text
 * @var string $html
 * @var bool $canCross its row has more columns
 * @var bool $canShare it can be beside another block in its column
 * @var string $name
 * @var array<string, string> $others languages in which the text is written, besides this one
 */
use MusicLibrary\Panel\PageEditor;

$id = $block['block'];
$text = $block['text'] ?? null;
$version = $text['versions'][$this->text->language] ?? [];
?>
<div class="edit" id="edit-<?= $id ?>" data-id="<?= $id ?>">
<div class="edit-tools own" role="group" aria-label="<?= self::e($name) ?>"><strong><?= self::e($name) ?></strong>
<?php if (isset($block['limit'])): ?>
<label class="limit"><?= $form->t('items') ?> <input type="number" form="<?= PageEditor::FORM ?>" name="limit[<?= $id ?>]" value="<?= $block['limit'] ?>" min="1" max="100" required aria-label="<?= $form->t('items_of', ['name' => $name]) ?>"></label>
<?php endif ?>
<span><?= $editor->button('up', $id, '↑', $name) ?><?= $editor->button('down', $id, '↓', $name) ?><?= $canCross ? $editor->button('cross', $id, '⇄', $name) : '' ?><?= $canShare ? $editor->button('half', $id, isset($block['half']) ? '1' : '½', $name, isset($block['half']) ? 'whole' : 'half') : '' ?><?= $editor->button('remove', $id, '×', $name) ?></span></div>
<?php if ($text !== null): ?>
<div class="card own"><?= $editor->open('text', 'data-autosave') ?><?= $form->hidden('id', $text['id']) ?>
<?= $form->input('title', 'edit.text_title', $version['title'] ?? '', ['maxlength' => 200]) ?>
<?= $form->area('html', 'edit.text_html', $version['html'] ?? '', ['data-editor' => true, 'rows' => 8]) ?>
<p class="hint"><?= $form->t('edit.text_language', ['name' => MusicLibrary\I18n\Languages::ALL[$this->text->language]]) ?><?= $others ? ' ' . $form->t('edit.text_others', ['names' => implode(', ', $others)]) : '' ?></p>
<?= $form->save() ?></div>
<?php else: ?>
<?= $html ?>
<?php if ($html === '' || $id === 'nowplaying'): ?>
<p class="edit-nothing"><?= $form->t('edit.nothing') ?></p>
<?php endif ?>
<?php endif ?>
</div>
