<?php
/**
 * @var string $list
 * @var int $total
 * @var list<array{name: string, detail: string, path: ?string}> $items
 * @var array<string, mixed> $pager
 * @var list<string> $countries names of all of them, when the list asks for a country
 * @var array{artist: string, country: string} $sent form that was sent
 */
use MusicLibrary\Panel\Form;

$hasDetail = (bool) array_filter(array_column($items, 'detail'));
$asksCountry = $list === 'artists_country';
?>
<div class="card"><p><?= $form->t("attention.{$list}_help") ?></p>
<?php if ($items && in_array($list, ['songs_language', 'songs_genre', 'songs_year'], true)): ?>
<p><a class="btn" href="<?= $this->url('admin/songs/?missing=' . substr($list, 6)) ?>" title="<?= $form->t('nav_titles.songs') ?>"><?= $form->t('songs.correct_these') ?></a></p>
<?php endif ?>
<?php if ($items): ?>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $form->t('name_column') ?></th><?= $hasDetail ? "<th scope=\"col\">{$form->t('detail_column')}</th>" : '' ?><?= $asksCountry ? "<th scope=\"col\">{$this->t('table.country')}</th>" : '' ?></tr></thead>
<tbody>
<?php foreach ($items as $item): ?>
<tr><td><?= $this->link($item['path'], $item['name'], $this->text->t('panel.view_page')) ?></td><?= $hasDetail ? '<td>' . self::e($item['detail']) . '</td>' : '' ?>
<?php if ($asksCountry): ?>
<?php $error = $sent['artist'] === $item['name'] ? $form->error('country') : '' ?>
<td><?= $form->open('country', 'data-live', 'inline') ?><?= $form->hidden('artist', $item['name']) ?><input type="text" name="country" value="<?= $error === '' ? '' : self::e($sent['country']) ?>" list="countries" autocomplete="off" required aria-label="<?= $form->t('country_of', ['name' => $item['name']]) ?>"<?= $error === '' ? '' : ' aria-invalid="true" aria-describedby="form-error"' ?>><?= $form->button('save', 'small') ?></form><?= $error ?></td>
<?php endif ?>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?= $asksCountry ? Form::suggestions('countries', $countries) : '' ?>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
<?php else: ?>
<p><?= $form->t('nothing') ?></p>
<?php endif ?>
</div>
