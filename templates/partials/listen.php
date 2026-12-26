<?php
/** @var array<string, string> $links address by service */
?>
<section class="card" aria-labelledby="listen-h"><h2 id="listen-h" class="label"><?= $this->t('headings.listen') ?></h2><ul class="pills">
<?php foreach ($links as $service => $url): ?>
<?php $name = $this->text->t("listen_services.$service") ?>
<li><?= $this->external($url, $name, $this->text->t('titles.listen', ['service' => $name])) ?>

<?php endforeach ?>
</ul></section>
