<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\I18n\Languages;
use MusicLibrary\Render\Comments;
use MusicLibrary\Render\Pages;
use MusicLibrary\Render\Seo;
use MusicLibrary\Render\Theme;

/** Every setting that is a field of the panel, by its name in the table settings. */
final class Fields
{
    /** Texts that the owner can translate. */
    public const TRANSLATED = ['title', 'tagline', 'home_text', 'personal_intro', 'footer'];

    /** Options of some blocks, by kind of page, which are changed on the block itself. */
    public const BLOCK_OPTIONS = [
        'artist' => ['albums' => ['layouts.artist.album_order'], 'songs' => ['layouts.artist.song_order']],
        'genre' => ['songs' => ['layouts.genre.song_order']],
        'song' => ['related' => [
            'related.weights.terms', 'related.weights.artist', 'related.weights.album_artist',
            'related.weights.decade', 'related.weights.decade_near', 'related.weights.language',
            'related.weights.colisten',
        ]],
    ];

    public const DISPLAY = [
        'display.default_theme', 'paging.list_rows', 'paging.table_rows', 'paging.gallery_items', 'display.truncate',
    ];

    public const SIZES = [
        'theme.glass.blur', 'theme.glass.saturate', 'theme.glass.opacity', 'theme.glass.opacity_dark', 'theme.radius',
        'theme.font_size', 'theme.measure',
    ];

    /** @var array<string, Field>|null */
    private static ?array $all = null;

    public static function find(string $name): ?Field
    {
        return (self::$all ??= self::all())[$name] ?? null;
    }

    /** @return array<string, Field> */
    private static function all(): array
    {
        $languages = array_keys(Languages::ALL);
        $weight = static fn (float $default): Field => new Field('decimal', $default, 0, 20);
        $theme = Theme::DEFAULTS;
        $texts = [
            'title' => new Field('text', null, 0, 100),
            'tagline' => new Field('text', null, 0, 200),
            'home_text' => new Field('html', null, 0, 20000),
            'personal_intro' => new Field('html', null, 0, 20000),
            'footer' => new Field('html', null, 0, 5000),
        ];
        $fields = [
            'site.title' => new Field('text', null, 0, 100, isRequired: true),
            'site.timezone' => new Field('zone'),
            'site.lastfm_user' => new Field('text', null, 0, 50),
            'site.languages.enabled' => new Field('choices', $languages, options: $languages, isRequired: true),
            'site.languages.default' => new Field('choice', null, options: $languages),
            'site.languages.detect' => new Field('switch', true),
            'site.languages.links' => new Field('switch', true),
            'site.footer_languages' => new Field('switch', true),
            'site.footer_themes' => new Field('switch', true),
            'site.blocked_bots' => new Field('bots', []),
            'site.search_engines' => new Field('switch', true),
            'site.large_images' => new Field('switch', false),
            'site.unindexed' => new Field('choices', [], options: array_keys(Seo::KINDS)),
            'site.sitemap' => new Field('switch', true),
            'site.robots_rules' => new Field('rules', null, 0, 5000),
            'nowplaying.idle_minutes' => new Field('choice', 30, options: ['30', '120', '0']),
            'layouts.artist.album_order' => new Field('choice', 'year_asc', options: ['year_asc', 'year_desc', 'plays']),
            'layouts.artist.song_order' => new Field('choice', 'title', options: ['title', 'plays']),
            'layouts.genre.song_order' => new Field('choice', 'title', options: ['title', 'plays', 'year']),
            'related.weights.terms' => $weight(1),
            'related.weights.artist' => $weight(3),
            'related.weights.album_artist' => $weight(2),
            'related.weights.decade' => $weight(0.8),
            'related.weights.decade_near' => $weight(0.3),
            'related.weights.language' => $weight(0.8),
            'related.weights.colisten' => $weight(6),
            'display.default_theme' => new Field('choice', 'system', options: ['system', 'light', 'dark']),
            'display.truncate' => new Field('whole', 60, 0, 300),
            'paging.list_rows' => new Field('whole', Pages::LIST_ROWS, 10, 1000),
            'paging.table_rows' => new Field('whole', 250, 50, 1000),
            'paging.gallery_items' => new Field('whole', 24, 6, 200),
            'theme.glass.blur' => new Field('whole', $theme['glass']['blur'], 0, 60),
            'theme.glass.saturate' => new Field('whole', $theme['glass']['saturate'], 100, 300),
            'theme.glass.opacity' => new Field('whole', $theme['glass']['opacity'], 5, 100),
            'theme.glass.opacity_dark' => new Field('whole', $theme['glass']['opacity_dark'], 5, 100),
            'theme.radius' => new Field('whole', $theme['radius'], 0, 60),
            'theme.font_size' => new Field('length', $theme['font_size']),
            'theme.measure' => new Field('length', $theme['measure']),
            'listen.on' => new Field('switch', false),
            'listen.limit' => new Field('whole', 3, 1, 10),
            'comments.on' => new Field('switch', true),
            'comments.name' => new Field('text', null, 0, Comments::NAME),
            'comments.blocked' => new Field('words', [], 0, 300),
            'votes.on' => new Field('switch', true),
            'recommend.on' => new Field('switch', true),
            'analytics.retention_months' => new Field('choice', 12, options: ['6', '12', '24']),
        ];
        foreach (Seo::SERVICES as $service => $name) {
            $fields["site.verify.$service"] = new Field('code');
        }
        foreach ($texts as $name => $field) {
            $fields += ["site.$name" => $field];
            foreach ($languages as $language) {
                $fields["site.translations.$language.$name"] = $field;
            }
        }
        foreach (['light', 'dark'] as $mode) {
            foreach ($theme[$mode] as $name => $colour) {
                $fields["theme.$mode.$name"] = new Field('colour', $colour);
            }
            $gradients = $theme['gradients'][$mode];
            foreach (['background', 'highlight'] as $name) {
                $prefix = "theme.gradients.$mode.$name";
                $fields["$prefix.angle"] = new Field('whole', $gradients[$name]['angle'], 0, 360);
                $fields["$prefix.stops"] = new Field('stops', $gradients[$name]['stops'], 2, 6);
            }
            $fields["theme.gradients.$mode.spots"] = new Field('spots', $gradients['spots'], 0, 6);
        }
        return $fields;
    }
}
