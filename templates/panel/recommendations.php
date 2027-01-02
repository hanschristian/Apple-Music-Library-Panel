<?php
/**
 * @var string $tab
 * @var array<string, int> $counts recommendations of each list
 * @var list<array<string, mixed>> $recommended from RecommendationStore::listed()
 * @var array{number: int, total: int, base: string} $pager
 */
$buttons = ['waiting' => ['accept', 'spam', 'reject'], 'published' => ['reject'], 'removed' => ['accept']][$tab];
?>
<nav aria-label="<?= $form->t('lists_label') ?>"><ul class="seg long">
<?php foreach ($counts as $list => $total): ?>
<li><a href="<?= $this->url("admin/recommendations/?tab=$list") ?>" title="<?= $form->t("recommendations.{$list}_title") ?>"<?= $list === $tab ? ' aria-current="page"' : '' ?>><?= $form->t("recommendations.$list") ?> (<?= $this->number($total) ?>)</a></li>
<?php endforeach ?>
</ul></nav>
<section class="card" aria-labelledby="recommendations-h"><?= $form->head('recommendations') ?>
<?php if ($recommended): ?>
<ul class="said-list">
<?php foreach ($recommended as $item): ?>
<li><p><strong><?= self::e($item['title']) ?></strong> · <?= self::e($item['artist']) ?><?= $item['reason'] !== null ? ' <span class="chip warn">' . $form->t("comments.reasons.{$item['reason']}") . '</span>' : '' ?> <span class="detail"><?= $item['song'] ? $this->link($item['song']['path'], $this->text->t('recommend.in_library')) . ' · ' : '' ?><?= $this->time($item['created_at']) ?></span></p>
<?= $item['text'] === '' ? '' : '<div class="said">' . $this->paragraphs($item['text']) . '</div>' ?>
<div class="inline">
<?php foreach ($buttons as $button): ?>
<?= $form->open($button, 'data-live') ?><?= $form->hidden('id', $item['id']) ?><?= $form->button($button, $button === 'accept' ? 'minor primary' : 'minor') ?></form>
<?php endforeach ?>
</div></li>
<?php endforeach ?>
</ul>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
<?php if ($tab === 'removed'): ?>
<?= $form->open('empty', 'data-live') ?><?= $form->button('empty_recommended', 'minor danger') ?></form>
<?php endif ?>
<?php else: ?>
<p><?= $form->t('comments.nothing') ?></p>
<?php endif ?>
</section>
<section class="card" aria-labelledby="recommend_settings-h"><?= $form->head('recommend_settings') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?= $form->setting('recommend.on') ?>
<?= $form->save() ?>
</section>
