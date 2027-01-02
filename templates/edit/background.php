<?php
/**
 * The images behind a page and behind its heading, with their credits.
 *
 * @var MusicLibrary\Panel\PageEditor $editor
 * @var MusicLibrary\Panel\Form $form
 * @var array<string, array<string, mixed>> $backgrounds by place
 */
use MusicLibrary\Render\Images;
?>
<details class="own-add"><summary class="btn minor" title="<?= $form->t('background.open_title') ?>"><?= $form->t('background.open') ?></summary><div>
<?php foreach (['page', 'header'] as $place): ?>
<?php $image = $backgrounds[$place] ?? null ?>
<?= $editor->open('background', 'data-live data-large') ?><?= $form->hidden('place', $place) ?><fieldset><legend><?= $form->t("background.$place") ?></legend>
<?php if ($image): ?>
<?php $file = $this->images->own(Images::SMALL . $image['file']) ?? '' ?>
<img src="<?= $this->url($file) ?>" alt=""<?= $this->dimensions($file) ?>>
<?php endif ?>
<p><label><?= $form->t($image ? 'background.other' : 'background.image') ?> <input type="file" name="image" accept="image/*"<?= $image ? '' : ' required' ?>></label></p>
<div class="fields"><?= $form->input('author', 'background.author', $image['author'] ?? '', ['maxlength' => 200]) ?><?= $form->input('license', 'background.license', $image['license'] ?? '', ['maxlength' => 200]) ?><?= $form->input('source', 'background.source', $image['source'] ?? '', ['maxlength' => 500, 'placeholder' => 'https://']) ?></div>
<p><?= $form->button('save', 'minor primary') ?><?php if ($image): ?> <button type="submit" class="btn minor" name="do" value="remove" title="<?= $form->t("background.remove_$place") ?>"><?= $form->t('background.remove') ?></button><?php endif ?></p></fieldset></form>
<?php endforeach ?>
<p class="hint"><?= $form->t('background.hint') ?></p>
</div></details>
