<?php
/**
 * Choice of the light or dark theme, inside the form of the preferences.
 *
 * @var string $chosen light, dark or system
 */
$icons = [
    'light' => '<circle cx="10" cy="10" r="3.6"/><path d="M10 1.8v1.8M10 16.4v1.8M1.8 10h1.8M16.4 10h1.8M4.2 4.2l1.3 1.3M14.5 14.5l1.3 1.3M15.8 4.2l-1.3 1.3M5.5 14.5l-1.3 1.3"/>',
    'dark' => '<path d="M17 11.8A7.4 7.4 0 0 1 8.2 3a7.4 7.4 0 1 0 8.8 8.8z"/>',
    'system' => '<rect x="2" y="3.2" width="16" height="10.6" rx="1.8"/><path d="M7 17h6M10 13.8V17"/>',
];
?>
<ul class="themes" aria-label="<?= $this->t('preferences.theme') ?>">
<?php foreach ($icons as $theme => $icon): ?>
<li><button type="submit" name="theme" value="<?= $theme ?>" title="<?= $this->t("preferences.{$theme}_title") ?>" aria-label="<?= $this->t("preferences.$theme") ?>"<?= $theme === $chosen ? ' aria-pressed="true"' : '' ?>><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icon ?></svg></button></li>
<?php endforeach ?>
</ul>
