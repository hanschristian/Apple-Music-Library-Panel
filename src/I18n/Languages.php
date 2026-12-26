<?php
declare(strict_types=1);

namespace MusicLibrary\I18n;

/** Languages of the interface. */
final class Languages
{
    /** Each language with its own name, in the order of the menu. */
    public const ALL = [
        'en' => 'English', 'es' => 'Español', 'fr' => 'Français', 'de' => 'Deutsch', 'pt-PT' => 'Português',
        'it' => 'Italiano', 'ja' => '日本語',
    ];

    /** Locale of the dates, numbers and names. */
    public static function locale(string $language): string
    {
        return $language === 'en' ? 'en_GB' : str_replace('-', '_', $language);
    }

    /**
     * The first language of the browser that the website has.
     *
     * @param string $header Accept-Language
     * @param list<string> $enabled
     */
    public static function preferred(string $header, array $enabled): ?string
    {
        $wanted = [];
        foreach (explode(',', $header) as $part) {
            [$tag, $quality] = explode(';', $part . ';q=1') + ['', ''];
            $wanted[strtolower(trim($tag))] = (float) substr(trim($quality), 2);
        }
        arsort($wanted);
        foreach (array_keys(array_filter($wanted)) as $tag) {
            foreach ($enabled as $language) {
                if (strtok((string) $tag, '-') === strtolower((string) strtok($language, '-'))) {
                    return $language;
                }
            }
        }
        return null;
    }
}
