<?php
/**
 * @var array<string, mixed> $theme values in use
 * @var array<string, int> $fonts installed ones, with their size in KB
 * @var string $asked name of the font that could not be installed
 */
use MusicLibrary\Panel\Fields;
use MusicLibrary\Panel\Form;
use MusicLibrary\Panel\GoogleFonts;
use MusicLibrary\Render\Theme;

$local = array_keys(Theme::LOCAL);
$number = fn (string $name, string $label, int|string $value, int $least, int $most): string => '<input type="number"'
    . " name=\"$name\" value=\"$value\" min=\"$least\" max=\"$most\" aria-label=\"{$form->t($label)}\" title=\"{$form->t($label)}\">";
$colour = fn (string $name, string $value): string => "<input type=\"color\" name=\"$name\" value=\"$value\""
    . " aria-label=\"{$form->t('colour')}\" title=\"{$form->t('colour')}\">";
?>
<section class="card" aria-labelledby="colours-h"><?= $form->head('colours') ?>
<?= $form->open('settings', 'data-autosave data-refresh') ?>
<div class="scroll"><table class="colours">
<thead><tr><th scope="col"><?= $form->t('colour') ?></th><th scope="col"><?= $this->t('preferences.light') ?></th><th scope="col"><?= $this->t('preferences.dark') ?></th></tr></thead>
<tbody>
<?php foreach (array_keys($theme['light']) as $name): ?>
<?php $label = $this->text->t("panel.colours.$name") ?>
<tr><th scope="row"><?= self::e($label) ?></th>
<?php foreach (['light', 'dark'] as $mode): ?>
<td><input type="color" name="s[theme.<?= $mode ?>.<?= $name ?>]" value="<?= self::e($theme[$mode][$name]) ?>" aria-label="<?= $form->t("colour_$mode", ['name' => $label]) ?>" title="<?= $form->t("colour_$mode", ['name' => $label]) ?>"> <code><?= self::e($theme[$mode][$name]) ?></code></td>
<?php endforeach ?>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?= $form->save() ?>
</section>
<?php foreach (['light', 'dark'] as $mode): ?>
<?php $gradients = $theme['gradients'][$mode] ?>
<section class="card" aria-labelledby="gradients_<?= $mode ?>-h"><?= $form->head("gradients_$mode") ?>
<?= $form->open('settings', 'data-autosave data-refresh') ?>
<div class="gradients">
<?php foreach (['background', 'highlight'] as $name): ?>
<?php $prefix = "theme.gradients.$mode.$name" ?>
<fieldset><legend><?= $form->t("gradient.$name") ?></legend>
<div class="preview" style="background:<?= Theme::gradient($gradients[$name]) ?>"></div>
<?= $form->setting("$prefix.angle", 'gradient.angle', $gradients[$name]['angle']) ?>
<table data-group><thead><tr><th scope="col"><?= $form->t('colour') ?></th><th scope="col"><?= $form->t('gradient.at') ?></th><th scope="col"><?= $form->t('gradient.opacity') ?></th></tr></thead><tbody>
<?php foreach ([...$gradients[$name]['stops'], ...(count($gradients[$name]['stops']) < 6 ? [null] : [])] as $i => $stop): ?>
<?php $row = "s[$prefix.stops][$i]" ?>
<tr><td><?= $colour("{$row}[colour]", $stop[0] ?? '#ffffff') ?></td><td><?= $number("{$row}[at]", 'gradient.at', $stop[1] ?? '', 0, 100) ?></td><td><?= $number("{$row}[opacity]", 'gradient.opacity', $stop[2] ?? 100, 0, 100) ?></td></tr>
<?php endforeach ?>
</tbody></table>
</fieldset>
<?php endforeach ?>
<fieldset class="spots"><legend><?= $form->t('gradient.spots') ?></legend>
<div class="preview" style="background:<?= implode(',', array_filter([$gradients['spots'] ? Theme::spots($gradients['spots']) : '', Theme::gradient($gradients['background'])])) ?>"></div>
<div class="scroll"><table data-group><thead><tr><th scope="col"><?= $form->t('colour') ?></th><?php foreach (['x', 'y', 'size', 'opacity'] as $part): ?><th scope="col"><?= $form->t("gradient.$part") ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach ([...$gradients['spots'], ...(count($gradients['spots']) < 6 ? [null] : [])] as $i => $spot): ?>
<?php $row = "s[theme.gradients.$mode.spots][$i]" ?>
<tr><td><?= $colour("{$row}[colour]", $spot['color'] ?? '#ffffff') ?></td><td><?= $number("{$row}[x]", 'gradient.x', $spot['x'] ?? 50, 0, 100) ?></td><td><?= $number("{$row}[y]", 'gradient.y', $spot['y'] ?? 50, 0, 100) ?></td><td><?= $number("{$row}[size]", 'gradient.size', $spot['size'] ?? '', 50, 2000) ?></td><td><?= $number("{$row}[opacity]", 'gradient.opacity', $spot['opacity'] ?? 50, 0, 100) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
</fieldset>
</div>
<p class="hint"><?= $form->t('gradient.empty') ?></p>
<?= $form->save() ?>
</section>
<?php endforeach ?>
<section class="card" aria-labelledby="fonts-h"><?= $form->head('fonts') ?>
<?= $form->open('fonts', 'data-autosave data-refresh', 'fields') ?>
<?php foreach (Theme::FONTS as $element): ?>
<?php $chosen = $this->settings["theme.fonts.$element"] ?? '' ?>
<?= $form->select($element, "fonts.$element", array_filter([
    '' => $form->text($element === 'body' ? 'fonts.default' : 'fonts.same'),
    'Google Fonts' => array_combine(array_keys($fonts), array_keys($fonts)),
    $form->text('fonts.local') => array_combine($local, $local),
]), $chosen) ?>
<?php endforeach ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="google_fonts-h"><?= $form->head('google_fonts') ?>
<?php if ($fonts): ?>
<ul class="lines">
<?php foreach ($fonts as $name => $size): ?>
<li><span style="font-family:'<?= $name ?>'"><strong><?= $name ?></strong> AaBbCc 0123 áéîõüñç</span> <small><?= $form->t('fonts.size', ['n' => $this->text->number($size)]) ?></small>
<?= $form->open('font-remove', 'data-live') ?><?= $form->hidden('name', $name) ?><?= $form->button('remove', 'small') ?></form></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?= $form->open('font-install', 'data-live', 'fields') ?>
<?= $form->input('name', 'fonts.name', $asked, ['maxlength' => 60, 'required' => true, 'list' => 'google-fonts']) ?>
<?= Form::suggestions('google-fonts', array_diff(GoogleFonts::SUGGESTIONS, array_keys($fonts))) ?>
<?= $form->checks('use', 'fonts.use', array_combine(Theme::FONTS, array_map(static fn (string $e): string => $form->text("fonts.$e"), Theme::FONTS)), []) ?>
<p><?= $form->button('install') ?></p></form>
</section>
<section class="card" aria-labelledby="glass-h"><?= $form->head('glass') ?>
<?= $form->open('settings', 'data-autosave data-refresh', 'fields') ?>
<?php foreach (Fields::SIZES as $setting): ?>
<?= $form->setting($setting) ?>
<?php endforeach ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="display-h"><?= $form->head('display') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?php foreach (Fields::DISPLAY as $setting): ?>
<?= $form->setting($setting) ?>
<?php endforeach ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="reset-h"><?= $form->head('reset') ?>
<?= $form->open('reset', 'data-live') ?><p><?= $form->button('reset') ?></p></form>
</section>
