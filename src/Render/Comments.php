<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\CommentStore;

/** What a visitor writes on a page, until the owner reads it (docs/visitors.md). */
final class Comments
{
    public const NAME = 60;
    public const TEXT = 3000;
    public const EMAIL = 254;
    public const URL = 300;

    /** Comments of one visitor in an hour, and of all of them in a day without being published. */
    private const HOURLY = 6;
    private const DAILY = 300;

    private readonly FormGuard $guard;

    public function __construct(
        private readonly CommentStore $store,
        string $secret,
        private readonly string $visitor,
        private readonly int $now,
    ) {
        $this->guard = new FormGuard($secret, $visitor, $now);
    }

    /** @param string $page its key @param int $to comment that it answers, or 0 */
    public function mark(string $page, int $to): string
    {
        return $this->guard->mark($page, $to);
    }

    /**
     * @param array<string, mixed> $form name, email, url, text, mark and the trap
     * @param list<string> $blocked words that the owner does not want
     * @return string|int the name of a problem, sent when it waits for the owner, or its ID when it is published
     */
    public function send(array $form, string $page, int $to, bool $isOwner, array $blocked): string|int
    {
        ['name' => $name, 'email' => $email, 'url' => $url, 'text' => $text] = self::clean($form);
        $problem = match (true) {
            $name === '' => 'name',
            !$isOwner && (strlen($email) > self::EMAIL || !filter_var($email, FILTER_VALIDATE_EMAIL)) => 'email',
            !$isOwner && $url !== '' && !self::isWebsite($url) => 'url',
            $text === '' => 'text',
            mb_strlen($text) > self::TEXT => 'long',
            !$this->guard->isRight($form['mark'] ?? null, $page, $to, $isOwner) => 'again',
            !$isOwner && ($this->store->countSince($this->now - 3600, $this->visitor) >= self::HOURLY
                || $this->store->countSince($this->now - 86400) >= self::DAILY) => 'many',
            default => null,
        };
        if ($problem !== null) {
            return $problem;
        }
        // Sent twice.
        if ($this->store->isThere($page, $text)) {
            return 'sent';
        }
        $reason = $isOwner ? null : FormGuard::suspicion($form, $name, $text, $blocked, "$email\n$url")
            ?? ($this->store->isKnownSpam($text, $this->visitor) ? 'known' : null);
        $state = $isOwner ? 'published' : ($reason === null ? 'waiting' : 'spam');
        $id = $this->store->add([
            'page' => $page, 'parent_id' => $to ?: null, 'name' => $name, 'text' => $text,
            'email' => $isOwner ? null : $email, 'url' => $isOwner || $url === '' ? null : $url, 'is_owner' => (int) $isOwner,
            'state' => $state, 'reason' => $reason, 'visitor' => $isOwner ? null : $this->visitor,
        ], $this->now);
        return $isOwner ? $id : 'sent';
    }

    /**
     * What was written, without anything that people do not see, or that spoils the page.
     *
     * @param array<string, mixed> $form
     * @return array{name: string, email: string, url: string, text: string}
     */
    public static function clean(array $form): array
    {
        return [
            'name' => FormGuard::line($form['name'] ?? '', self::NAME),
            // One more character than they can have, so that a longer one is an error and not another address.
            'email' => FormGuard::line($form['email'] ?? '', self::EMAIL + 1), 'url' => FormGuard::line($form['url'] ?? '', self::URL + 1),
            'text' => FormGuard::text($form['text'] ?? ''),
        ];
    }

    /** Whether it is the address of a website, without a user or a password in it. */
    private static function isWebsite(string $url): bool
    {
        $parts = parse_url($url);
        return strlen($url) <= self::URL && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
