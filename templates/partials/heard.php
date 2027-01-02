<?php
/**
 * For the owner, in a browser without JavaScript, which cannot say what it plays.
 *
 * @var array<string, string> $what ID (uid) of a song or a station, by its kind
 * @var string $path of the page
 */
if ($this->heardToken === '') {
    return;
}
?>
<noscript><form class="heard" method="post" action="<?= $this->url('heard/') ?>"><?php foreach ($what + ['token' => $this->heardToken, 'page' => $this->base . $path] as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= self::e($value) ?>"><?php endforeach ?>
<p><?php if (isset($what['station'])): ?><label><?= $this->t('heard.minutes') ?> <input type="number" name="minutes" min="1" max="1440" required></label> <?php endif ?><button class="btn" title="<?= $this->t('titles.heard') ?>"><?= $this->t('heard.count') ?></button></p></form></noscript>
