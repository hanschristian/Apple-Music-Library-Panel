<?php
/**
 * @var array<string, mixed> $user
 * @var string|null $secret of the second step that can be turned on
 * @var string|null $address of the same
 * @var string $qr
 * @var int $left recovery codes
 * @var list<array<string, mixed>> $passkeys
 * @var list<array<string, mixed>> $sessions
 * @var array<string, mixed> $options of a new passkey
 */
use MusicLibrary\Panel\Access;

$current = fn (): string => $form->input('current', 'account.current', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']);
$browser = static function (string $agent): string {
    $find = static function (array $names) use ($agent): string {
        foreach ($names as $mark => $name) {
            if (str_contains($agent, $mark)) {
                return $name;
            }
        }
        return '';
    };
    return implode(' · ', array_filter([
        $find(['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari']),
        $find(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Mac OS X' => 'macOS', 'Windows' => 'Windows', 'Linux' => 'Linux']),
    ])) ?: mb_strimwidth($agent, 0, 60, '…');
};
?>
<section class="card" aria-labelledby="passkeys-h"><?= $form->head('passkeys') ?>
<?php if ($passkeys): ?>
<ul class="lines">
<?php foreach ($passkeys as $passkey): ?>
<li><span><strong><?= self::e($passkey['name']) ?></strong> <span class="detail"><?= $form->t('account.added', ['date' => $this->text->date($passkey['created_at'])]) ?><?= $passkey['used_at'] ? ' · ' . $form->t('account.used', ['date' => $this->text->dateTime($passkey['used_at'])]) : '' ?></span></span><?= $form->open('passkey-delete') ?><?= $form->hidden('id', $passkey['id']) ?><?= $form->button('remove', 'minor') ?></form></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<noscript><p><?= $form->t('account.passkey_script') ?></p></noscript>
<?= $form->open('passkey', 'hidden data-passkey="create" data-options="' . self::e(json_encode($options)) . '"', 'inline') ?><?= $form->hidden('answer', '') ?>
<?= $form->input('name', 'account.passkey_name', '', ['maxlength' => 60]) ?><?= $form->button('passkey_add', 'primary') ?></form>
</section>
<section class="card" aria-labelledby="second-h"><?= $form->head('second') ?>
<?php if ($secret === null): ?>
<p><?= $form->t('account.code_is_on') ?> <?= $this->n('panel.codes_left', $left) ?></p>
<?= $form->open('code-off', '', 'fields') ?><?= $current() ?><p><?= $form->button('code_off') ?></p></form>
<?php else: ?>
<details><summary title="<?= $form->t('account.code_start_title') ?>"><?= $form->t('account.code_start') ?></summary>
<ol class="steps"><li><p><?= $form->t('account.scan') ?></p><?= $qr ?>
<p><code class="secret"><?= implode(' ', str_split($secret, 4)) ?></code></p><p><a class="pill" href="<?= self::e($address) ?>" title="<?= $form->t('account.open_app_title') ?>"><?= $form->t('account.open_app') ?></a></p></li>
<li><?= $form->open('code-on', '', 'inline') ?><?= $form->input('code', 'account.code', '', ['required' => true, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 7]) ?><?= $form->button('code_on', 'primary') ?></form></li></ol>
</details>
<?php endif ?>
</section>
<section class="card" aria-labelledby="password-h"><?= $form->head('password') ?>
<?= $form->open('password', '', 'fields') ?><?= $current() ?><?= $form->input('new', 'account.new_password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'minlength' => Access::SHORTEST_PASSWORD]) ?><p><?= $form->button('change', 'primary') ?></p></form>
</section>
<section class="card" aria-labelledby="email-h"><?= $form->head('email') ?>
<?= $form->open('email', '', 'fields') ?><?= $form->input('email', 'account.email', $user['email'], ['type' => 'email', 'required' => true, 'autocomplete' => 'username']) ?><?= $current() ?><p><?= $form->button('change', 'primary') ?></p></form>
</section>
<section class="card" aria-labelledby="sessions-h"><?= $form->head('sessions') ?>
<ul class="lines">
<?php foreach ($sessions as $session): ?>
<li><span><?= self::e($browser($session['agent'])) ?><?= $session['current'] ? ' <span class="chip">' . $form->t('account.this_one') . '</span>' : '' ?></span> <?= $this->time($session['seen_at']) ?></li>
<?php endforeach ?>
</ul>
<?php if (count($sessions) > 1): ?>
<?= $form->open('sessions') ?><p><?= $form->button('close_sessions', 'minor') ?></p></form>
<?php endif ?>
</section>
