<?php
$stations = $this->catalog->stations();
?>
<?= $this->partial('header', ['title' => $page['name'], 'facts' => $this->n('units.radio_station', count($stations))]) ?>
<section class="card" aria-label="<?= self::e($page['name']) ?>"><?= $this->partial('stations', ['stations' => $stations]) ?></section>
