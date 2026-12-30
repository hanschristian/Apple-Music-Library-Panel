<?php
/**
 * @var array<int, string>|null $icon
 * @var array<string, string> $translations names of the languages that the texts can be translated into, by code
 */
use MusicLibrary\Panel\Fields;

$variables = ['site_title', 'tagline', 'updated', 'year', 'songs', 'albums', 'artists', 'genres', 'scrobbles'];
?>
<section class="card" aria-labelledby="identity-h"><?= $form->head('identity') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?= $form->setting('site.title') ?><?= $form->setting('site.tagline') ?><?= $form->setting('site.timezone') ?><?= $form->setting('site.lastfm_user') ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="icon-h"><?= $form->head('icon') ?>
<div class="picture">
<?php if ($icon): ?>
<img src="<?= $this->url($icon[180]) ?>" alt="<?= $form->t('current_image') ?>" width="90" height="90">
<?= $form->open('icon-remove', 'data-live') ?><?= $form->button('remove', 'small') ?></form>
<?php endif ?>
<?= $form->open('icon', 'data-live') ?><?= $form->input('icon', 'icon_file', '', ['type' => 'file', 'accept' => 'image/png,image/webp,image/jpeg', 'required' => true]) ?><?= $form->button('upload', 'small') ?></form>
</div>
</section>
<section class="card" aria-labelledby="languages-h"><?= $form->head('languages') ?>
<?= $form->open('settings', 'data-autosave data-refresh', 'fields') ?>
<?= $form->setting('site.languages.enabled') ?><div><?= $form->setting('site.languages.default') ?><?= $form->setting('site.languages.detect') ?><?= $form->setting('site.languages.links') ?></div>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="display-h"><?= $form->head('display') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?php foreach (Fields::DISPLAY as $setting): ?>
<?= $form->setting($setting) ?>
<?php endforeach ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="content-h"><?= $form->head('content') ?>
<?= $form->open('settings', 'data-autosave') ?>
<?= $form->setting('site.home_text') ?><?= $form->setting('site.personal_intro') ?><?= $form->setting('site.footer') ?>
<?= $form->save() ?>
<details><summary title="<?= $form->t('variables_title') ?>"><?= $form->t('variables') ?></summary>
<dl class="variables">
<?php foreach ($variables as $name): ?>
<dt><code>{<?= $name ?>}</code></dt><dd><?= $form->t("variable.$name") ?></dd>
<?php endforeach ?>
</dl></details>
</section>
<section class="card" aria-labelledby="translations-h"><?= $form->head('translations') ?>
<?php foreach ($translations as $code => $name): ?>
<details><summary lang="<?= $code ?>" title="<?= $form->t('texts_in', ['name' => $name]) ?>"><?= $name ?></summary>
<?= $form->open('settings', 'data-autosave') ?>
<?php foreach (Fields::TRANSLATED as $field): ?>
<?= $form->setting("site.translations.$code.$field", "settings.site.$field") ?>
<?php endforeach ?>
<?= $form->save() ?>
</details>
<?php endforeach ?>
</section>
