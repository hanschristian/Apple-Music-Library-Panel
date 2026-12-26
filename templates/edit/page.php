<?php
/**
 * The rows of a page that is being changed, and the options of its kind of page.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var list<array<string, mixed>> $rows from Layout::rows(), with the html of each column
 * @var string $type
 * @var list<string> $options settings
 * @var array<string, mixed>|null $own the page, when the owner has written it
 * @var bool $isPlaying it has the song that plays now
 */
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Render\Layout;

$kind = $form->text("page_types.$type");
$settings = $isPlaying ? [...$options, 'nowplaying.idle_minutes'] : $options;
?>
<p class="own edit-note"><?= $form->t('edit.note', ['kind' => $kind]) ?></p>
<?php $gap = fn (int $at): string => "<div class=\"edit-gap own\" data-column=\"new:$at\">" . $editor->rowButton("row:$at", 'add', '+', $at + 1) . '</div>' ?>
<?php foreach ($rows as $i => $row): ?>
<?= $gap($i) ?>
<div class="edit-row" id="edit-row-<?= $i ?>" role="group" aria-label="<?= $form->t('rows.name', ['n' => $i + 1]) ?>">
<div class="edit-tools own"><strong><?= $form->t('rows.name', ['n' => $i + 1]) ?></strong>
<?php if (!isset($row['own'])): ?>
<span class="edit-shapes"><?php foreach (array_keys(Layout::ROWS) as $size): ?><?= $editor->rowButton("row-size:$i:$size", $size, PageEditor::shape($size), $i + 1, $size === $row['size']) ?><?php endforeach ?></span>
<?php endif ?>
<span><?= in_array($row['size'], ['half', 'third'], true) ? $editor->rowButton("row-fit:$i", 'fit', '⊞', $i + 1, attributes: ' hidden') : '' ?><?= $editor->rowButton("row-place:$i:" . $i - 1, 'up', '↑', $i + 1) ?><?= $editor->rowButton("row-place:$i:" . $i + 2, 'down', '↓', $i + 1) ?><?= $editor->rowButton("row-remove:$i", 'remove', '×', $i + 1) ?></span></div>
<div class="row <?= $row['size'] ?>"><?php foreach ($row['html'] as $n => $html): ?><div data-column="<?= "$i:$n" ?>"><?= $html === '' ? '<p class="edit-nothing">' . $form->t('rows.empty') . '</p>' : $html ?></div><?php endforeach ?></div>
</div>
<?php endforeach ?>
<?= $gap(count($rows)) ?>
<?= $own === null ? '' : $this->render('edit/own-page', ['editor' => $editor, 'form' => $form, 'own' => $own]) ?>
<section class="card own" aria-labelledby="edit-options-h"><div class="sechead"><h2 id="edit-options-h"><?= $form->t('edit.options', ['kind' => $kind]) ?></h2></div>
<?php if ($settings): ?>
<?= $editor->open('settings', 'data-autosave data-refresh') ?>
<?php if ($type === 'song'): ?>
<p class="hint"><?= $form->t('cards.weights.help') ?></p>
<?php endif ?>
<div class="fields">
<?php foreach ($settings as $setting): ?>
<?= $form->setting($setting) ?>
<?php endforeach ?>
</div>
<?= $form->save() ?>
<?php endif ?>
<?= $editor->open('reset', 'data-live') ?><p class="hint"><?= $form->t('edit.reset_hint') ?></p><p><?= $form->button('reset', 'small') ?></p></form>
</section>
