<?php
/**
 * The page of the installer.
 *
 * @var MusicLibrary\I18n\Translator $text
 * @var array<string, array{ok: bool, needed: bool, value: string}> $checks
 * @var bool $isReady the server has everything that is needed
 * @var string $problem that stops the installation, or empty
 * @var string $field with the error, and $error its text
 * @var string $address of the website
 * @var string $code path of the file with the code
 * @var string $home
 * @var string $base
 * @var string $email
 */
use MusicLibrary\I18n\Languages;
use MusicLibrary\Panel\Access;
use MusicLibrary\Render\View;

$rich = static fn (string $key, array $values = []): string => View::explain($text, $text->t($key, $values));
$plain = static fn (string $key, array $values = []): string => View::e($text->t($key, $values));
$about = static fn (string $name): string => " aria-describedby=\"$name-hint" . ($field === $name ? " $name-error\" aria-invalid=\"true\"" : '"');
$wrong = static fn (string $name): string => $field === $name ? "<p class=\"error\" id=\"$name-error\">" . View::e($error) . '</p>' : '';
?>
<!doctype html>
<html lang="<?= $text->language ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $plain($field === '' && $problem === '' ? 'install.title' : 'install.title_error') ?></title>
<meta name="robots" content="noindex, nofollow">
<meta name="description" content="<?= $plain('install.title') ?>">
<link rel="stylesheet" href="<?= View::e($base) ?>install/style.css">
<link rel="icon" href="data:,">
</head>
<body class="own panel door">
<a class="skip" href="#main" title="<?= $plain('titles.skip') ?>"><?= $plain('skip') ?></a>
<main id="main">
<h1><?= $plain('install.title') ?></h1>
<div class="cards">
<?php if ($problem !== ''): ?>
<div class="card" role="alert"><p><?= $rich("install.problems.$problem", ['folder' => $home]) ?></p></div>
<?php endif ?>
<?php if ($problem !== 'has_data'): ?>
<section class="card" aria-labelledby="server"><h2 id="server"><?= $plain('install.server') ?></h2>
<ul>
<?php foreach ($checks as $name => $check): $state = $check['ok'] ? 'ok' : ($check['needed'] ? 'missing' : 'advised') ?>
<li><strong><?= $plain("install.states.$state") ?></strong> <?= $rich("install.checks.$name." . ($check['ok'] ? 'ok' : 'missing'), ['value' => $check['value']]) ?></li>
<?php endforeach ?>
</ul>
<?php if (!$isReady): ?>
<p><?= $plain('install.fix') ?></p>
<?php endif ?>
</section>
<?php endif ?>
<?php if ($isReady && $problem === ''): ?>
<section class="card" aria-labelledby="website"><h2 id="website"><?= $plain('install.website') ?></h2>
<p><?= $rich('install.address', ['address' => $address]) ?></p>
<form method="post" action="<?= View::e($base) ?>install/">
<div class="field"><label for="code"><?= $plain('install.code') ?></label><input id="code" name="code" type="text" required autocomplete="off" spellcheck="false"<?= $about('code') ?>><p class="hint" id="code-hint"><?= $rich('install.code_hint', ['file' => $code]) ?></p><?= $wrong('code') ?></div>
<div class="field"><label for="lang"><?= $plain('install.language') ?></label><select id="lang" name="lang" aria-describedby="lang-hint">
<?php foreach (Languages::ALL as $language => $name): ?>
<option value="<?= $language ?>" lang="<?= $language ?>"<?= $language === $text->language ? ' selected' : '' ?>><?= $name ?></option>
<?php endforeach ?>
</select><p class="hint" id="lang-hint"><?= $plain('install.language_hint') ?></p></div>
<div class="field"><label for="email"><?= $plain('panel.account.email') ?></label><input id="email" name="email" type="email" value="<?= View::e($email) ?>" required autocomplete="username"<?= $about('email') ?>><p class="hint" id="email-hint"><?= $plain('install.email_hint') ?></p><?= $wrong('email') ?></div>
<div class="field"><label for="new"><?= $plain('panel.account.password') ?></label><input id="new" name="new" type="password" required autocomplete="new-password" minlength="<?= Access::SHORTEST_PASSWORD ?>"<?= $about('new') ?>><p class="hint" id="new-hint"><?= $plain('panel.account.new_password_hint') ?></p><?= $wrong('new') ?></div>
<p><button type="submit" class="btn primary" title="<?= $plain('install.button_title') ?>"><?= $plain('install.button') ?></button></p>
</form>
</section>
<?php endif ?>
</div>
</main>
<footer class="foot">
<form class="prefs" method="get" action="<?= View::e($base) ?>install/">
<ul class="seg" aria-label="<?= $plain('preferences.language') ?>">
<?php foreach (Languages::ALL as $language => $name): ?>
<li><button type="submit" name="lang" value="<?= $language ?>" lang="<?= $language ?>" title="<?= $plain('install.language_title', ['name' => $name]) ?>"<?= $language === $text->language ? ' aria-pressed="true"' : '' ?>><?= $name ?></button></li>
<?php endforeach ?>
</ul>
</form>
</footer>
</body>
</html>
