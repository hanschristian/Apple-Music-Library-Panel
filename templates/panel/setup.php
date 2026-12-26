<?php /** @var bool $needsKey */ ?>
<div class="card">
<p><?= $form->t('setup.intro') ?></p>
<?= $form->open('setup') ?>
<?php if ($needsKey): ?>
<?= $form->input('key', 'setup.key', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'off']) ?>
<?php endif ?>
<?= $form->input('email', 'account.email', $email, ['type' => 'email', 'required' => true, 'autocomplete' => 'username']) ?>
<?= $form->input('new', 'account.new_password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'minlength' => MusicLibrary\Panel\Access::SHORTEST_PASSWORD]) ?>
<p><?= $form->button('create_account', 'primary') ?></p>
</form>
</div>
