<?php
declare(strict_types=1);

namespace MusicLibrary\I18n;

use Locale;
use MusicLibrary\Sync\Text;

/** Names of countries and languages, from CLDR. The library keeps them in English. */
final class Names
{
    /** Countries whose code has several names, or an older code in the list. */
    private const COUNTRIES = [
        'AG' => 'Antigua and Barbuda', 'BA' => 'Bosnia and Herzegovina', 'CD' => 'DR Congo', 'CG' => 'Congo',
        'CI' => "Côte d'Ivoire", 'GB' => 'United Kingdom', 'HK' => 'Hong Kong', 'LC' => 'Saint Lucia',
        'MM' => 'Myanmar (Burma)', 'TR' => 'Turkey', 'TT' => 'Trinidad and Tobago', 'US' => 'United States',
        'VU' => 'Vanuatu', 'YE' => 'Yemen',
    ];

    /** Codes of MusicBrainz that are not a country. */
    private const NO_COUNTRIES = ['XE', 'XW'];

    /** @var array<string, array<string, string>> */
    private static array $codes = [];

    /** @var array<string, string> English names by any other one, ready to compare */
    private static array $countries = [];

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

    /** English name of a country by its ISO 3166-1 code. */
    public static function country(string $code): ?string
    {
        if (in_array($code, self::NO_COUNTRIES, true)) {
            return null;
        }
        return self::COUNTRIES[$code] ?? (array_search($code, self::codes('country'), true) ?: null);
    }

    /** English name of a country that is written in any language of the interface, or as a code. */
    public static function countryCalled(string $text): ?string
    {
        if (self::$countries === []) {
            foreach (array_unique(self::codes('country')) as $code) {
                if ($name = self::country($code)) {
                    foreach ([$code, ...self::everywhere('country', $name)] as $other) {
                        self::$countries[Text::words($other)] ??= $name;
                    }
                }
            }
            foreach (self::codes('country') as $other => $code) {
                self::$countries[Text::words($other)] ??= (string) self::country($code);
            }
        }
        return self::$countries[Text::words($text)] ?? null;
    }

    /** @return list<string> the different names in all the languages of the interface */
    public static function everywhere(string $kind, string $name): array
    {
        $names = array_map(static fn (string $l): string => self::in($l, $kind, $name), array_keys(Languages::ALL));
        return array_values(array_unique([$name, ...$names]));
    }
}
