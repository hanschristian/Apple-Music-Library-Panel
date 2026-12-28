<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use Normalizer;

/** Comparison keys, sort keys and slugs. */
final class Text
{
    /** Letters that Unicode normalisation does not split. */
    private const LETTERS = [
        'ß' => 'ss', 'æ' => 'ae', 'Æ' => 'AE', 'œ' => 'oe', 'Œ' => 'OE', 'ø' => 'o', 'Ø' => 'O',
        'đ' => 'd', 'Đ' => 'D', 'þ' => 'th', 'Þ' => 'TH', 'ð' => 'dh', 'Ð' => 'DH', 'ł' => 'l', 'Ł' => 'L',
    ];

    private const APOSTROPHES = ['’' => "'", '‘' => "'", 'ʼ' => "'", '´' => "'", '`' => "'", '′' => "'"];

    private const DASHES = [
        '‐' => ' ', '‑' => ' ', '‒' => ' ', '–' => ' ', '—' => ' ', '―' => ' ', '−' => ' ', '-' => ' ',
    ];

    /** Kana and kanji: kept as they are. */
    private const JAPANESE = '\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}';

    /** Scripts that do not separate the words: Japanese, Chinese and Thai. */
    private const UNSPACED = self::JAPANESE . '\x{0E00}-\x{0E7F}\x{20000}-\x{2FA1F}';

    /** Texts whose key is remembered. The history has many more, and they do not fit in memory. */
    public const REMEMBERED = 20000;

    /** @var array<string, string> */
    private static array $words = [];

    public static function squeeze(string $text): string
    {
        return trim((string) preg_replace('/(*UCP)[\s\x1c-\x1f]+/u', ' ', $text), ' ');
    }

    /** Comparison key: case, apostrophe style, dashes and spacing are ignored. */
    public static function fold(?string $text): string
    {
        $text = strtr(self::normalise($text ?? '', Normalizer::FORM_C), self::APOSTROPHES + self::DASHES);
        return self::squeeze(mb_convert_case($text, MB_CASE_FOLD, 'UTF-8'));
    }

    /** Looser key, also used by the search: only letters and numbers, without accents. */
    public static function words(?string $text): string
    {
        $text ??= '';
        if (isset(self::$words[$text])) {
            return self::$words[$text];
        }
        $plain = self::plain($text);
        if (count(self::$words) >= self::REMEMBERED) {
            self::$words = [];
        }
        return self::$words[$text] = $plain;
    }

    /** @return list<string> words of the search. Each character of the scripts without spaces is one. */
    public static function tokens(string $text): array
    {
        $plain = (string) preg_replace('/[' . self::UNSPACED . ']/u', ' $0 ', self::plain($text));
        return preg_split('/ +/', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** The parts of a text that can be words of the search. */
    public static function wordPattern(): string
    {
        return '/[' . self::UNSPACED . ']\p{Mn}*|(?:(?![' . self::UNSPACED . '])[\p{L}\p{N}\p{Mn}])+/u';
    }

    private static function plain(string $text): string
    {
        $plain = self::normalise(strtr($text, self::LETTERS + ['ẞ' => 'ss']), Normalizer::FORM_KD);
        $plain = mb_strtolower((string) preg_replace('/\p{Mn}+/u', '', $plain), 'UTF-8');
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $plain));
    }

    public static function artistKey(?string $name): string
    {
        $folded = self::fold($name);
        return self::words($folded) ?: $folded;
    }

    public static function albumKey(string $artist, string $title): string
    {
        return self::fold($artist) . "\x1f" . self::fold($title);
    }

    public static function removeAccents(string $text): string
    {
        return (string) preg_replace_callback(
            '/[^\x00-\x7F' . self::JAPANESE . ']+/u',
            static fn (array $m): string => (string) preg_replace(
                '/\p{Mn}+/u',
                '',
                self::normalise(strtr($m[0], self::LETTERS), Normalizer::FORM_KD)
            ),
            $text
        );
    }

    /** Order of lists: no accents and no leading article. */
    public static function sortKey(?string $text): string
    {
        $key = self::removeAccents(self::fold($text));
        foreach (['the ', 'a '] as $article) {
            if (str_starts_with($key, $article) && strlen($key) > strlen($article)) {
                $key = substr($key, strlen($article));
            }
        }
        return $key;
    }

    /**
     * Puts in alphabetical order what has a name.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function byName(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => strcmp(self::sortKey($a['name']), self::sortKey($b['name'])));
        return $rows;
    }

    /** Same rules as WordPress, with Japanese script preserved. */
    public static function slug(?string $text): string
    {
        $slug = self::removeAccents(self::normalise($text ?? '', Normalizer::FORM_C));
        $slug = mb_strtolower($slug, 'UTF-8');
        $slug = str_replace('%', '', (string) preg_replace('/&[a-z0-9#]+;/', '', $slug));
        $slug = (string) preg_replace('/[^\p{L}\p{N}' . self::JAPANESE . ' _-]+/u', '', $slug);
        return trim((string) preg_replace('/[ _-]+/', '-', $slug), '-');
    }

    private static function normalise(string $text, int $form): string
    {
        return Normalizer::normalize($text, $form) ?: '';
    }
}
