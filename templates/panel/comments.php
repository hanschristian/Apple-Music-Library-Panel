<?php
/**
 * @var string $tab
 * @var array<string, int> $counts comments of each list
 * @var list<array<string, mixed>> $comments from CommentStore::listed(), with the title of their page
 * @var array{number: int, total: int, base: string} $pager
 */
use MusicLibrary\Render\Comments;

$buttons = ['waiting' => ['publish', 'spam', 'reject'], 'published' => ['reject'], 'removed' => ['publish']][$tab];
?>
<nav aria-label="<?= $form->t('lists_label') ?>"><ul class="seg long">
<?php foreach ($counts as $list => $total): ?>
<li><a href="<?= $this->url("admin/comments/?tab=$list") ?>" title="<?= $form->t("comments.{$list}_title") ?>"<?= $list === $tab ? ' aria-current="page"' : '' ?>><?= $form->t("comments.$list") ?> (<?= $this->number($total) ?>)</a></li>
<?php endforeach ?>
</ul></nav>
<section class="card" aria-labelledby="comments-h"><?= $form->head('comments') ?>
<?php if ($comments): ?>
<ul class="said-list">
<?php foreach ($comments as $comment): ?>
<li><p><strong><?= self::e($comment['name']) ?></strong><?= $comment['is_owner'] ? ' <span class="chip">' . $this->t('comments.owner') . '</span>' : '' ?><?= $comment['reason'] !== null ? ' <span class="chip warn">' . $form->t("comments.reasons.{$comment['reason']}") . '</span>' : '' ?> <span class="detail"><?= $comment['path'] === null ? $form->t('comments.no_page') : $this->link($comment['path'], (string) $comment['title']) ?> · <?= $this->time($comment['created_at']) ?></span></p>
<?php if ($comment['email'] !== null): ?>
<p><span class="detail"><?= self::e($comment['email']) ?><?= $comment['url'] === null ? '' : ' · ' . self::e($comment['url']) ?></span></p>
<?php endif ?>
<?php if ($comment['to_text'] !== null): ?>
<p><span class="detail"><?= $form->t('comments.answers', ['name' => $comment['to_name'], 'text' => mb_strimwidth($comment['to_text'], 0, 120, '…')]) ?></span></p>
<?php endif ?>
<div class="said"><?= $this->paragraphs($comment['text']) ?></div>
<div class="inline">
<?php foreach ($buttons as $button): ?>
<?= $form->open($button, 'data-live') ?><?= $form->hidden('id', $comment['id']) ?><?= $form->button($button, $button === 'publish' ? 'minor primary' : 'minor') ?></form>
<?php endforeach ?>
</div>
<?php if ($tab !== 'removed'): ?>
<details><summary title="<?= $form->t('comments.answer_title', ['name' => $comment['name']]) ?>"><?= $form->t($tab === 'waiting' ? 'comments.publish_answer' : 'comments.answer') ?></summary>
<?= $form->open('answer', 'data-live') ?><?= $form->hidden('id', $comment['id']) ?><?= $form->area('text', 'comments.answer_text', '', ['maxlength' => Comments::TEXT, 'required' => true, 'rows' => 4]) ?><p><?= $form->button('answer', 'primary') ?></p></form></details>
<?php endif ?>
</li>
<?php endforeach ?>
</ul>
<?= $this->render('panel/pager', ['pager' => $pager]) ?>
<?php if ($tab === 'removed'): ?>
<?= $form->open('empty', 'data-live') ?><?= $form->button('empty_bin', 'minor danger') ?></form>
<?php endif ?>
<?php else: ?>
<p><?= $form->t('comments.nothing') ?></p>
<?php endif ?>
</section>
<section class="card" aria-labelledby="comment_settings-h"><?= $form->head('comment_settings') ?>
<?= $form->open('settings', 'data-autosave', 'fields') ?>
<?= $form->setting('comments.on') ?><?= $form->setting('comments.name') ?><?= $form->setting('comments.blocked') ?>
<?= $form->save() ?>
</section>
