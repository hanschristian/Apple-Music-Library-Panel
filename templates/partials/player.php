<?php
/** @var array<string, mixed> $station */
// A page with https cannot play a stream without it.
?>
<?php if (str_starts_with($station['stream'], 'https://')): ?>
<audio controls preload="none" src="<?= self::e($station['stream']) ?>" aria-label="<?= $this->t('radio.play', ['name' => $station['name']]) ?>"></audio>
<?php else: ?>
<a class="pill" href="<?= self::e($station['stream']) ?>" target="_blank" rel="noopener" title="<?= $this->t('titles.stream') ?>"><?= $this->t('radio.open_stream') ?></a>
<?php endif ?>
