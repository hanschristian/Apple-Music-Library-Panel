<?php
/**
 * Published comments of a page, and the buttons that ask for the form. The form is not here, so that the robots do
 * not find it and the page is lighter: site.js puts it in its place.
 *
 * @var array<string, mixed> $page
 * @var list<array<string, mixed>> $comments from CommentStore::of()
 */
$isOpen = $this->takes('comments');
if (!$isOpen && !$comments) {
    return;
}
$total = count($comments) + array_sum(array_map(static fn (array $c): int => count($c['replies']), $comments));
$comment = function (array $comment): string {
    $name = $this->e($comment['name']);
    if ($comment['url'] !== null) {
        $name = '<a href="' . $this->e($comment['url']) . '" rel="nofollow ugc noopener" title="' . $this->t('comments.website_of', ['name' => $comment['name']]) . "\">$name</a>";
    }
    return "<p class=\"by\"><strong>$name</strong>"
        . ($comment['is_owner'] ? " <span class=\"chip\">{$this->t('comments.owner')}</span>" : '')
        . " {$this->time($comment['created_at'], true)}</p><div class=\"said\">{$this->paragraphs($comment['text'])}</div>";
};
?>
<section class="card" id="comments" aria-labelledby="comments-h"><?= $this->head('comments-h', $total ? $this->text->n('units.comment', $total) : $this->text->t('modules.comments.title'), null, 'comments') ?>
<?php if ($comments): ?>
<ol class="comments">
<?php foreach ($comments as $item): ?>
<li id="comment-<?= $item['id'] ?>"><?= $comment($item) ?>
<?php if ($isOpen): ?>
<p><button type="submit" class="btn minor" form="comment-on" name="to" value="<?= $item['id'] ?>" title="<?= $this->t('comments.reply_to', ['name' => $item['name']]) ?>"><?= $this->t('comments.reply') ?></button></p>
<?php endif ?>
<?php if ($item['replies']): ?>
<ol>
<?php foreach ($item['replies'] as $reply): ?>
<li id="comment-<?= $reply['id'] ?>"><?= $comment($reply) ?></li>
<?php endforeach ?>
</ol>
<?php endif ?>
</li>
<?php endforeach ?>
</ol>
<?php elseif ($isOpen): ?>
<p class="note"><?= $this->t('comments.none') ?></p>
<?php endif ?>
<?php if ($isOpen): ?>
<p class="more"><button type="submit" class="btn primary" form="comment-on" title="<?= $this->t('comments.write_about', ['name' => $page['name'] ?: $this->custom('title')]) ?>"><?= $this->t('comments.write') ?></button></p>
<?php endif ?>
<?php if ($isOpen): ?>
<form id="comment-on" action="<?= $this->url('comments/') ?>"><input type="hidden" name="on" value="<?= self::e($page['pager']['base'] ?? $page['path']) ?>"></form>
<?php endif ?>
</section>
