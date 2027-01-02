<?php
/** @var MusicLibrary\I18n\Translator $text */
?>
<!doctype html>
<html lang="<?= $text->language ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($text->t('pages.error.title')) ?></title>
<meta name="description" content="<?= htmlspecialchars($text->t('pages.error.text')) ?>">
<meta name="robots" content="noindex">
</head>
<body>
<main>
<h1><?= htmlspecialchars($text->t('pages.error.title')) ?></h1>
<p><?= htmlspecialchars($text->t('pages.error.text')) ?></p>
</main>
</body>
</html>
