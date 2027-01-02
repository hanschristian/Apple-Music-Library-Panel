<?php
/**
 * @var array<string, mixed> $station
 * @var array<string, mixed> $imported values of Music
 * @var array<string, list<string>> $suggested by field
 * @var list<string> $genres of the station
 * @var array{state: string, names: list<string>} $place on the map
 * @var bool $isNew
 * @var bool $isMaking whether the Mac has been asked to make it in Music
 * @var array{code: string, message: string}|null $makingProblem why the Mac did not make it the last time
 */
use MusicLibrary\Panel\Form;
use MusicLibrary\Panel\Sections\Radios;

$field = function (string $name, array $attributes = []) use ($form, $station, $imported): string {
    $music = (string) ($imported[$name] ?? '');
    return $form->input($name, "radio.$name", $station[$name], $attributes + ($music === '' ? [] : ['placeholder' => $music]));
};
?>
<section class="card" aria-labelledby="station-h"><?= $form->head('station', $station['path'] === null ? '' : $this->link($station['path'], $this->text->t('panel.view'), $this->text->t('panel.view_page'), ' class="pill"')) ?>
<?= $form->open($isNew ? 'create' : 'save', $isNew ? '' : 'data-autosave data-refresh') ?>
<div class="fields">
<?= $field('name', ['required' => !$imported]) ?>
<?= $field('stream', ['type' => 'url', 'required' => !$imported]) ?>
<?= $field('website', ['type' => 'url']) ?>
<?= $field('language', ['list' => 'languages']) ?>
</div>
<?= $form->input('genre', 'radio.genre', implode(', ', $genres), [
    'list' => 'genres', 'data-several' => true, 'autocomplete' => 'off',
]) ?>
<div class="fields" data-group>
<?= $field('city', ['list' => 'cities', 'data-cities' => $this->url('admin/radios/?file=cities'), 'autocomplete' => 'off']) ?>
<?= $form->input('country', 'radio.country', $this->text->term('country', (string) $station['country']), [
    'list' => 'countries', 'placeholder' => $this->text->term('country', (string) ($imported['country'] ?? '')),
]) ?>
<?php if (!$isNew): ?>
<p class="hint"><?= $form->t("radio.place.{$place['state']}", ['name' => $place['names'][0] ?? $station['city']]) ?></p>
<?php endif ?>
</div>
<?= $form->area('description', 'radio.description', $station['description'], ['placeholder' => (string) ($imported['description'] ?? '')]) ?>
<?= Form::suggestions('cities', []) . Form::suggestions('genres', $suggested['genre']) . Form::suggestions('countries', $suggested['country']) . Form::suggestions('languages', $suggested['language']) ?>
<?php if ($isNew): ?>
<p><?= $form->button('create', 'primary') ?></p></form>
<?php else: ?>
<?= $form->check('enabled', $form->t('radio.shown'), (bool) $station['enabled']) ?>
<?= $form->check('loved', $this->t('fields.loved.label'), (bool) $station['loved']) ?>
<?= $form->save() ?>
<?php if ($place['state'] === 'several'): ?>
<?= $form->open('save', 'data-live') ?><?= $form->hidden('country', $station['country'] ?? '') ?><p><?= $form->t('radio.which_city') ?></p><ul class="pills">
<?php foreach ($place['names'] as $name): ?>
<li><button type="submit" class="pill" name="city" value="<?= self::e($name) ?>" title="<?= $form->t('radio.choose_city', ['name' => $name]) ?>"><?= self::e($name) ?></button></li>
<?php endforeach ?>
</ul></form>
<?php endif ?>
<?= $form->open('test', 'data-live') ?><p><?= $form->button('test', 'minor') ?></p></form>
<?php endif ?>
</section>
<?php if (!$isNew): ?>
<section class="card" aria-labelledby="logo-h"><?= $form->head('logo') ?>
<div class="picture">
<?php if (($logo = $this->stationLogo($station)) !== null): ?>
<img src="<?= $this->url($logo) ?>" alt="<?= $form->t('current_image') ?>"<?= $this->dimensions($logo) ?>>
<?php endif ?>
<?php if ($station['own_image'] !== null): ?>
<?= $form->open('logo-remove', 'data-live') ?><?= $form->button('remove', 'minor') ?></form>
<?php endif ?>
<?= $form->open('logo', 'data-live') ?><?= $form->input('logo', 'image_file', '', ['type' => 'file', 'accept' => 'image/*', 'required' => true]) ?><?= $form->button('upload', 'minor') ?></form>
</div>
</section>
<?php if ($station['imported'] === null): ?>
<section class="card" aria-labelledby="station_to_music-h"><?= $form->head('station_to_music') ?>
<?php if ($isMaking): ?>
<p><?= $form->t('radio.making') ?></p>
<?php else: ?>
<?php if ($makingProblem !== null): ?>
<p class="error"><?= $form->t($this->text->has("panel.songs.problems.{$makingProblem['code']}") ? "songs.problems.{$makingProblem['code']}" : 'songs.problems.unexpected', ['message' => $makingProblem['message']]) ?></p>
<?php endif ?>
<?= $form->open('to-music', 'data-live') ?><p><?= $form->button('station_to_music', 'minor') ?></p></form>
<?php endif ?>
</section>
<?php endif ?>
<?php if (Radios::isDeletable($station)): ?>
<section class="card" aria-labelledby="delete_station-h"><?= $form->head('delete_station') ?>
<?= $form->open('delete') ?><p><?= $form->button('delete', 'danger') ?></p></form>
</section>
<?php endif ?>
<?php endif ?>
