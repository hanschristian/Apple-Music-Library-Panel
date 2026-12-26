<?php
declare(strict_types=1);

namespace MusicLibrary\I18n;

use Locale;

/** Names of countries and languages, from CLDR. The library keeps them in English. */
final class Names
{
    /** @var array<string, array<string, string>> */
    private static array $codes = [];

    /** Name in one language of the interface, or the English one when it is not known. */
    public static function in(string $language, string $kind, string $name): string
    {
        $code = self::codes($kind)[$name] ?? null;
        if ($code === null || $language === 'en') {
            return $name;
        }
        $locale = Languages::locale($language);
        $local = $kind === 'country'
            ? Locale::getDisplayRegion("und-$code", $locale)
            : Locale::getDisplayLanguage($code, $locale);
        return $local ? mb_strtoupper(mb_substr($local, 0, 1)) . mb_substr($local, 1) : $name;
    }

    /** @return array<string, string> codes by English name */
    public static function codes(string $kind): array
    {
        return self::$codes[$kind] ??= require __DIR__ . "/$kind-codes.php";
    }

    /** @return list<string> the different names in all the languages of the interface */
    public static function everywhere(string $kind, string $name): array
    {
        $names = array_map(static fn (string $l): string => self::in($l, $kind, $name), array_keys(Languages::ALL));
        return array_values(array_unique([$name, ...$names]));
    }
}
