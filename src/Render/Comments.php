<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\CommentStore;

/**
 * What a visitor writes on a page, until the owner reads it (docs/visitors.md).
 *
 * The form is only given to who asks for it, with a mark that says when, to whom and for which page. So a robot
 * that sends the same thing everywhere does not even reach the owner.
 */
final class Comments
{
    public const NAME = 60;
    public const TEXT = 3000;

    /** Field that people do not see. Many robots fill in everything. */
    public const TRAP = 'website';

    /** Seconds that nobody is faster than, and after which the form has to be asked for again. */
    private const FASTEST = 3;
    private const SLOWEST = 86400;

    /** Comments of one visitor in an hour, and of all of them in a day without being published. */
    private const HOURLY = 6;
    private const DAILY = 300;

    /** Links from which it is spam. The website shows them as text, so nobody gains anything with them. */
    private const LINKS = 2;
    private const LINK = '~https?://|\bwww\.~i';

    public function __construct(
        private readonly CommentStore $store,
        private readonly string $secret,
        private readonly string $visitor,
        private readonly int $now,
    ) {
    }

    /** @param string $page its key @param int $to comment that it answers, or 0 */
    public function mark(string $page, int $to): string
    {
        return "$this->now-" . $this->signature($this->now, $page, $to);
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
            !$this->isRight($form['mark'] ?? null, $page, $to, $isOwner) => 'again',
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
        $reason = $isOwner ? null : $this->suspicion($form, $name, $text, $blocked);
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
        $read = static function (string $field) use ($form): string {
            $text = is_string($form[$field] ?? null) ? mb_scrub($form[$field]) : '';
            $text = str_replace(["\r\n", "\r"], "\n", $text);
            // Without control characters, marks of direction, spaces that are not seen and piles of accents.
            $text = (string) preg_replace('/(?!\n)\p{Cc}|[\x{AD}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text);
            return trim((string) preg_replace('/(\p{M}{4})\p{M}+/u', '$1', $text));
        };
        return [
            'name' => trim(mb_substr((string) preg_replace('/\s+/u', ' ', $read('name')), 0, self::NAME)),
            'text' => (string) preg_replace('/\n{3,}/', "\n\n", $read('text')),
        ];
    }

    /**
     * Why it looks like spam. The owner still finds it in the panel, for some days.
     *
     * @param array<string, mixed> $form
     * @param list<string> $blocked
     */
    private function suspicion(array $form, string $name, string $text, array $blocked): ?string
    {
        $all = "$name\n$text";
        $links = preg_match_all(self::LINK, $all);
        return match (true) {
            ($form[self::TRAP] ?? '') !== '' => 'trap',
            (bool) preg_match('~<a\s|\[/?(url|link)\b~i', $all) => 'code',
            $links >= self::LINKS || preg_match(self::LINK, $name) => 'links',
            (bool) array_filter($blocked, static fn (string $word): bool => mb_stripos($all, $word) !== false) => 'word',
            $this->store->isKnownSpam($text, $this->visitor) => 'known',
            default => null,
        };
    }

    private function isRight(mixed $mark, string $page, int $to, bool $isOwner): bool
    {
        if (!is_string($mark) || !preg_match('/^(\d{1,12})-(\w+)$/D', $mark, $match)) {
            return false;
        }
        $age = $this->now - (int) $match[1];
        return hash_equals($this->signature((int) $match[1], $page, $to), $match[2])
            && $age >= ($isOwner ? 0 : self::FASTEST) && $age <= self::SLOWEST;
    }

    private function signature(int $time, string $page, int $to): string
    {
        return substr(hash_hmac('sha256', "comment:$time:$to:$this->visitor:$page", $this->secret), 0, 32);
    }
}
