<?php
/** Where a listener enters with their link. @var array<string, mixed> $page code, isWrong and listener */
$listener = $page['listener'];
$button = fn (string $code, string $name): string => '<form method="post" action="' . $this->url('listen/') . '"><input type="hidden" name="code" value="'
    . self::e($code) . '"><button type="submit" class="btn primary" title="' . $this->t("listen.{$name}_title") . '">' . $this->t("listen.$name") . '</button></form>';
?>
<section class="card" aria-labelledby="listen-h"><h1 id="listen-h"><?= self::e($page['name']) ?></h1>
<?php if ($listener !== null): ?>
<p><?= $this->t('listen.inside', ['name' => $listener['name']]) ?></p>
<?= $button('', 'leave') ?>
<?php elseif ($page['code'] !== '' && !$page['isWrong']): ?>
<p><?= $this->t('listen.invited') ?></p>
<?= $button($page['code'], 'enter') ?>
<?php else: ?>
<p><?= $this->t($page['isWrong'] ? 'listen.wrong' : 'listen.needs_link') ?></p>
<?php endif ?>
</section>
