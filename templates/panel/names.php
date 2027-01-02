<?php
/**
 * @var string $tab
 * @var array<string, array<string, list<string>>> $aliases
 * @var array<string, list<string>> $credits
 * @var list<array<string, mixed>> $countries
 * @var list<array{old: string, new: string, songs: int}> $genres that are written in several ways
 * @var bool $isAutomatic whether they are corrected without asking
 */
use MusicLibrary\Panel\Form;
use MusicLibrary\Panel\Sections\Names;

$kinds = [];
foreach (Names::KINDS as $kind) {
    $kinds[$kind] = $this->text->t("kind.$kind");
}
$lines = static fn (array $values): string => implode("\n", $values);
?>
<nav aria-label="<?= $form->t('lists_label') ?>"><ul class="seg long">
<?php foreach (Names::TABS as $name): ?>
<li><a href="<?= $this->url("admin/names/?tab=$name") ?>" title="<?= $form->t("names.{$name}_title") ?>"<?= $name === $tab ? ' aria-current="page"' : '' ?>><?= $form->t("names.$name") ?></a></li>
<?php endforeach ?>
</ul></nav>
<?php if ($tab === 'aliases'): ?>
<section class="card" aria-labelledby="genres-h"><?= $form->head('genres') ?>
<p><?= $form->t($isAutomatic ? 'names.genres_on' : ($genres ? 'names.genres_found' : 'names.genres_none')) ?></p>
<?php if ($genres): ?>
<ul>
<?php foreach ($genres as $genre): ?>
<li><?= $form->t('names.genre_change', ['old' => $genre['old'], 'new' => $genre['new'], 'songs' => $this->text->n('units.song', $genre['songs'])]) ?></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?= $form->open('genres', 'data-live') ?><?= $form->hidden('automatic', $isAutomatic ? 0 : 1) ?>
<p><?= $isAutomatic ? $form->button('genres_off', 'minor') : $form->button('genres_on', 'primary') ?></p></form>
</section>
<section class="card" aria-labelledby="aliases-h"><?= $form->head('aliases') ?>
<?= $aliases ? '' : "<p>{$form->t('nothing')}</p>" ?>
<?php foreach ($aliases as $kind => $names): ?>
<h3><?= self::e($kinds[$kind]) ?></h3>
<?php foreach ($names as $name => $variants): ?>
<details><summary title="<?= $form->t('edit_title', ['name' => $name]) ?>"><strong><?= self::e($name) ?></strong> <span class="note"><?= self::e(implode(' · ', $variants)) ?></span></summary>
<?= $form->open('alias', 'data-live') ?><?= $form->hidden('kind', $kind) ?><?= $form->hidden('old', $name) ?>
<div class="fields"><?= $form->input('name', 'names.name', $name, ['required' => true]) ?><?= $form->area('variants', 'names.variants', $lines($variants), ['required' => true]) ?></div>
<p class="actions"><?= $form->button('save', 'minor primary') ?><?= $form->button('delete_name', 'minor', ' name="action" value="alias-delete" formnovalidate') ?></p></form>
</details>
<?php endforeach ?>
<?php endforeach ?>
</section>
<section class="card" aria-labelledby="new_alias-h"><?= $form->head('new_alias') ?>
<?= $form->open('alias', 'data-live') ?>
<div class="fields"><?= $form->select('kind', 'names.kind', $kinds, 'artist') ?><?= $form->input('name', 'names.name', '', ['required' => true]) ?><?= $form->area('variants', 'names.variants', '', ['required' => true]) ?></div>
<p><?= $form->button('add', 'primary') ?></p></form>
</section>
<?php elseif ($tab === 'credits'): ?>
<section class="card" aria-labelledby="credits-h"><?= $form->head('credits') ?>
<?= $credits ? '' : "<p>{$form->t('nothing')}</p>" ?>
<?php foreach ($credits as $name => $members): ?>
<details><summary title="<?= $form->t('edit_title', ['name' => $name]) ?>"><strong><?= self::e($name) ?></strong> <span class="note"><?= self::e(implode(' · ', $members)) ?></span></summary>
<?= $form->open('credit', 'data-live') ?><?= $form->hidden('old', $name) ?>
<div class="fields"><?= $form->input('name', 'names.credit', $name, ['required' => true]) ?><?= $form->area('members', 'names.members', $lines($members), ['required' => true]) ?></div>
<p class="actions"><?= $form->button('save', 'minor primary') ?><?= $form->button('delete_name', 'minor', ' name="action" value="credit-delete" formnovalidate') ?></p></form>
</details>
<?php endforeach ?>
</section>
<section class="card" aria-labelledby="new_credit-h"><?= $form->head('new_credit') ?>
<?= $form->open('credit', 'data-live') ?>
<div class="fields"><?= $form->input('name', 'names.credit', '', ['required' => true]) ?><?= $form->area('members', 'names.members', '', ['required' => true]) ?></div>
<p><?= $form->button('add', 'primary') ?></p></form>
</section>
<?php else: ?>
<section class="card" aria-labelledby="countries-h"><?= $form->head('countries') ?>
<?= $form->open('country', 'data-live') ?>
<div class="fields"><?= $form->input('artist', 'names.artist', '', ['required' => true, 'list' => 'artists']) ?><?= $form->input('country', 'names.country', '', ['required' => true, 'list' => 'countries', 'autocomplete' => 'off']) ?></div>
<?= Form::suggestions('artists', $artists) . Form::suggestions('countries', $known) ?>
<p><?= $form->button('save', 'primary') ?></p></form>
<?php if ($missing): ?>
<p><a class="pill" href="<?= $this->url('admin/?list=artists_country') ?>" title="<?= $form->t('see_list') ?>"><?= $form->t('attention.artists_country') ?>: <?= $this->number($missing) ?></a></p>
<?php endif ?>
<?php if ($countries): ?>
<div class="scroll"><table><caption class="spoken"><?= $form->t('cards.countries.title') ?></caption>
<thead><tr><th scope="col"><?= $this->t('table.artist') ?></th><th scope="col"><?= $this->t('table.country') ?></th><th scope="col"><?= $form->t('actions_column') ?></th></tr></thead>
<tbody>
<?php foreach ($countries as $row): ?>
<tr><th scope="row"><?= $this->link($row['path'], $row['name'], $this->text->t('panel.view_page')) ?></th><td><?= self::e($this->text->term('country', $row['country'])) ?></td><td><?php if ($row['own']): ?><?= $form->open('country-delete', 'data-live') ?><?= $form->hidden('artist', $row['name']) ?><?= $form->button('delete_name', 'minor') ?></form><?php else: ?><?= $form->t('imported') ?><?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
</section>
<?php endif ?>
