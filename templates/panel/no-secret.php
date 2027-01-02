<?php /** The panel is closed until config.ini has a secret. @var string $theme */ ?>
<!doctype html>
<html lang="<?= $this->text->language ?>"<?= $theme === 'system' ? '' : " data-theme=\"$theme\"" ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $this->t('panel.name') ?></title>
<meta name="description" content="<?= $this->t('panel.description') ?>">
<meta name="robots" content="noindex, nofollow">
<link rel="stylesheet" href="<?= $this->url('admin/panel.css') ?>">
</head>
<body class="own panel door">
<a class="skip" href="#main" title="<?= $this->t('titles.skip') ?>"><?= $this->t('skip') ?></a>
<main id="main">
<h1><?= $this->t('panel.name') ?></h1>
<div class="card"><p><?= $this->t('panel.no_secret') ?></p>
<pre><code>[security]
session_secret = "<?= bin2hex(random_bytes(32)) ?>"</code></pre></div>
</main>
</body>
</html>
