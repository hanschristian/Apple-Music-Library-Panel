<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Colours, gradients and glass of the website, as CSS custom properties. Any value can be changed
 * with a setting named theme.<name>, such as theme.light.accent or theme.glass.blur.
 *
 * The fonts are in theme.fonts.<element>, with the name of one of LOCAL or of an installed one. The setting
 * fonts.installed has the installed ones, whose files MusicLibrary\Panel\GoogleFonts brings: the visitors ask
 * no other server for them.
 */
final class Theme
{
    public const INSTALLED = 'fonts.installed';

    /** What can have a font of its own. Titles and menus have that of the text when they have none. */
    public const FONTS = ['body', 'title', 'menu'];

    /** Font of the text when no other is chosen, and what follows any other, for the letters that it lacks. */
    private const STACK = '"Helvetica Neue",Helvetica,"Hiragino Sans","Hiragino Kaku Gothic ProN",-apple-system,'
        . 'BlinkMacSystemFont,"Segoe UI",Arial,sans-serif';

    /** Fonts of the devices, with the most similar ones of the other systems. */
    public const LOCAL = [
        'Helvetica Neue' => self::STACK,
        'American Typewriter' => '"American Typewriter",Rockwell,"Roboto Slab",serif',
        'Arial' => 'Arial,Helvetica,sans-serif',
        'Avenir Next' => '"Avenir Next",Avenir,Montserrat,"Segoe UI",sans-serif',
        'Baskerville' => 'Baskerville,"Baskerville Old Face","Libre Baskerville",Georgia,serif',
        'Didot' => 'Didot,"Bodoni MT","Playfair Display",Georgia,serif',
        'Futura' => 'Futura,"Century Gothic",Jost,"Trebuchet MS",sans-serif',
        'Georgia' => 'Georgia,"Times New Roman",serif',
        'Gill Sans' => '"Gill Sans","Gill Sans MT",Calibri,sans-serif',
        'Hoefler Text' => '"Hoefler Text",Garamond,Georgia,serif',
        'Menlo' => 'Menlo,Consolas,"DejaVu Sans Mono",monospace',
        'Optima' => 'Optima,Candara,"Noto Sans",sans-serif',
        'Palatino' => 'Palatino,"Palatino Linotype","Book Antiqua",serif',
        'San Francisco' => 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif',
        'Times New Roman' => '"Times New Roman",Times,serif',
        'Trebuchet MS' => '"Trebuchet MS",Verdana,sans-serif',
        'Verdana' => 'Verdana,Geneva,sans-serif',
    ];

    public const DEFAULTS = [
        'light' => [
            'fg' => '#1d1b2e', 'muted' => '#454259', 'text2' => '#3e3b55', 'link' => '#5b4ee8',
            'accent' => '#6c57ee', 'accent-mid' => '#8e7bfb', 'accent2' => '#bcaeff', 'accent-ink' => '#3023a3',
            'button' => '#5441cb', 'button-mid' => '#6551de', 'button2' => '#7561ea',
            'teal' => '#3db5aa', 'teal-mid' => '#72dacd', 'teal2' => '#b2f3ea', 'teal-ink' => '#0b4741',
            'glass' => '#ffffff', 'inner' => '#ffffff', 'shadow' => '#281e5a', 'love' => '#a81a4e',
        ],
        'dark' => [
            'fg' => '#f2f0fa', 'muted' => '#c3bfd9', 'text2' => '#d9d6ea', 'link' => '#c4bbff',
            'accent' => '#6c57ee', 'accent-mid' => '#8e7bfb', 'accent2' => '#bcaeff', 'accent-ink' => '#f1eeff',
            'button' => '#5441cb', 'button-mid' => '#6551de', 'button2' => '#7561ea',
            'teal' => '#3db5aa', 'teal-mid' => '#72dacd', 'teal2' => '#b2f3ea', 'teal-ink' => '#d9fdf8',
            'glass' => '#2c2848', 'inner' => '#ffffff', 'shadow' => '#05040a', 'love' => '#ff94b8',
        ],
        // Gradients: angle and stops (colour, position and opacity). Spots of light: colour, x, y, size and opacity.
        'gradients' => [
            'light' => [
                'background' => ['angle' => 165, 'stops' => [
                    ['#f2e5dc', 0], ['#e2d6dc', 38], ['#c9c2d4', 70], ['#a9a8c2', 100],
                ]],
                'spots' => [
                    ['color' => '#a597ff', 'x' => 92, 'y' => 4, 'size' => 520, 'opacity' => 55],
                    ['color' => '#7fe3d6', 'x' => 4, 'y' => 46, 'size' => 520, 'opacity' => 50],
                    ['color' => '#ffb4c9', 'x' => 90, 'y' => 88, 'size' => 520, 'opacity' => 45],
                    ['color' => '#6d7495', 'x' => 100, 'y' => 0, 'size' => 760, 'opacity' => 30],
                ],
                'highlight' => ['angle' => 140, 'stops' => [
                    ['#ffb8a6', 0, 62], ['#daa4f2', 50, 55], ['#8ca8fc', 100, 55],
                ]],
            ],
            'dark' => [
                'background' => ['angle' => 165, 'stops' => [['#1c1928', 0], ['#231f33', 45], ['#2f2a45', 100]]],
                'spots' => [
                    ['color' => '#5b4ee8', 'x' => 92, 'y' => 4, 'size' => 520, 'opacity' => 40],
                    ['color' => '#1f8f86', 'x' => 4, 'y' => 46, 'size' => 520, 'opacity' => 35],
                    ['color' => '#a23f6a', 'x' => 90, 'y' => 88, 'size' => 520, 'opacity' => 30],
                ],
                'highlight' => ['angle' => 140, 'stops' => [
                    ['#7c4c5e', 0, 70], ['#5c4080', 50, 70], ['#3d4c88', 100, 70],
                ]],
            ],
        ],
        'glass' => ['blur' => 30, 'saturate' => 190, 'opacity' => 46, 'opacity_dark' => 78],
        'radius' => 34,
        'font_size' => '100%',
        'measure' => '74rem',
    ];

