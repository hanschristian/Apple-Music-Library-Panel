<?php
/**
 * The map of the website, the search engines and the redirects.
 *
 * @var array<string, list<array{path: string, name: string, inside: int, isIndexed: bool, areIndexed: bool}>> $map
 * @var array<string, string> $kinds names of the kinds of pages
 * @var array<string, array{path: ?string, address: string, text: string, title: string}|null> $redirects
 * @var array<string, array<string, string>> $targets
 * @var bool $hasSitemap
 */
use MusicLibrary\Panel\MenuEditor;
use MusicLibrary\Render\Menu;
use MusicLibrary\Render\Seo;

$groups = [];
foreach ($targets as $group => $names) {
    $groups[$form->text("menus.$group")] = $names;
}
?>
<section class="card" aria-labelledby="site_map-h"><?= $form->head('site_map') ?>
<div class="site-map">
<?php foreach ($map as $group => $pages): ?>
<div><h3><?= self::e($group) ?></h3>
<ul>
<?php foreach ($pages as $page): ?>
<li><?= $this->link($page['path'], $page['name']) ?>
<?php if ($page['inside'] > 0): ?>
 <span class="detail"><?= $form->t('seo.inside', ['count' => $page['inside']]) ?></span>
<?php endif ?>
<?php if (!$page['isIndexed'] || ($page['inside'] > 0 && !$page['areIndexed'])): ?>
 <span class="detail"><?= $form->t($page['isIndexed'] ? 'seo.inside_hidden' : 'seo.hidden') ?></span>
<?php endif ?></li>
<?php endforeach ?>
</ul></div>
<?php endforeach ?>
</div>
</section>
<section class="card" aria-labelledby="search_engines-h"><?= $form->head('search_engines') ?>
<?= $form->open('settings', 'data-autosave') ?>
<?= $form->setting('site.search_engines') ?><?= $form->setting('site.large_images') ?>
<?= $form->checks('s[site.unindexed]', 'settings.site.unindexed', $kinds, $this->settings['site.unindexed'] ?? []) ?>
<?= $form->setting('site.sitemap') ?>
<?= $form->save() ?>
<?php if ($hasSitemap): ?>
<p><a href="<?= $this->url('sitemap.xml') ?>" title="<?= $form->t('seo.open', ['name' => 'sitemap.xml']) ?>"><?= $form->t('cards.site_map.title') ?></a></p>
<?php endif ?>
</section>
<section class="card" aria-labelledby="verify-h"><?= $form->head('verify') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?php foreach (Seo::SERVICES as $service => $name): ?>
<?= $form->setting("site.verify.$service") ?>
<?php endforeach ?>
<?= $form->save() ?>
</section>
<section class="card" aria-labelledby="redirects-h"><?= $form->head('redirects') ?>
<?php if ($redirects === []): ?>
<p><?= $form->t('nothing') ?></p>
<?php else: ?>
<ul class="lines">
<?php foreach ($redirects as $from => $to): ?>
<li><code><?= self::e($this->base . $from) ?></code> <span><?= $form->t('seo.goes_to') ?> <?= $to === null ? $form->t('menus.no_page') : Menu::html($to) ?></span>
<?= $form->open('redirect-remove', 'data-live') ?><?= $form->hidden('from', $from) ?><?= $form->button('remove', 'minor', ' aria-label="' . $form->t('seo.remove', ['name' => $from]) . '"') ?></form></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?= $form->open('redirect', 'data-live', 'fields') ?>
<?= $form->input('from', 'seo.from', '', ['required' => true, 'maxlength' => 500, 'placeholder' => $this->base]) ?>
<?= $form->select('to', 'seo.to', $groups + [MenuEditor::OTHER => $form->text('menus.other')], '') ?>
<?= $form->input('address', 'menus.address', '', ['maxlength' => 500, 'placeholder' => 'https://']) ?>
<p><?= $form->button('add', 'minor') ?></p></form>
</section>
