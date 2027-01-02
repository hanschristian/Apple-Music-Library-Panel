<?php
/**
 * Where to listen to something: the player, if there is one, and the services.
 *
 * @var array<string, string> $links address by service
 * @var string $player HTML
 * @var bool $isWide whether it is one of the main blocks of the page
 */
$links ??= [];
$player ??= '';
?>
<section class="card" aria-labelledby="listen-h"><h2 id="listen-h"<?= $isWide ?? false ? '' : ' class="label"' ?>><?= $this->t('headings.listen') ?></h2>
<?= $player ?>
<?php if ($links): ?>
<ul class="pills">
<?php foreach ($links as $service => $url): ?>
<?php $name = $this->text->t("listen_services.$service") ?>
<li><?= $this->external($url, $name, $this->text->t('titles.listen', ['service' => $name])) ?></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</section>