    /**
     * The theme of the system, unless the page has data-theme="light" or data-theme="dark".
     *
     * @param array<string, mixed> $settings
     * @param string $base of the addresses of the website
     * @param bool $withAllFonts also the installed ones that are not in use
     */
    public static function css(array $settings, string $base, bool $withAllFonts = false): string
    {
        $theme = self::values($settings);
        $common = sprintf(
            '--blur:%spx;--saturate:%s%%;--r-panel:%srem;--font-size:%s;--measure:%s;',
            $theme['glass']['blur'],
            $theme['glass']['saturate'],
            $theme['radius'] / 16,
            self::relative($theme['font_size']),
            self::relative($theme['measure'])
        );
        $light = self::mode($theme, 'light');
        $dark = self::mode($theme, 'dark');
        $common .= self::fonts($settings);
        return self::fontFaces($settings, $base, $withAllFonts) . ":root{{$common}{$light}}"
            . "@media (prefers-color-scheme:dark){:root:not([data-theme=light]){{$dark}}}"
            . ":root[data-theme=dark]{{$dark}}\n";
    }

    /** A size that was saved in pixels, in the unit that follows the size of the text of each browser. */
    public static function relative(string $size): string
    {
        return str_ends_with($size, 'px') ? (float) $size / 16 . 'rem' : $size;
    }

    /** @param array<string, mixed> $settings */
    private static function fonts(array $settings): string
    {
        $css = '';
        foreach (self::FONTS as $element) {
            $name = $settings["theme.fonts.$element"] ?? '';
            $css .= "--font-$element:" . match (true) {
                isset($settings[self::INSTALLED][$name]) => "\"$name\"," . self::STACK,
                isset(self::LOCAL[$name]) => self::LOCAL[$name],
                default => $element === 'body' ? self::STACK : 'var(--font-body)',
            } . ';';
        }
        return $css;
    }

    /** @param array<string, mixed> $settings */
    private static function fontFaces(array $settings, string $base, bool $withAll): string
    {
        $used = array_map(static fn (string $element): string => $settings["theme.fonts.$element"] ?? '', self::FONTS);
        $css = '';
        foreach ($settings[self::INSTALLED] ?? [] as $name => $files) {
            foreach ($withAll || in_array($name, $used, true) ? $files : [] as $file) {
                $css .= "@font-face{font-family:\"$name\";font-weight:{$file['weight']};font-display:swap;"
                    . "src:url($base" . Images::OWN . "{$file['file']}) format(\"woff2\")"
                    . ($file['range'] === '' ? '' : ";unicode-range:{$file['range']}") . "}\n";
            }
        }
        return $css;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed> values in use, with the structure of DEFAULTS
     */
    public static function values(array $settings): array
    {
        return self::merge(self::DEFAULTS, $settings);
    }

    /**
     * The settings over the defaults. Lists, such as the stops of a gradient, are replaced whole.
     *
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private static function merge(array $defaults, array $settings, string $prefix = 'theme.'): array
    {
        foreach ($defaults as $name => $value) {
            $defaults[$name] = is_array($value) && !array_is_list($value)
                ? self::merge($value, $settings, "$prefix$name.")
                : $settings[$prefix . $name] ?? $value;
        }
        return $defaults;
    }

    /** @param array<string, mixed> $theme */
    private static function mode(array $theme, string $mode): string
    {
        $css = '';
        foreach ($theme[$mode] as $name => $colour) {
            $css .= "--$name:$colour;";
        }
        $gradients = $theme['gradients'][$mode];
        return $css . sprintf(
            '--glass-a:%s%%;--bg-gradient:%s;--spots:%s;--hl-gradient:%s;color-scheme:%s',
            $theme['glass'][$mode === 'light' ? 'opacity' : 'opacity_dark'],
            self::gradient($gradients['background']),
            self::spots($gradients['spots']),
            self::gradient($gradients['highlight']),
            $mode
        );
    }

    /** @param list<array{color: string, x: int, y: int, size: int, opacity: int}> $spots */
    public static function spots(array $spots): string
    {
        return implode(',', array_map(static fn (array $s): string => sprintf(
            'radial-gradient(circle %srem at %s%% %s%%,%s,transparent 70%%)',
            $s['size'] / 16,
            $s['x'],
            $s['y'],
            self::colour($s['color'], $s['opacity'])
        ), $spots)) ?: 'none';
    }

    /** @param array{angle: int, stops: list<array{0: string, 1: int, 2?: int}>} $gradient */
    public static function gradient(array $gradient): string
    {
        $stops = array_map(
            static fn (array $s): string => self::colour($s[0], $s[2] ?? 100) . " $s[1]%",
            $gradient['stops']
        );
        return "linear-gradient({$gradient['angle']}deg," . implode(',', $stops) . ')';
    }

    private static function colour(string $hex, int $opacity): string
    {
        $hex = strlen($hex) === 4 ? "#$hex[1]$hex[1]$hex[2]$hex[2]$hex[3]$hex[3]" : $hex;
        return $opacity >= 100 ? $hex : $hex . sprintf('%02x', (int) round($opacity * 2.55));
    }
}
