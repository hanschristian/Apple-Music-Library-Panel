<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\RecommendationStore;

/** Songs that a visitor recommends, until the owner reads them (docs/visitors.md). */
final class Recommendations
{
    public const NAME = 200;
    public const TEXT = 1000;

    /** What the mark of its form is about. */
    private const FORM = 'recommend';

    /** Recommendations of one visitor in an hour, and of all of them in a day without being accepted. */
    private const HOURLY = 6;
    private const DAILY = 300;

    private readonly FormGuard $guard;

    public function __construct(
        private readonly RecommendationStore $store,
        string $secret,
        private readonly string $visitor,
        private readonly int $now,
    ) {
        $this->guard = new FormGuard($secret, $visitor, $now);
    }

    public function mark(): string
    {
        return $this->guard->mark(self::FORM);
    }

    /**
     * @param array<string, mixed> $form title, artist, text, mark and the trap
     * @param list<string> $blocked words that the owner does not want
     * @return string the name of a problem, or sent
     */
    public function send(array $form, array $blocked): string
    {
        ['title' => $title, 'artist' => $artist, 'text' => $text] = self::clean($form);
        $problem = match (true) {
            $title === '' => 'title',
            $artist === '' => 'artist',
            mb_strlen($text) > self::TEXT => 'long',
            !$this->guard->isRight($form['mark'] ?? null, self::FORM) => 'again',
            $this->store->countSince($this->now - 3600, $this->visitor) >= self::HOURLY
                || $this->store->countSince($this->now - 86400) >= self::DAILY => 'many',
            default => null,
        };
        if ($problem !== null || $this->store->isThere($artist, $title)) {
            return $problem ?? 'sent';
        }
        $reason = FormGuard::suspicion($form, "$title $artist", $text, $blocked)
            ?? ($this->store->isKnownSpam($text, $this->visitor) ? 'known' : null);
        $this->store->add([
            'key' => RecommendationStore::key($artist, $title), 'title' => $title, 'artist' => $artist, 'text' => $text,
            'state' => $reason === null ? 'waiting' : 'spam', 'reason' => $reason, 'visitor' => $this->visitor,
        ], $this->now);
        return 'sent';
    }

    /**
     * @param array<string, mixed> $form
     * @return array{title: string, artist: string, text: string}
     */
    public static function clean(array $form): array
    {
        return [
            'title' => FormGuard::line($form['title'] ?? '', self::NAME), 'artist' => FormGuard::line($form['artist'] ?? '', self::NAME),
            'text' => FormGuard::text($form['text'] ?? ''),
        ];
    }
}
