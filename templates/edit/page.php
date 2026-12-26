<?php
/**
 * The columns of a page that is being changed, and the options of its kind of page.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var array{left: string, right: string} $columns HTML
 * @var string $type
 * @var list<string> $options settings
 * @var array<string, mixed>|null $own the page, when the owner has written it
 * @var bool $isPlaying it has the song that plays now
 */
$kind = $form->text("page_types.$type");
$settings = $isPlaying ? [...$options, 'nowplaying.idle_minutes'] : $options;
?>
<p class="own edit-note"><?= $form->t('edit.note', ['kind' => $kind]) ?></p>
<?php if ($type === 'home'): ?>
<div class="edit-column" data-column="right"><?= $columns['right'] ?></div>
<?php else: ?>
<div class="two<?= $columns['left'] === '' ? ' edit-one' : '' ?>"><div class="lc" data-column="left"><?= $columns['left'] === '' ? '<p class="edit-nothing">' . $form->t('columns.left') . '</p>' : $columns['left'] ?></div><div class="rc" data-column="right"><?= $columns['right'] ?></div></div>
<?php endif ?>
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
