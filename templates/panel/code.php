<?php /** @var string $to */ ?>
<div class="card">
<?= $form->open('code') ?><?= $form->hidden('to', $to) ?>
<?= $form->input('code', 'code.field', '', ['required' => true, 'autocomplete' => 'one-time-code', 'autofocus' => true, 'maxlength' => 20]) ?>
<p class="actions"><?= $form->button('enter', 'primary') ?></p>
</form>
<?= $form->open('leave') ?><p><?= $form->button('other_account', 'minor') ?></p></form>
</div>
