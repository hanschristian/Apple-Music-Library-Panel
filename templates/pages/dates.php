<?= $this->partial('header', ['title' => $page['name'], 'facts' => $this->t('pages.dates_note')]) ?>
<div class="duo">
<?php foreach ($this->catalog->decades() as $decade => $years): ?>
<section class="card" aria-labelledby="d-<?= $decade ?>"><div class="sechead"><h2 id="d-<?= $decade ?>"><?= $this->decade($decade) ?></h2><span class="m"><?= $this->n('units.song', array_sum($years)) ?></span></div>
<?= $this->partial('years', ['years' => $years]) ?>
</section>
<?php endforeach ?>
</div>
