<?php
/**
 * @var string $back page of the panel to go back to
 * @var string $site page of the website, when the form was on it
 */
$address = isset($site) ? $site : "admin/$back";
?>
<div class="card"><p><a class="btn" href="<?= $this->url($address) ?>" title="<?= $form->t('again_title') ?>"><?= $form->t('again') ?></a></p></div>
