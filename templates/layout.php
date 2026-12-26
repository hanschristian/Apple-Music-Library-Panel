<?php
/**
 * Frame of every page.
 *
 * @var array<string, mixed> $page title, description, path, canonical, index and pager
 * @var string $content
 * @var array<string, mixed> $site menu, theme, languages, stylesheet, script, icon and footer
 * @var MusicLibrary\Panel\PageEditor|null $editor tools of the owner. Nobody else receives them
 */
$title = $this->custom('title');
$icon = $this->icon();
$background = $this->background('page', '--back');
$search = '<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2"'
    . ' stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="M14 14l4 4"/></svg>';
$here = static fn (string $path, bool $exact = false): string => $page['path'] === $path
    || (!$exact && str_starts_with($page['path'], $path)) ? ' aria-current="page"' : '';
$item = fn (string $name, string $path, string $attributes): string => $this->link(
    $path,
    $this->text->t("nav.$name"),
    $this->text->t("nav_titles.$name"),
    $attributes
);
?>
<!doctype html>
<html lang="<?= $this->text->language ?>"<?= $site['theme'] === 'system' ? '' : " data-theme=\"{$site['theme']}\"" ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= self::e(($page['title'] === '' ? '' : $page['title'] . ' · ') . $title) ?></title>
<?php if ($page['description'] !== ''): ?>
<meta name="description" content="<?= self::e(mb_strimwidth($page['description'], 0, 160, '…')) ?>">
<?php endif ?>
<?php if ($page['canonical'] !== null): ?>
<link rel="canonical" href="<?= self::e($page['canonical']) ?>">
<?php endif ?>
<?php foreach ($page['languages'] as $code => $address): ?>
<link rel="alternate" hreflang="<?= $code ?>" href="<?= self::e($address) ?>">
<?php endforeach ?>
<?php if (!$page['index']): ?>
<meta name="robots" content="noindex, follow">
<?php endif ?>
<?php foreach (['prev' => 'previous', 'next' => 'next'] as $rel => $side): ?>
<?php if (isset($page['pager'][$side])): ?>
<link rel="<?= $rel ?>" href="<?= $this->url($page['pager'][$side]) ?>">
<?php endif ?>
<?php endforeach ?>
<link rel="stylesheet" href="<?= self::e($site['stylesheet']) ?>">
<?php if ($icon): ?>
<link rel="icon" href="<?= $this->url($icon['32']) ?>" type="image/png" sizes="32x32">
<link rel="icon" href="<?= $this->url($icon['512']) ?>" type="image/png" sizes="512x512">
<link rel="apple-touch-icon" href="<?= $this->url($icon['180']) ?>">
<?php else: ?>
<link rel="icon" href="<?= $this->url('favicon.svg') ?>" type="image/svg+xml">
<?php endif ?>
<?php if ($editor !== null): ?>
<link rel="stylesheet" href="<?= self::e($site['edit_stylesheet']) ?>">
<script src="<?= self::e($site['edit_script']) ?>" defer></script>
<?php endif ?>
</head>
<body<?= $background === '' ? '' : " class=\"backed\" style=\"$background\"" ?>>
<a class="skip" href="#main" title="<?= $this->t('titles.skip') ?>"><?= $this->t('skip') ?></a>
<?= $editor?->bar() ?>
<header class="top">
<div class="masthead">
<a class="brand" href="<?= $this->url() ?>" title="<?= $this->t('titles.home') ?>"><?php if ($icon): ?><img class="logo own" src="<?= $this->url($icon['180']) ?>" alt="" width="34" height="34"><?php else: ?><span class="logo" aria-hidden="true"></span><?php endif ?><span><?= self::e($title) ?></span></a>
<a class="btn primary icon search-link" href="<?= $this->url('search/') ?>" title="<?= $this->t('nav_titles.search') ?>"><?= $search ?><span class="vh"><?= $this->t('search.title') ?></span></a>
</div>
<nav class="mainnav" aria-label="<?= $this->t('nav_label') ?>"><ul>
<?php $open = null ?>
<?php foreach ($site['menu'] as $name => $entry): ?>
<?php if (is_string($entry)): ?>
<li><?= $item($name, $entry, $here($entry)) ?>

<?php else: ?>
<?php $inside = array_filter($entry, static fn (string $path): bool => $here($path) !== '') !== [] ?>
<?php $open = $inside ? $name : $open ?>
<?php $current = $inside ? ' aria-current="page"' : '' ?>
<li class="grp"><?= $item($name, reset($entry), ' class="hub"' . $current) ?><details class="menu"><summary title="<?= $this->t("nav_titles.$name") ?>"<?= $current ?>><?= $this->t("nav.$name") ?> <svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4.5l3 3 3-3"/></svg></summary><ul>
<?php foreach ($entry as $child => $path): ?>
<li><?= $item($child, $path, $here($path, $path === reset($entry))) ?>

<?php endforeach ?>
</ul></details>
<?php endif ?>
<?php endforeach ?>
</ul></nav>
<form class="search top-search" role="search" action="<?= $this->url('search/') ?>"><label for="top-q" class="vh"><?= $this->t('search.label') ?></label><input id="top-q" type="search" name="q" value="<?= self::e($page['query'] ?? '') ?>" placeholder="<?= $this->t('search.placeholder') ?>" autocomplete="off" maxlength="100" aria-keyshortcuts="Meta+K Control+K /"><button type="submit" class="btn primary icon" title="<?= $this->t('search.button_title') ?>"><?= $search ?><span class="vh"><?= $this->t('search.button') ?></span></button></form>
</header>
<?php if ($open !== null): ?>
<nav class="subnav" aria-label="<?= $this->t('subnav_label', ['name' => $this->text->t("nav.$open")]) ?>"><ul>
<?php foreach ($site['menu'][$open] as $child => $path): ?>
<li><?= $item($child, $path, $here($path, $path === reset($site['menu'][$open]))) ?>

<?php endforeach ?>
</ul></nav>
<?php endif ?>
<main id="main" class="cards">
<?= $content ?>
</main>
<footer class="foot">
<?= $this->editor?->footer($site['footer'], count($site['languages']) > 1) ?? $this->partial('footer', ['footer' => $site['footer'], 'page' => $page, 'site' => $site]) ?>
</footer>
<script src="<?= self::e($site['script']) ?>" data-base="<?= $this->url() ?>" defer></script>
</body>
</html>
