<?php
/**
 * Form that chooses what to combine, and goes to the page of the combination.
 *
 * @var string $id
 * @var array<string, list<array<string, mixed>>> $choices of each field: see MusicLibrary\Render\Pages
 * @var array<string, string> $chosen by field
 */
use MusicLibrary\Storage\Combination;
?>
<form class="combine" id="<?= $id ?>" action="<?= $this->url('combine/') ?>">
<?php foreach ($choices as $slot => $options): ?>
<?php $kind = Combination::SLOTS[$slot] ?>
<label><?= $slot === $kind ? $this->t("kind.$kind") : $this->t('combine.genre_n', ['n' => substr($slot, strlen($kind))]) ?>

<select name="<?= $slot ?>"><option value=""><?= $this->t("combine.any.$kind") ?></option>
<?php foreach ($options as $option): ?>
<option value="<?= self::e($option['slug']) ?>"<?= $option['slug'] === ($chosen[$slot] ?? null) ? ' selected' : '' ?>><?= self::e($option['label']) ?> (<?= $this->number($option['songs']) ?>)</option>
<?php endforeach ?>
</select></label>
<?php endforeach ?>
<button type="submit" class="btn primary" title="<?= $this->t('combine.button_title') ?>"><?= $this->t('combine.button') ?></button>
</form>
