<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

use MusicLibrary\Storage\Db;
use MusicLibrary\Storage\ReactionStore;
use MusicLibrary\Storage\VoteStore;

/** Who a visitor is for the comments, the votes and the rest, without cookies and without keeping any address. */
final class Visitors
{
    /** Votes of one visitor in a day. */
    private const VOTES = 20;

    /** Reactions of one visitor in a day. */
    private const REACTIONS = 60;

    /**
     * Code of the address of a visitor. It is another one every day, and the address cannot be worked out from it
     * without session_secret.
     */
    public static function code(Request $request, string $secret, int $now): string
    {
        $address = (string) @inet_pton($request->address);
        // With IPv6, a home has a whole network.
        $address = strlen($address) === 16 ? substr($address, 0, 8) : $address;
        return substr(hash_hmac('sha256', 'visitor:' . gmdate('Y-m-d', $now) . ":$address", $secret), 0, 32);
    }

    /** Whether a form was sent from a page of this website. Browsers always say it. */
    public static function isFromHere(Request $request, string $origin): bool
    {
        return $request->header('origin') === $origin;
    }

    /**
     * Votes for a song.
     *
     * @return string name of the message: done, again, many or none
     */
    public static function vote(Db $db, string $song, string $visitor, int $now): string
    {
        $votes = new VoteStore($db);
        return match (true) {
            !$votes->canHave($song) => 'none',
            $votes->countOf($visitor) >= self::VOTES => 'many',
            default => $votes->add($song, $visitor, $now) ? 'done' : 'again',
        };
    }

    /**
     * Reaction to a song or an album.
     *
     * @param string $page its key
     * @return string name of the message: done, again, many or none
     */
    public static function react(Db $db, string $page, string $kind, string $visitor, int $now): string
    {
        $reactions = new ReactionStore($db);
        return match (true) {
            !isset(ReactionStore::KINDS[$kind]) => 'none',
            $reactions->countOf($visitor) >= self::REACTIONS => 'many',
            default => $reactions->add($page, $kind, $visitor, $now) ? 'done' : 'again',
        };
    }
}
