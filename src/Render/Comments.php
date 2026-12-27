<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\CommentStore;

/** What a visitor writes on a page, until the owner reads it (docs/visitors.md). */
final class Comments
{
    public const NAME = 60;
    public const TEXT = 3000;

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
     * @param array<string, mixed> $form name, text, mark and the trap
     * @param list<string> $blocked words that the owner does not want
     * @return string|int the name of a problem, sent when it waits for the owner, or its ID when it is published
     */
    public function send(array $form, string $page, int $to, bool $isOwner, array $blocked): string|int
    {
        ['name' => $name, 'text' => $text] = self::clean($form);
        $problem = match (true) {
            $name === '' => 'name',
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
        $reason = $isOwner ? null : FormGuard::suspicion($form, $name, $text, $blocked)
            ?? ($this->store->isKnownSpam($text, $this->visitor) ? 'known' : null);
        $state = $isOwner ? 'published' : ($reason === null ? 'waiting' : 'spam');
        $id = $this->store->add([
            'page' => $page, 'parent_id' => $to ?: null, 'name' => $name, 'text' => $text, 'is_owner' => (int) $isOwner,
            'state' => $state, 'reason' => $reason, 'visitor' => $isOwner ? null : $this->visitor,
        ], $this->now);
        return $isOwner ? $id : 'sent';
    }

    /**
     * Name and text without anything that people do not see, or that spoils the page.
     *
     * @param array<string, mixed> $form
     * @return array{name: string, text: string}
     */
    public static function clean(array $form): array
    {
        return ['name' => FormGuard::line($form['name'] ?? '', self::NAME), 'text' => FormGuard::text($form['text'] ?? '')];
    }
}
