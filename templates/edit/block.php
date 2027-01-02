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
 * @var array<string, string> $columns of its table, or lists of its card, that can be hidden
 * @var array<string, string> $orders that its list can have
 * @var list<string> $views ways in which it can show its items
 * @var int $most items that it can have
 * @var list<string> $options settings that are only about this block
 * @var string $name
 * @var array<string, string> $others languages in which the text is written, besides this one
 */
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Render\Layout;

$id = $block['block'];
$text = $block['text'] ?? null;
$version = $text['versions'][$this->text->language] ?? [];
?>
<div class="edit" id="edit-<?= $id ?>" data-id="<?= $id ?>">
<div class="edit-tools own" role="group" aria-label="<?= self::e($name) ?>"><strong><?= self::e($name) ?></strong>
<?php if (isset($block['limit'])): ?>
<label class="limit"><?= $form->t('items') ?> <input type="number" form="<?= PageEditor::FORM ?>" name="limit[<?= $id ?>]" value="<?= $block['limit'] ?>" min="1" max="<?= $most ?>" required title="<?= $form->t('items_of', ['name' => $name]) ?>"></label>
<?php endif ?>
<span><?= $editor->button('up', $id, '↑', $name) ?><?= $editor->button('down', $id, '↓', $name) ?><?= $canCross ? $editor->button('cross', $id, '⇄', $name) : '' ?><?= $canShare ? $editor->button('half', $id, isset($block['half']) ? '1' : '½', $name, isset($block['half']) ? 'whole' : 'half') : '' ?><?= $editor->button('remove', $id, '×', $name) ?></span></div>
<?php if ($columns || $orders || $views || isset($block['periods']) || $options): ?>
<details class="edit-options own"><summary title="<?= $form->t('edit.options_title', ['name' => $name]) ?>"><?= $form->t('edit.options') ?></summary>
<?php if ($views): ?>
<fieldset class="checks"><legend><?= $form->t(isset(Layout::CHARTS[$id]) ? 'edit.view_albums' : 'edit.view') ?></legend>
<?php foreach ($views as $view): ?>
<label class="check"><input type="radio" form="<?= PageEditor::FORM ?>" name="view[<?= $id ?>]" value="<?= $view ?>"<?= $view === $block['view'] ? ' checked' : '' ?>><span><?= $form->t("edit.views.$view") ?></span></label>
<?php endforeach ?>
</fieldset>
<?php endif ?>
<?php if ($orders): ?>
<p><label for="order-<?= $id ?>"><?= $form->t('edit.order') ?></label> <select id="order-<?= $id ?>" form="<?= PageEditor::FORM ?>" name="order[<?= $id ?>]">
<?php foreach ($orders as $order => $label): ?>
<option value="<?= $order ?>"<?= $order === (string) $block['order'] ? ' selected' : '' ?>><?= self::e($label) ?></option>
<?php endforeach ?>
</select></p>
<?php endif ?>
<?php if (isset($block['periods'])): ?>
<p><input type="hidden" form="<?= PageEditor::FORM ?>" name="periods[<?= $id ?>]" value="0"><label class="check"><input type="checkbox" form="<?= PageEditor::FORM ?>" name="periods[<?= $id ?>]" value="1"<?= $block['periods'] ? ' checked' : '' ?>><span><?= $form->t('edit.periods') ?></span></label></p>
<?php endif ?>
<?php if ($columns): ?>
<fieldset class="checks"><legend><?= $form->t(isset(Layout::CHARTS[$id]) ? 'edit.lists' : 'edit.columns') ?></legend><input type="hidden" form="<?= PageEditor::FORM ?>" name="columns[<?= $id ?>][]" value="">
<?php foreach ($columns as $column => $label): ?>
<label class="check"><input type="checkbox" form="<?= PageEditor::FORM ?>" name="columns[<?= $id ?>][]" value="<?= $column ?>"<?= in_array($column, $block['without'] ?? [], true) ? '' : ' checked' ?>><span><?= self::e($label) ?></span></label>
<?php endforeach ?>
</fieldset>
<?php endif ?>
<?php if ($columns || $orders || $views || isset($block['periods'])): ?>
<p class="save"><button type="submit" class="btn minor" form="<?= PageEditor::FORM ?>" name="do" value="save" title="<?= $form->t('buttons.save_title') ?>"><?= $form->t('buttons.save') ?></button></p>
<?php endif ?>
<?php if ($options): ?>
<?= $editor->open('settings', 'data-autosave data-refresh') ?>
<?= $id === 'related' ? '<p class="hint">' . $form->t('cards.weights.help') . '</p>' : '' ?>
<div class="fields">
<?php foreach ($options as $setting): ?>
<?= $form->setting($setting) ?>
<?php endforeach ?>
</div>
<?= $form->save() ?>
<?php endif ?>
</details>
<?php endif ?>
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
