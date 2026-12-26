<?php
declare(strict_types=1);

namespace MusicLibrary\Panel\Sections;

use MusicLibrary\Panel\Access;
use MusicLibrary\Panel\Outcome;
use MusicLibrary\Panel\QrCode;
use MusicLibrary\Panel\Section;
use MusicLibrary\Panel\Totp;
use MusicLibrary\Render\Request;

/** Email, password, passkeys, second step and sessions of the person who enters. */
final class Account extends Section
{
    public function show(Request $request): array
    {
        $access = $this->desk->access;
        $user = $access->user();
        $secret = $user['totp'] === null ? $access->newSecret() : null;
        $address = $secret === null ? null : Totp::address(
            $secret,
            $user['email'],
            $this->desk->view->custom('title') ?: $this->t('name')
        );
        return [
            'template' => 'account', 'title' => $this->t('nav.account'), 'user' => $user, 'secret' => $secret,
            'address' => $address, 'qr' => $address === null || strlen($address) > 250 ? '' : QrCode::svg($address),
            'passkeys' => $access->passkeys(), 'sessions' => $access->sessions(), 'left' => $access->recoveryCodesLeft(),
            'options' => $access->passkeyOptions(),
        ];
    }

    public function act(string $action, Request $request): Outcome
    {
        $access = $this->desk->access;
        if (in_array($action, ['email', 'password', 'code-off'], true)) {
            if ($access->isBlocked()) {
                return Outcome::error('blocked');
            }
            if (!$access->isPassword((string) self::raw($request, 'current'))) {
                return Outcome::error('password', field: 'current');
            }
        }
        switch ($action) {
            case 'email':
                $email = $request->field('email', 200);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return Outcome::error('email', field: 'email');
                }
                $access->changeEmail($email);
                return Outcome::done();
            case 'password':
                $password = (string) self::raw($request, 'new');
                if ($error = self::passwordError($password)) {
                    return $error;
                }
                $access->changePassword($password);
                return Outcome::done('password');
            case 'code-on':
                $codes = $access->turnCodeOn($request->field('code'));
                return $codes === null
                    ? Outcome::error('code', field: 'code')
                    : Outcome::show('code_on', [
                        'template' => 'recovery', 'title' => $this->t('account.recovery'), 'codes' => $codes,
                        'parent' => ['account/', $this->t('nav.account')],
                    ]);
            case 'code-off':
                $access->turnCodeOff();
                return Outcome::done('code_off');
            case 'passkey':
                $answer = json_decode((string) self::raw($request, 'answer'), true);
                $name = $request->field('name', 60) ?: $this->t('account.passkey');
                return is_array($answer) && $access->addPasskey(array_map(strval(...), array_filter($answer, is_scalar(...))), $name)
                    ? Outcome::done('passkey')
                    : Outcome::error('passkey');
            case 'passkey-delete':
                $access->deletePasskey($request->field('id', 1500));
                return Outcome::done('removed');
            case 'sessions':
                $access->leaveOthers();
                return Outcome::done('sessions');
            default:
                return Outcome::error('form');
        }
    }

    public static function passwordError(string $password): ?Outcome
    {
        return match (true) {
            mb_strlen($password) < Access::SHORTEST_PASSWORD
                => Outcome::error('password_short', ['n' => Access::SHORTEST_PASSWORD], 'new'),
            strlen($password) > Access::LONGEST_PASSWORD
                => Outcome::error('password_long', ['n' => Access::LONGEST_PASSWORD], 'new'),
            default => null,
        };
    }

    /** A password is read as it is written, also with spaces at its ends. */
    private static function raw(Request $request, string $name): ?string
    {
        return is_string($request->form[$name] ?? null) ? $request->form[$name] : null;
    }
}
