<?php
/**
 * The form of a comment.
 *
 * @var array<string, mixed> $page on, on_name, to, answered, mark, problem, isSent and written
 */
use MusicLibrary\Render\Comments;
use MusicLibrary\Render\FormGuard;

$problem = $page['problem'];
$isWrong = static fn (string ...$names): string => in_array($problem, $names, true) ? ' aria-invalid="true" aria-describedby="comment-problem"' : '';
$fields = ['name', 'email', 'url', 'text', 'long'];
$notice = $problem === null ? '' : '<p class="notice" id="comment-problem" role="alert">'
    . $this->t("comments.problems.$problem", ['n' => $this->text->number(Comments::TEXT)]) . '</p>';
// What is wrong goes beside its field.
$error = static fn (string ...$names): string => in_array($problem, $names, true) ? $notice : '';
$back = $this->link($page['on'], $page['on_name']);
?>
<section class="card" id="write" aria-labelledby="write-h">
<?php if ($page['isSent']): ?>
<h1 id="write-h" class="form-title" tabindex="-1"><?= $this->t('comments.sent') ?></h1>
<p role="status"><?= $this->t('comments.sent_help') ?></p>
<p><?= $this->link($page['on'], $this->text->t('comments.back', ['name' => $page['on_name']]), $page['on_name'], ' class="btn minor"') ?></p>
<?php else: ?>
<h1 id="write-h" class="form-title"><?= self::e($page['name']) ?></h1>
<p class="note"><?= $back ?></p>
<?php if ($page['answered']): ?>
<blockquote class="said"><p><strong><?= self::e($page['answered']['name']) ?></strong></p><?= $this->paragraphs(mb_strimwidth($page['answered']['text'], 0, 300, '…')) ?></blockquote>
<?php endif ?>
<?= $problem === null || in_array($problem, $fields, true) ? '' : $notice ?>

<form class="write" method="post" action="<?= $this->url('comments/') ?>">
<input type="hidden" name="on" value="<?= self::e($page['on']) ?>"><input type="hidden" name="to" value="<?= $page['to'] ?>"><input type="hidden" name="mark" value="<?= $page['mark'] ?>">
<label for="comment-name"><?= $this->t('comments.name') ?></label>
<input id="comment-name" name="name" value="<?= self::e($page['written']['name']) ?>" maxlength="<?= Comments::NAME ?>" autocomplete="nickname" required<?= $isWrong('name') ?>><?= $error('name') ?>

<?php if (!$this->isOwner): ?>
<label for="comment-email"><?= $this->t('comments.email') ?></label>
<input id="comment-email" type="email" name="email" value="<?= self::e($page['written']['email']) ?>" maxlength="<?= Comments::EMAIL ?>" autocomplete="email" required<?= $isWrong('email') ?>><?= $error('email') ?>

<label for="comment-url"><?= $this->t('comments.url') ?></label>
<input id="comment-url" type="url" name="url" value="<?= self::e($page['written']['url']) ?>" maxlength="<?= Comments::URL ?>" autocomplete="url" placeholder="https://"<?= $isWrong('url') ?>><?= $error('url') ?>

<?php endif ?>
<label for="comment-text"><?= $this->t('comments.text') ?></label>
<textarea id="comment-text" name="text" rows="6" maxlength="<?= Comments::TEXT ?>" required<?= $isWrong('text', 'long') ?>>
<?= self::e($page['written']['text']) ?></textarea><?= $error('text', 'long') ?>

<p class="trap"><label for="comment-trap"><?= $this->t('comments.trap') ?></label><input id="comment-trap" name="<?= FormGuard::TRAP ?>" tabindex="-1" autocomplete="off"></p>
<p class="note"><?= $this->t($this->isOwner ? 'comments.as_owner' : 'comments.privacy') ?></p>
<button type="submit" class="btn primary" title="<?= $this->t('comments.send_title') ?>"><?= $this->t('comments.send') ?></button>
</form>
<?php endif ?>
</section>
