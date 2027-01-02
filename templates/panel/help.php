<?php
/** @var array<string, array{list: string, items: array<string, string>}> $parts */
?>
<div class="card guide"><p><?= $form->t('guide.intro') ?></p>
<p><a class="btn minor primary" href="<?= $this->url('admin/agent/') ?>" title="<?= $form->t('nav_titles.agent') ?>"><?= $form->t('nav.agent') ?></a></p>
</div>
<?php foreach ($parts as $name => $part): ?>
<section class="card guide" aria-labelledby="guide-<?= $name ?>"><h2 id="guide-<?= $name ?>"><?= $form->t("guide_titles.$name") ?></h2>
<<?= $part['list'] ?>>
<?php foreach ($part['items'] as $text): ?>
<li><?= $this->abbr($text) ?></li>
<?php endforeach ?>
</<?= $part['list'] ?>>
</section>
<?php endforeach ?>
