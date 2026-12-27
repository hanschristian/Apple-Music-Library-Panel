<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * What stops the robots in the forms of the visitors (docs/visitors.md).
 *
 * A form is only given to who asks for it, with a mark that says when, to whom and for which page. So a robot
 * that sends the same thing everywhere does not even reach the owner.
 */
final class FormGuard
{
    /** Field that people do not see. Many robots fill in everything, and no browser fills in a name like this one. */
    public const TRAP = 'subject';

    /** Seconds that nobody is faster than, and after which the form has to be asked for again. */
    private const FASTEST = 3;
    private const SLOWEST = 86400;

    /** Links from which it is spam. The website shows them as text, so nobody gains anything with them. */
    private const LINKS = 2;
    private const LINK = '~https?://|\bwww\.~i';

    public function __construct(
        private readonly string $secret,
        private readonly string $visitor,
        private readonly int $now,
    ) {
    }

    /** @param string $page key of what the form is about @param int $to comment that it answers, or 0 */
    public function mark(string $page, int $to = 0): string
    {
        return "$this->now-" . $this->signature($this->now, $page, $to);
    }

    public function isRight(mixed $mark, string $page, int $to = 0, bool $isOwner = false): bool
    {
        if (!is_string($mark) || !preg_match('/^(\d{1,12})-(\w+)$/D', $mark, $match)) {
            return false;
        }
        $age = $this->now - (int) $match[1];
        return hash_equals($this->signature((int) $match[1], $page, $to), $match[2])
            && $age >= ($isOwner ? 0 : self::FASTEST) && $age <= self::SLOWEST;
    }

    /**
     * Why it looks like spam. The owner still finds it in the panel, for some days.
     *
     * @param array<string, mixed> $form
     * @param string $line what cannot have any link, such as a name
     * @param list<string> $blocked words that the owner does not want
     * @param string $others what can be a link, and is only looked at for those words
     */
    public static function suspicion(array $form, string $line, string $text, array $blocked, string $others = ''): ?string
    {
        $all = "$line\n$text";
        return match (true) {
            ($form[self::TRAP] ?? '') !== '' => 'trap',
            (bool) preg_match('~<a\s|\[/?(url|link)\b~i', $all) => 'code',
            preg_match_all(self::LINK, $all) >= self::LINKS || preg_match(self::LINK, $line) => 'links',
            (bool) array_filter($blocked, static fn (string $word): bool => mb_stripos("$all\n$others", $word) !== false) => 'word',
            default => null,
        };
    }

    /** A text without anything that people do not see, or that spoils the page. */
    public static function text(mixed $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", is_string($text) ? mb_scrub($text) : '');
        // Without control characters, marks of direction, spaces that are not seen and piles of accents.
        $text = (string) preg_replace('/(?!\n)\p{Cc}|[\x{AD}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text);
        return (string) preg_replace('/\n{3,}/', "\n\n", trim((string) preg_replace('/(\p{M}{4})\p{M}+/u', '$1', $text)));
    }

    /** The same, in one line. */
    public static function line(mixed $text, int $length): string
    {
        return trim(mb_substr((string) preg_replace('/\s+/u', ' ', self::text($text)), 0, $length));
    }

    private function signature(int $time, string $page, int $to): string
    {
        return substr(hash_hmac('sha256', "comment:$time:$to:$this->visitor:$page", $this->secret), 0, 32);
    }
}
