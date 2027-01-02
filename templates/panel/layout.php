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
 * @var array<string, int> $waiting things to review, by section
 * @var MusicLibrary\Panel\Form $form
 */
use MusicLibrary\Panel\Panel;
use MusicLibrary\Render\App;

$item = function (string $name, string $address) use ($path, $waiting, $form): string {
    $count = empty($waiting[$name]) ? '' : " <span class=\"count\">{$this->number($waiting[$name])}</span>";
    $text = $form->t("nav.$name");
    $text = $this->text->has("panel.nav_abbr.$name") ? "<abbr title=\"{$form->t("nav_abbr.$name")}\">$text</abbr>" : $text;
    return "<a href=\"{$this->url("admin/$address")}\" title=\"{$form->t("nav_titles.$name")}\""
        . ($path === $address ? ' aria-current="page"' : '') . ">$text$count</a>";
};
?>
<!doctype html>
<html lang="<?= $this->text->language ?>"<?= $frame['theme'] === 'system' ? '' : " data-theme=\"{$frame['theme']}\"" ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= self::e($page['title']) ?> · <?= $form->t('name') ?></title>
<meta name="description" content="<?= $form->t('description') ?>">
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
<p class="version"><?= $form->t('version', ['number' => App::VERSION]) ?> · <?= $this->license() ?></p>
<nav aria-label="<?= $form->t('nav_label') ?>">
<?php foreach (Panel::MENU as $group => $sections): ?>
<p class="label" id="nav-<?= $group ?>"><?= $form->t("nav_groups.$group") ?></p>
<ul aria-labelledby="nav-<?= $group ?>">
<?php foreach ($sections as $name => $address): ?>
<li><?= $item($name, $address) ?></li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
</nav>
</header>
<nav class="me" aria-label="<?= $form->t('nav.account') ?>"><ul>
<li><a class="btn minor" href="<?= $this->url() ?>" title="<?= $form->t('view_site_title') ?>"><?= $form->t('view_site') ?></a></li>
<li><a class="btn minor" href="<?= $this->url('admin/account/') ?>" title="<?= $form->t('nav_titles.account') ?>"<?= $path === 'account/' ? ' aria-current="page"' : '' ?>><?= $form->t('nav.account') ?></a></li>
<li><form method="post" action="<?= $this->url('admin/logout') ?>"><?= $form->hidden('token', $token) ?><?= $form->button('leave', 'minor') ?></form></li>
</ul></nav>
<?php endif ?>
<main id="main">
<?php if (isset($page['parent'])): ?>
<p class="up"><a class="pill" href="<?= $this->url("admin/{$page['parent'][0]}") ?>" title="<?= $form->t('back_title', ['name' => $page['parent'][1]]) ?>">← <?= self::e($page['parent'][1]) ?></a></p>
<?php endif ?>
<h1><?= self::e($page['title']) ?></h1>
<p id="message" class="message<?= $message === null ? '' : ($message['error'] ? ' bad' : ' good') ?>" role="status"><?= self::e($message['text'] ?? '') ?></p>
<div class="cards">
<?= $content ?>
</div>
</main>
<footer class="foot">
<form class="prefs" method="post" action="<?= $this->url('preferences') ?>">
<input type="hidden" name="page" value="<?= $this->url($here) ?>">
<ul class="seg" aria-label="<?= $this->t('preferences.language') ?>">
<?php foreach ($frame['languages'] as $code => $name): ?>
<li><button type="submit" name="lang" value="<?= $code ?>" lang="<?= $code ?>" title="<?= $form->t('language_title', ['name' => $name]) ?>"<?= $code === $this->text->language ? ' aria-pressed="true"' : '' ?>><?= $name ?></button></li>
<?php endforeach ?>
</ul>
<?= $this->partial('themes', ['chosen' => $frame['theme']]) ?>
</form>
</footer>
</body>
</html>
