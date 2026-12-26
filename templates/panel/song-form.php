<?php
/**
 * @var non-empty-list<array<string, mixed>> $songs
 * @var bool $isOne
 * @var array<string, list<string>> $groups fields by group
 * @var array<string, array{value: string|int|null, isMixed: bool, sent: ?string}> $inputs by field
 * @var bool $rows whether each song has a row of its own
 * @var array<int, array<string, string>> $sentRows
 * @var array<string, list<string>> $suggestions
 * @var string $name of the page of the website
 * @var string $seen
 */
use MusicLibrary\Panel\Form;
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
        return "<select $common>$html</select>";
    }
    if (in_array($field, ['comments', 'lyrics'], true)) {
        return "<textarea $common rows=\"" . ($field === 'lyrics' ? 14 : 3) . "\" placeholder=\"$mixed\">\n" . self::e($current) . "</textarea>$error";
    }
    return "<input $common value=\"" . self::e($current) . "\" placeholder=\"$mixed\"" . $limits($field)
        . (in_array($field, OrderStore::REQUIRED, true) && !$isMixed ? ' required' : '')
        . (isset($suggestions[$field]) ? " list=\"song-list-$field\"" : ($field === 'artist' ? ' list="song-list-album_artist"' : '')) . ">$error";
};
?>
<div class="card"><p><?= $form->t($isOne ? 'songs.help_one' : 'songs.help_many') ?></p>
<?php if ($isOne && $songs[0]['path'] !== null): ?>
<p><?= $this->link($songs[0]['path'], $this->text->t('panel.view'), $this->text->t('panel.view_page')) ?></p>
<?php endif ?>
</div>
<?= $form->open('correct', class: 'cards') ?><?= $form->hidden('seen', $seen) ?>

<?php foreach ($groups as $group => $fields): ?>
<fieldset class="card"><legend><?= $form->t("songs.groups.$group") ?></legend><div class="fields">
<?php foreach ($fields as $field): ?>
<div class="field"><label for="song-<?= $field ?>"><?= $this->abbr($label($field)) ?></label><?= $control($field) ?>
<?php if ($inputs[$field]['isMixed'] && !in_array($field, [...OrderStore::REQUIRED, 'loved', 'album_loved', 'rating'], true)): ?>
<label class="check"><input type="checkbox" name="empty[<?= $field ?>]" value="1"><span><?= $form->t('songs.empty') ?></span></label>
<?php endif ?></div>
<?php endforeach ?>
</div></fieldset>
<?php endforeach ?>
<?php if ($rows): ?>
<section class="card" aria-labelledby="song_rows-h"><?= $form->head('song_rows') ?>
<div class="scroll"><table class="entry">
<thead><tr><?php foreach (Songs::ROW as $field): ?><th scope="col"><?= self::e($label($field)) ?></th><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($songs as $song): ?>
<tr><?php foreach (Songs::ROW as $field): ?><td><input name="row[<?= $song['id'] ?>][<?= $field ?>]" value="<?= self::e($sentRows[$song['id']][$field] ?? $song[$field]) ?>"<?= $limits($field) ?><?= in_array($field, OrderStore::REQUIRED, true) ? ' required' : '' ?> aria-label="<?= $form->t('songs.field_of', ['field' => $label($field), 'title' => $song['title']]) ?>"><?= $form->error("row[{$song['id']}][$field]") ?></td><?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table></div>
</section>
<?php endif ?>
<p><?= $form->button('correct', 'primary') ?></p>
</form>
<?php foreach ($suggestions as $field => $texts): ?>
<?= Form::suggestions("song-list-$field", $texts) ?>
<?php endforeach ?>
<?php if (!$isOne): ?>
<section class="card" aria-labelledby="song_playlist-h"><?= $form->head('song_playlist') ?>
<?= $form->open('playlist', class: 'inline') ?><?= $form->input('name', 'songs.playlist_name', $name, ['maxlength' => 200, 'required' => true]) ?><?= $form->button('make_playlist') ?></form>
</section>
<?php endif ?>
