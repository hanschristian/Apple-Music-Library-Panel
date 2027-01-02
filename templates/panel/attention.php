<?php
/**
 * @var string $list
 * @var int $total
 * @var list<array{name: string, detail: string, path: ?string, id?: int}> $items
 * @var array<string, mixed> $pager
 * @var list<string> $countries names of all of them, when the list asks for a country
 * @var array<int, string> $sent countries of the form that was sent, by artist
 */
use MusicLibrary\I18n\Names;
use MusicLibrary\Panel\Form;

$hasDetail = (bool) array_filter(array_column($items, 'detail'));
$asksCountry = $list === 'artists_country';
?>
<div class="card"><p><?= $form->t("attention.{$list}_help") ?></p>
<?php if ($items && in_array($list, ['songs_language', 'songs_genre', 'songs_year'], true)): ?>
<p><a class="btn" href="<?= $this->url('admin/songs/?missing=' . substr($list, 6)) ?>" title="<?= $form->t('nav_titles.songs') ?>"><?= $form->t('songs.correct_these') ?></a></p>
<?php endif ?>
<?php if ($items): ?>
<?= $asksCountry ? $form->open('countries', 'data-live') : '' ?>
<div class="scroll"><table><caption class="spoken"><?= $form->t("attention.$list") ?></caption>
<thead><tr><th scope="col"><?= $form->t('name_column') ?></th><?= $hasDetail ? "<th scope=\"col\">{$form->t('detail_column')}</th>" : '' ?><?= $asksCountry ? "<th scope=\"col\">{$this->t('table.country')}</th>" : '' ?></tr></thead>
<tbody>
<?php foreach ($items as $item): ?>
<tr><th scope="row"><?= $this->link($item['path'], $item['name'], $this->text->t('panel.view_page')) ?></th><?= $hasDetail ? '<td>' . self::e($item['detail']) . '</td>' : '' ?>
<?php if ($asksCountry): ?>
<?php
        $text = $sent[$item['id']] ?? '';
        $isWrong = $text !== '' && Names::countryCalled($text) === null; ?>
<td><input type="text" name="countries[<?= $item['id'] ?>]" value="<?= self::e($text) ?>" list="countries" autocomplete="off" aria-label="<?= $form->t('country_of', ['name' => $item['name']]) ?>"<?= $isWrong ? " aria-invalid=\"true\" aria-describedby=\"error-{$item['id']}\"" : '' ?>><?= $isWrong ? "<p class=\"error\" id=\"error-{$item['id']}\">{$form->t('errors.country_unknown')}</p>" : '' ?></td>
<?php endif ?>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?= $asksCountry ? '<p class="save-all">' . $form->button('save_all', 'primary') . '</p>' . Form::suggestions('countries', $countries) . '</form>' : '' ?>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
<?php else: ?>
<p><?= $form->t('nothing') ?></p>
<?php endif ?>
</div>
