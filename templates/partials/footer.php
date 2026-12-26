<?php
/**
 * Content of the footer.
 *
 * @var MusicLibrary\Render\Footer $footer
 * @var array<string, mixed> $page
 * @var array<string, mixed> $site
 */
$data = $footer->data();
$links = static fn (array $links): array => array_filter(array_map($footer->link(...), $links), is_string(...));
$columns = array_filter($data['columns'], static fn (array $column): bool => $links($column['links']) !== []);
$hasLanguages = count($site['languages']) > 1 && ($this->settings['site.footer_languages'] ?? true);
$hasThemes = $this->settings['site.footer_themes'] ?? true;
?>
<?php if ($columns): ?>
<nav class="footnav" aria-label="<?= $this->t('footnav_label') ?>">
<?php foreach ($columns as $i => $column): ?>
<?php $title = $footer->title($column) ?>
<?= $title === '' ? '<div>' : "<section aria-labelledby=\"fn-$i\"><h2 id=\"fn-$i\">" . self::e($title) . '</h2>' ?><ul>
<?php foreach ($links($column['links']) as $link): ?>
<li><?= $link ?>

<?php endforeach ?>
</ul><?= $title === '' ? '</div>' : '</section>' ?>

<?php endforeach ?>
</nav>
<?php endif ?>
<?php if ($hasLanguages || $hasThemes): ?>
<form class="prefs" method="post" action="<?= $this->url('preferences') ?>">
<input type="hidden" name="page" value="<?= $this->url($page['return'] ?? $page['path']) ?>">
<?php if ($hasLanguages): ?>
<div class="seg" role="group" aria-label="<?= $this->t('preferences.language') ?>">
<?php foreach ($site['languages'] as $code => $name): ?>
<button name="lang" value="<?= $code ?>" lang="<?= $code ?>" title="<?= $this->t('preferences.language_title', ['name' => $name]) ?>"<?= $code === $this->text->language ? ' aria-pressed="true"' : '' ?>><?= $name ?></button>
<?php endforeach ?>
</div>
<?php endif ?>
<?php if ($hasThemes): ?>
<div class="seg" role="group" aria-label="<?= $this->t('preferences.theme') ?>">
<?php foreach (['system', 'light', 'dark'] as $theme): ?>
<button name="theme" value="<?= $theme ?>" title="<?= $this->t("preferences.{$theme}_title") ?>"<?= $theme === $site['theme'] ? ' aria-pressed="true"' : '' ?>><?= $this->t("preferences.$theme") ?></button>
<?php endforeach ?>
</div>
<?php endif ?>
</form>
<?php endif ?>
<div class="foot-line"><?= implode(' ', $links($data['line'])) ?>

<?php if ($this->custom('footer') !== ''): ?>
<div class="foot-text"><?= $this->customHtml('footer') ?></div>
<?php else: ?>
<p>© <?= self::e($this->custom('title')) ?></p>
<?php endif ?>
</div>
