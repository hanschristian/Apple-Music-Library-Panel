<?php
/**
 * Frame of every page of the panel.
 *
 * @var array<string, mixed> $page title, and parent when it is inside another one
 * @var string $content
 * @var array{text: string, error: bool}|null $message result of the last action
 * @var string $path after admin/
 * @var string $here address of this page, with its query
 * @var array<string, mixed> $frame
 * @var bool $isDoor before entering
 * @var string $token of the session
 * @var int $review albums that wait in Discogs
 * @var MusicLibrary\Panel\Form $form
 */
use MusicLibrary\Panel\Panel;

$item = function (string $name, string $address) use ($path, $review, $form): string {
    $count = $name === 'discogs' && $review ? " <span class=\"count\">{$this->number($review)}</span>" : '';
    return "<a href=\"{$this->url("admin/$address")}\" title=\"{$form->t("nav_titles.$name")}\""
        . ($path === $address ? ' aria-current="page"' : '') . ">{$form->t("nav.$name")}$count</a>";
};
?>
<!doctype html>
<html lang="<?= $this->text->language ?>"<?= $frame['theme'] === 'system' ? '' : " data-theme=\"{$frame['theme']}\"" ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= self::e($page['title']) ?> · <?= $form->t('name') ?></title>
<meta name="robots" content="noindex, nofollow">
<link rel="stylesheet" href="<?= $this->url($frame['stylesheet']) ?>">
<link rel="icon" href="<?= $this->url($this->icon()[32] ?? 'favicon.svg') ?>">
<script src="<?= $this->url($frame['script']) ?>" defer></script>
</head>
<body class="own panel<?= $isDoor ? ' door' : '' ?>">
<a class="skip" href="#main" title="<?= $this->t('titles.skip') ?>"><?= $this->t('skip') ?></a>
<?php if (!$isDoor): ?>
<header class="side">
<p class="brand"><?= $form->t('name') ?></p>
<nav aria-label="<?= $form->t('nav_label') ?>">
<?php foreach (Panel::MENU as $group => $sections): ?>
<h2><?= $form->t("nav_groups.$group") ?></h2>
<ul>
<?php foreach ($sections as $name => $address): ?>
<li><?= $item($name, $address) ?></li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
</nav>
<div class="exit">
<a class="btn small" href="<?= $this->url() ?>" title="<?= $form->t('view_site_title') ?>"><?= $form->t('view_site') ?></a>
<form method="post" action="<?= $this->url('admin/logout') ?>"><?= $form->hidden('token', $token) ?><?= $form->button('leave', 'small') ?></form>
</div>
</header>
<?php endif ?>
<main id="main">
<?php if (isset($page['parent'])): ?>
<p class="up"><a class="pill" href="<?= $this->url("admin/{$page['parent'][0]}") ?>" title="<?= $form->t('back_title', ['name' => $page['parent'][1]]) ?>">← <?= self::e($page['parent'][1]) ?></a></p>
<?php endif ?>
<h1><?= self::e($page['title']) ?></h1>
<p id="message" role="status"<?= $message === null ? '' : ' class="' . ($message['error'] ? 'bad' : 'good') . '"' ?>><?= self::e($message['text'] ?? '') ?></p>
<div class="cards">
<?= $content ?>
</div>
</main>
<footer class="foot">
<form class="prefs" method="post" action="<?= $this->url('preferences') ?>">
<input type="hidden" name="page" value="<?= $this->url($here) ?>">
<div class="seg" role="group" aria-label="<?= $this->t('preferences.language') ?>">
<?php foreach ($frame['languages'] as $code => $name): ?>
<button name="lang" value="<?= $code ?>" lang="<?= $code ?>" title="<?= $form->t('language_title', ['name' => $name]) ?>"<?= $code === $this->text->language ? ' aria-pressed="true"' : '' ?>><?= $name ?></button>
<?php endforeach ?>
</div>
<div class="seg" role="group" aria-label="<?= $this->t('preferences.theme') ?>">
<?php foreach (['system', 'light', 'dark'] as $theme): ?>
<button name="theme" value="<?= $theme ?>" title="<?= $this->t("preferences.{$theme}_title") ?>"<?= $theme === $frame['theme'] ? ' aria-pressed="true"' : '' ?>><?= $this->t("preferences.$theme") ?></button>
<?php endforeach ?>
</div>
</form>
</footer>
</body>
</html>
