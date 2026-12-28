<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Sources of the styles and scripts, in public/assets. The styles are in css/, in files by concept, and
 * docs/styles.md says how they are written. Each list is in the order of the cascade.
 */
final class Assets
{
    public const WEBSITE = [
        'css/website/variables.css', 'css/website/base.css', 'css/website/decoration.css', 'css/website/layout.css',
        'css/website/controls.css', 'css/website/modules.css', 'css/website/backgrounds.css', 'css/website/media.css',
    ];

    /** Forms of the owner, in the control panel and on the pages of the website. They use the variables of WEBSITE. */
    public const FORMS = ['css/forms/forms.css', 'css/forms/media.css'];

    /** Tools of the owner on the pages of the website. */
    public const EDITOR = [...self::FORMS, 'css/editor/editor.css', 'css/editor/media.css'];

    public const PANEL = [
        ...self::WEBSITE, ...self::FORMS,
        'css/panel/base.css', 'css/panel/layout.css', 'css/panel/modules.css', 'css/panel/analytics.css', 'css/panel/media.css',
    ];

    public static function path(string $name): string
    {
        return dirname(__DIR__, 2) . "/public/assets/$name";
    }

    /** @param list<string> $names */
    public static function read(array $names): string
    {
        return implode('', array_map(static fn (string $name): string => (string) file_get_contents(self::path($name)), $names));
    }
}
