<?php
/**
 * @var string $page
 * @var list<string> $pages
 * @var array{left: list<array<string, mixed>>, right: list<array<string, mixed>>} $columns
 * @var list<string> $available
 */
use MusicLibrary\Panel\Fields;

$address = fn (string $name): string => $this->url("admin/pages/?page=$name");
$name = $this->text->t("panel.page_types.$page");
?>
<nav class="seg wrap" aria-label="<?= $form->t('page_types_label') ?>">
<?php foreach ($pages as $type): ?>
<a href="<?= $address($type) ?>" title="<?= $form->t('page_title', ['name' => $this->text->t("panel.page_types.$type")]) ?>"<?= $type === $page ? ' aria-current="page"' : '' ?>><?= $form->t("page_types.$type") ?></a>
<?php endforeach ?>
</nav>
<section class="card" aria-labelledby="pages-h"><?= $form->head('pages') ?>
<?= $form->open('blocks', 'data-autosave data-live data-order') ?><button name="do" value="save" hidden><?= $form->t('buttons.save') ?></button>
<div class="columns">
<?php foreach ($columns as $column => $blocks): ?>
<div><h3><?= $form->t("columns.$column") ?></h3><p class="hint"><?= $form->t("columns.{$column}_hint") ?></p>
<?= $this->render('panel/blocks', ['blocks' => $blocks, 'page' => $page, 'column' => $column, 'form' => $form]) ?></div>
<?php endforeach ?>
</div>
<?php if ($available): ?>
<h3><?= $form->t('available') ?></h3>
<ul class="blocks tray">
<?php foreach ($available as $block): ?>
<?php $title = $this->text->t("panel.blocks.$block") ?>
<li class="inner block" data-id="<?= $block ?>"><span class="name"><?= self::e($title) ?><small><?= $form->t("blocks.{$block}_about") ?></small></span><span class="moves">
<?php foreach (['left', 'right'] as $column): ?>
<button class="mini wide" name="do" value="place:<?= $block ?>:<?= $column ?>:99" title="<?= $form->t("block_buttons.add_$column", ['name' => $title]) ?>"><?= $form->t("columns.add_$column") ?></button>
<?php endforeach ?>
</span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?= $form->save() ?>
<?= $form->open('reset', 'data-live') ?><p><?= $form->button('reset', 'small') ?></p></form>
</section>
<?php if (isset(Fields::PAGE_OPTIONS[$page])): ?>
<?php $card = $page === 'song' ? 'weights' : 'options' ?>
<section class="card" aria-labelledby="<?= $card ?>-h"><?= $form->head($card) ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?php foreach (Fields::PAGE_OPTIONS[$page] as $setting): ?>
<?= $form->setting($setting) ?>
<?php endforeach ?>
<?= $form->save() ?>
</section>
<?php endif ?>
<section class="card" aria-labelledby="playing-h"><?= $form->head('playing') ?>
<?= $form->open('settings', 'data-autosave') ?>
<?= $form->setting('nowplaying.pages') ?>
<div class="fields"><?php foreach (array_slice(Fields::PLAYING, 1) as $setting): ?><?= $form->setting($setting) ?><?php endforeach ?></div>
<?= $form->save() ?>
</section>
