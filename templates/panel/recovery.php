<?php /** @var list<string> $codes shown only this time */ ?>
<div class="card"><p><?= $form->t('account.recovery_text') ?></p>
<ul class="codes">
<?php foreach ($codes as $code): ?>
<li><code><?= $code ?></code></li>
<?php endforeach ?>
</ul></div>
