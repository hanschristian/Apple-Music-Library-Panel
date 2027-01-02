<?php
/**
 * @var string $to page to go to after entering
 * @var string $email
 * @var array<string, mixed> $options of the passkey
 */
?>
<div class="card">
<?= $form->open('login') ?><?= $form->hidden('to', $to) ?>
<?= $form->input('email', 'account.email', $email, ['type' => 'email', 'required' => true, 'autocomplete' => 'username']) ?>
<?= $form->input('password', 'account.password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
<p><?= $form->button('enter', 'primary') ?></p>
</form>
<noscript><p class="hint"><?= $form->t('account.passkey_script') ?></p></noscript>
<?= $form->open('passkey', 'hidden data-passkey="get" data-options="' . self::e(json_encode($options)) . '"') ?><?= $form->hidden('to', $to) ?><?= $form->hidden('answer', '') ?>
<p><?= $form->button('passkey_enter') ?></p>
</form>
</div>
