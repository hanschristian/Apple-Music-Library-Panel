<?php
/** @var array<string, mixed> $station */
?>
<?php if ($this->isPlayable($station)): ?>
<audio controls preload="none" src="<?= self::e($station['stream']) ?>"<?= $this->heard(['station' => $station['uid']]) ?> aria-label="<?= $this->t('radio.play', ['name' => $station['name']]) ?>"></audio>
<?php else: ?>
<a class="pill" href="<?= self::e($station['stream']) ?>" title="<?= $this->t('titles.stream') ?>"><?= $this->t('radio.open_stream') ?></a>
<?php endif ?>
