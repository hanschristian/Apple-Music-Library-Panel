<?php
/**
 * The tags of the songs of a page that is being changed: a song, an album or an artist. Sections\Songs gets them.
 *
 * @var MusicLibrary\Panel\Form $form
 * @var string $action address of the form
 * @var int $total songs of the page
 * @var bool $rows
 * @var list<array<string, mixed>>|null $songs null when they are too many for one form, and then nothing else is there
 * @var bool $isOne
 * @var array<string, list<string>> $groups fields by group
 * @var array<string, array<string, mixed>> $inputs by field
 * @var array{artist: string, value: string}|null $country
 * @var array<int, array<string, string>> $sentRows
 * @var array<string, list<string>> $suggestions
 * @var string $seen
 */
use MusicLibrary\Panel\Form;
use MusicLibrary\Panel\PageEditor;
use MusicLibrary\Panel\Sections\Songs;

$count = $this->text->n('units.song', $total);
?>
<details class="card own song-tags" id="<?= PageEditor::SONGS ?>" open><summary title="<?= $form->t('edit.songs_title') ?>"><?= $form->t(isset($isOne) && $isOne ? 'edit.songs_one' : 'edit.songs_many', ['songs' => $count]) ?></summary>
<?php if (!isset($songs)): ?>
<p class="hint"><?= $form->t('edit.songs_too_many') ?></p>
<?php else: ?>
<?php
$fields = fn (array $groups, bool $rows): string => $this->render('panel/song-fields', [
    'form' => $form, 'songs' => $songs, 'groups' => $groups, 'inputs' => $inputs, 'country' => $country, 'rows' => $rows,
    'sentRows' => $sentRows, 'suggestions' => $suggestions, 'class' => '',
]);
$first = array_flip(Songs::FIRST);
?>
<p class="hint"><?= $form->t($isOne ? 'songs.help_one' : 'songs.help_many') ?></p>
<?= $form->open('correct', "action=\"{$this->url($action)}\" novalidate") ?><?= $form->hidden('seen', $seen) ?><?= $form->hidden('site', 1) ?>

<?= $fields(array_intersect_key($groups, $first), false) ?>
<details class="edit-options"><summary title="<?= $form->t('edit.more_fields_title') ?>"><?= $form->t('edit.more_fields') ?></summary>
<?= $fields(array_diff_key($groups, $first), $rows) ?>
</details>
<p><button type="submit" class="btn primary" title="<?= $form->t('buttons.correct_title') ?>"><?= $form->t('edit.save_songs', ['songs' => $count]) ?></button></p>
</form>
<?php foreach ($suggestions as $field => $texts): ?>
<?= Form::suggestions("song-list-$field", $texts) ?>
<?php endforeach ?>
<?php endif ?>
</details>
