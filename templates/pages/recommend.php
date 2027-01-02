<?php
/**
 * The form of a recommendation.
 *
 * @var array<string, mixed> $page mark, problem, isSent and written
 */
use MusicLibrary\Render\FormGuard;
use MusicLibrary\Render\Recommendations;

$problem = $page['problem'];
$isWrong = static fn (string $name): string => $problem === $name ? ' aria-invalid="true" aria-describedby="write-problem"' : '';
$fields = ['title', 'artist', 'long'];
$notice = $problem === null ? '' : '<p class="notice" id="write-problem" role="alert">'
    . $this->t("recommend.problems.$problem", ['n' => $this->text->number(Recommendations::TEXT)]) . '</p>';
// What is wrong goes beside its field.
$error = static fn (string $name): string => $problem === $name ? $notice : '';
?>
<section class="card" id="write" aria-labelledby="write-h">
<?php if ($page['isSent']): ?>
<h1 id="write-h" class="form-title"><?= $this->t('recommend.sent') ?></h1>
<p role="status"><?= $this->t('recommend.sent_help') ?></p>
<p><?= $this->link('recommend/', $this->text->t('comments.back', ['name' => $this->text->t('recommend.title')]), null, ' class="btn minor"') ?></p>
<?php else: ?>
<h1 id="write-h" class="form-title"><?= self::e($page['name']) ?></h1>
<?= $problem === null || in_array($problem, $fields, true) ? '' : $notice ?>

<form class="write" method="post" action="<?= $this->url('recommend/') ?>">
<input type="hidden" name="mark" value="<?= $page['mark'] ?>">
<label for="write-title"><?= $this->t('recommend.song') ?></label>
<input id="write-title" name="title" value="<?= self::e($page['written']['title']) ?>" maxlength="<?= Recommendations::NAME ?>" autocomplete="off" required<?= $isWrong('title') ?>><?= $error('title') ?>

<label for="write-artist"><?= $this->t('recommend.artist') ?></label>
<input id="write-artist" name="artist" value="<?= self::e($page['written']['artist']) ?>" maxlength="<?= Recommendations::NAME ?>" autocomplete="off" required<?= $isWrong('artist') ?>><?= $error('artist') ?>

<label for="write-text"><?= $this->t('recommend.reason') ?></label>
<textarea id="write-text" name="text" rows="4" maxlength="<?= Recommendations::TEXT ?>"<?= $isWrong('long') ?>>
<?= self::e($page['written']['text']) ?></textarea><?= $error('long') ?>

<p class="trap"><label for="write-trap"><?= $this->t('comments.trap') ?></label><input id="write-trap" name="<?= FormGuard::TRAP ?>" tabindex="-1" autocomplete="off"></p>
<p class="note"><?= $this->t('recommend.privacy') ?></p>
<button type="submit" class="btn primary" title="<?= $this->t('recommend.send_title') ?>"><?= $this->t('comments.send') ?></button>
</form>
<?php endif ?>
</section>
