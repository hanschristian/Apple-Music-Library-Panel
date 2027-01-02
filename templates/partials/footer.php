<?php
/**
 * Content of the footer.
 *
 * @var MusicLibrary\Render\Menu $footer
 * @var array<string, mixed> $page
 * @var array<string, mixed> $site
 */
use MusicLibrary\Render\App;

$data = $footer->data();
$links = static fn (array $links): array => array_map($footer::html(...), $footer->links($links));
$columns = array_filter($data['columns'], static fn (array $column): bool => $links($column['links']) !== []);
$hasLanguages = count($site['languages']) > 1 && ($this->settings['site.footer_languages'] ?? true);
$here = $page['return'] ?? $page['path'];
// Not in searches and combinations: a robot would ask for each of them in every language.
$hasLinks = $site['has_language_links'] && !str_contains($here, '?');
$hasThemes = $this->settings['site.footer_themes'] ?? true;
?>
<?php if ($columns): ?>
<nav class="footnav" aria-label="<?= $this->t('footnav_label') ?>">
<?php foreach ($columns as $i => $column): ?>
<?php $title = $footer->title($column) ?>
<?= $title === '' ? '<div>' : "<section aria-labelledby=\"fn-$i\"><h2 id=\"fn-$i\">" . self::e($title) . '</h2>' ?><ul>
<?php foreach ($links($column['links']) as $link): ?>
<li><?= $link ?></li>
<?php endforeach ?>
</ul><?= $title === '' ? '</div>' : '</section>' ?>

<?php endforeach ?>
</nav>
<?php endif ?>
<?php if ($hasLanguages || $hasThemes): ?>
<form class="prefs" method="post" action="<?= $this->url('preferences') ?>">
<input type="hidden" name="page" value="<?= $this->url($here) ?>">
<?php if ($hasLanguages): ?>
<ul class="seg" aria-label="<?= $this->t('preferences.language') ?>">
<?php foreach ($site['languages'] as $code => $name): ?>
<?php if ($hasLinks): ?>
<li><a href="<?= $this->url(self::inLanguage($here, $code)) ?>" hreflang="<?= $code ?>" lang="<?= $code ?>" title="<?= $this->t('preferences.language_title', ['name' => $name]) ?>"<?= $code === $this->text->language ? ' aria-current="true"' : '' ?>><?= $name ?></a></li>
<?php else: ?>
<li><button type="submit" name="lang" value="<?= $code ?>" lang="<?= $code ?>" title="<?= $this->t('preferences.language_title', ['name' => $name]) ?>"<?= $code === $this->text->language ? ' aria-pressed="true"' : '' ?>><?= $name ?></button></li>
<?php endif ?>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($hasThemes): ?>
<?= $this->partial('themes', ['chosen' => $site['theme']]) ?>
<?php endif ?>
</form>
<?php endif ?>
<div class="foot-line">
<?php if ($line = $links($data['line'])): ?>
<ul><li><?= implode('</li><li>', $line) ?></li></ul>
<?php endif ?>
<?php if ($this->custom('footer') !== ''): ?>
<div class="foot-text"><?= $this->customHtml('footer') ?></div>
<?php else: ?>
<p>© <?= self::e($this->custom('title')) ?></p>
<?php endif ?>
</div>
<p class="powered"><?= strtr($this->t('powered.text'), [
    '{name}' => '<a href="' . App::WEBSITE . "\" title=\"{$this->t('powered.title')}\">{$this->t('powered.name')}</a>",
]) ?> · <?= $this->license() ?></p>
