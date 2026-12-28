<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

use Locale;

/** Tags that hold several values, separated by slashes. */
final class Terms
{
    /** Codes that mean "unknown": the same as no value. */
    private const UNKNOWN_LANGUAGES = ['und', 'undetermined', 'xxx'];

    /** @var array<string, string>|null */
    private static ?array $languages = null;

    /** @param array<string, array<string, string>> $aliases canonical name by kind and comparison key */
    public function __construct(private readonly array $aliases = [])
    {
    }

    public function name(string $kind, string $name): string
    {
        return $this->aliases[$kind][Text::fold($name)] ?? $name;
    }

    /** @return list<string> */
    public function split(string $kind, ?string $tag): array
    {
        $values = self::values($tag);
        if ($kind === 'language') {
            $values = self::languages($values);
        }
        return array_values(array_unique(array_map(fn (string $v): string => $this->name($kind, $v), $values)));
    }

    /** @return list<string> */
    public static function values(?string $tag): array
    {
        $values = [];
        foreach (explode('/', str_replace("\0", '/', $tag ?? '')) as $part) {
            $part = Text::squeeze($part);
            if ($part !== '') {
                $values[Text::fold($part)] ??= $part;
            }
        }
        return array_values($values);
    }

    /**
     * Codes and local names of languages become one English name, the one used in addresses.
     *
     * @param list<string> $values
     * @return list<string>
     */
    private static function languages(array $values): array
    {
        self::$languages ??= require dirname(__DIR__) . '/I18n/language-names.php';
        $names = [];
        foreach ($values as $value) {
            $key = Text::fold($value);
            if (!in_array($key, self::UNKNOWN_LANGUAGES, true)) {
                $names[] = self::$languages[$key] ?? self::nameOfCode($key)
                    ?? mb_strtoupper(mb_substr($value, 0, 1)) . mb_substr($value, 1);
            }
        }
        return array_values(array_unique($names));
    }

    /** English name of a code of ISO 639, such as the one of Danish for "da" and "dan". */
    private static function nameOfCode(string $code): ?string
    {
        if (!preg_match('/^[a-z]{2,3}$/', $code)) {
            return null;
        }
        $name = Locale::getDisplayLanguage($code, 'en');
        return $name === $code || $name === '' ? null : $name;
    }
}
