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
 * @var array{artist: string, value: string}|null $country of the artist of the page
 * @var bool $isFromSite it was sent from a page of the website, where it goes back
 */
use MusicLibrary\Panel\Form;

?>
<div class="card"><p><?= $form->t($isOne ? 'songs.help_one' : 'songs.help_many') ?></p>
<?php if ($isOne && $songs[0]['path'] !== null): ?>
<p><?= $this->link($songs[0]['path'], $this->text->t('panel.view'), $this->text->t('panel.view_page')) ?></p>
<?php endif ?>
</div>
<?= $form->open('correct', class: 'cards') ?><?= $form->hidden('seen', $seen) ?><?= $isFromSite ? $form->hidden('site', 1) : '' ?>

<?= $this->render('panel/song-fields', [
    'form' => $form, 'songs' => $songs, 'groups' => $groups, 'inputs' => $inputs, 'country' => $country, 'rows' => $rows,
    'sentRows' => $sentRows, 'suggestions' => $suggestions, 'class' => ' class="card"',
]) ?>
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
