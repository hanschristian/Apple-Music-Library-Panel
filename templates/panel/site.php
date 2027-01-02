<?php
/**
 * @var array<int, string>|null $icon
 * @var array<string, array<string, string|null>> $texts values by language and field, the default language first
 */
use MusicLibrary\I18n\Languages;
use MusicLibrary\Panel\Fields;

$variables = ['site_title', 'tagline', 'updated', 'year', 'songs', 'albums', 'artists', 'genres', 'scrobbles'];
?>
<section class="card" aria-labelledby="identity-h"><?= $form->head('identity') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?= $form->setting('site.timezone') ?><?= $form->setting('site.lastfm_user') ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="icon-h"><?= $form->head('icon') ?>
<div class="picture">
<?php if ($icon): ?>
<img src="<?= $this->url($icon[180]) ?>" alt="<?= $form->t('current_image') ?>" width="180" height="180">
<?= $form->open('icon-remove', 'data-live') ?><?= $form->button('remove', 'minor') ?></form>
<?php endif ?>
<?= $form->open('icon', 'data-live') ?><?= $form->input('icon', 'icon_file', '', ['type' => 'file', 'accept' => 'image/png,image/webp,image/jpeg', 'required' => true]) ?><?= $form->button('upload', 'minor') ?></form>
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
<?php foreach ($texts as $code => $values): $isDefault = $code === array_key_first($texts); $name = Languages::ALL[$code] ?>
<details<?= $isDefault ? ' open' : '' ?>><summary title="<?= $form->t('texts_in', ['name' => $name]) ?>"><span lang="<?= $code ?>"><?= $name ?></span><?= $isDefault ? ' ' . $form->t('default_language') : '' ?></summary>
<?= $form->open('settings', 'data-autosave') ?>
<?php foreach ($values as $field => $value): ?>
<?= $form->setting("site.translations.$code.$field", "settings.site.$field", $value, $isDefault && $field === 'title') ?>
<?php endforeach ?>
<?= $form->save() ?>
</details>
<?php endforeach ?>
<details><summary title="<?= $form->t('variables_title') ?>"><?= $form->t('variables') ?></summary>
<dl class="variables">
<?php foreach ($variables as $name): ?>
<dt><code>{<?= $name ?>}</code></dt><dd><?= $form->t("variable.$name") ?></dd>
<?php endforeach ?>
</dl></details>
</section>
