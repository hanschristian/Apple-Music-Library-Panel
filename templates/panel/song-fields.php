<?php
/**
 * Fields with the tags of some songs, which Sections\Songs gets: in the panel and on the pages of the website.
 *
 * @var MusicLibrary\Panel\Form $form
 * @var non-empty-list<array<string, mixed>> $songs
 * @var array<string, list<string>> $groups fields by group
 * @var array<string, array{value: string|int|null, isMixed: bool, sent: ?string}> $inputs by field
 * @var array{artist: string, value: string}|null $country of the artist of the page
 * @var bool $rows whether each song has a row of its own
 * @var array<int, array<string, string>> $sentRows
 * @var array<string, list<string>> $suggestions
 * @var string $class of each group
 */
use MusicLibrary\Panel\Sections\Songs;
use MusicLibrary\Storage\OrderStore;

$label = fn (string $field): string => $this->text->t($this->text->has("fields.$field.label") ? "fields.$field.label" : "panel.songs.$field");
$limits = static function (string $field): string {
    [$least, $most] = Songs::NUMBERS[$field] ?? [0, 0];
    return $most ? " type=\"number\" min=\"$least\" max=\"$most\"" : ' type="text" maxlength="500"';
};
$control = function (string $field) use ($inputs, $form, $limits, $suggestions): string {
    ['value' => $value, 'isMixed' => $isMixed, 'sent' => $sent] = $inputs[$field];
    $current = $sent ?? (string) $value;
    $error = $form->error("all[$field]");
    $common = "id=\"song-$field\" name=\"all[$field]\"" . ($error === '' ? '' : ' aria-invalid="true" aria-describedby="form-error"');
    $mixed = $isMixed ? $form->t('songs.several') : '';
    if (in_array($field, ['loved', 'album_loved', 'rating'], true)) {
        $options = $field === 'rating' ? ['0' => $form->t('songs.no_rating')] : ['0' => $form->t('songs.no'), '1' => $this->t('affirmative')];
        foreach ($field === 'rating' ? Songs::RATINGS : [] as $rating) {
            $options[$rating] = $this->t('rating_of', ['n' => intdiv($rating, 20)]);
        }
        $current = $current === '' && !$isMixed ? '0' : $current;
        if ($current !== '' && !isset($options[$current])) {
            $options[$current] = $this->t('rating_of', ['n' => $this->text->number((int) $current / 20, 1)]);
        }
        $html = $isMixed ? "<option value=\"\">$mixed</option>" : '';
        foreach ($options as $option => $text) {
            $html .= "<option value=\"$option\"" . ((string) $option === $current ? ' selected' : '') . ">$text</option>";
        }
        return "<select $common>$html</select>$error";
    }
    if (in_array($field, ['comments', 'lyrics'], true)) {
        return "<textarea $common rows=\"" . ($field === 'lyrics' ? 14 : 3) . "\" placeholder=\"$mixed\">\n" . self::e($current) . "</textarea>$error";
    }
    return "<input $common value=\"" . self::e($current) . "\" placeholder=\"$mixed\"" . $limits($field)
        . (in_array($field, OrderStore::REQUIRED, true) && !$isMixed ? ' required' : '')
        . (isset($suggestions[$field]) ? " list=\"song-list-$field\"" : ($field === 'artist' ? ' list="song-list-album_artist"' : '')) . ">$error";
};
?>
<?php foreach ($groups as $group => $fields): ?>
<fieldset<?= $class ?>><legend><?= $form->t("songs.groups.$group") ?></legend><div class="fields">
<?php foreach ($fields as $field): ?>
<div class="field"><label for="song-<?= $field ?>"><?= $this->abbr($label($field)) ?></label><?= $control($field) ?>
<?php if ($inputs[$field]['isMixed'] && !in_array($field, [...OrderStore::REQUIRED, 'loved', 'album_loved', 'rating'], true)): ?>
<label class="check"><input type="checkbox" name="empty[<?= $field ?>]" value="1"><span><?= $form->t('songs.empty') ?></span></label>
<?php endif ?></div>
<?php endforeach ?>
<?php if ($group === 'kinds' && $country !== null): ?>
<div class="field"><label for="song-country"><?= $form->t('songs.country', ['name' => $country['artist']]) ?></label><input id="song-country" name="country" value="<?= self::e($country['value']) ?>" type="text" maxlength="100" list="song-list-country"<?= $form->error('country') === '' ? '' : ' aria-invalid="true"' ?> aria-describedby="song-country-hint<?= $form->error('country') === '' ? '' : ' form-error' ?>">
<p class="hint" id="song-country-hint"><?= $form->t('songs.country_hint') ?></p><?= $form->error('country') ?></div>
<?php endif ?>
</div></fieldset>
<?php endforeach ?>
<?php if ($rows): ?>
<section<?= $class ?> aria-labelledby="song_rows-h"><?= $form->head('song_rows') ?>
<div class="scroll"><table class="entry"><caption class="spoken"><?= $form->t('cards.song_rows.title') ?></caption>
<thead><tr><?php foreach (Songs::ROW as $field): ?><th scope="col"><?= self::e($label($field)) ?></th><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($songs as $song): ?>
<tr><?php foreach (Songs::ROW as $field): ?><?php $error = $form->error("row[{$song['id']}][$field]") ?><td><input name="row[<?= $song['id'] ?>][<?= $field ?>]" value="<?= self::e($sentRows[$song['id']][$field] ?? $song[$field]) ?>"<?= $limits($field) ?><?= in_array($field, OrderStore::REQUIRED, true) ? ' required' : '' ?> aria-label="<?= $form->t('songs.field_of', ['field' => $label($field), 'title' => $song['title']]) ?>"<?= $error === '' ? '' : ' aria-invalid="true" aria-describedby="form-error"' ?>><?= $error ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
</section>
<?php endif ?>
